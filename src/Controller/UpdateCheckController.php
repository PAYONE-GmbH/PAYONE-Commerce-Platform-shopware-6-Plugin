<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use PayoneCommercePlatform\Shopware6\UpdateCheck\UpdateChecker;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\User\Aggregate\UserConfig\UserConfigCollection;
use Shopware\Core\System\User\Aggregate\UserConfig\UserConfigEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The plugin update the administration announces. Only users who may manage plugins see it.
 */
#[Route(defaults: [ '_routeScope' => [ 'api' ] ])]
final class UpdateCheckController extends AbstractController
{
    /** Remembers per user which version the growl message was shown for, so it appears once per version. */
    public const USER_CONFIG_KEY = 'payone_commerce_platform.update_check';

    /**
     * @param EntityRepository<UserConfigCollection> $userConfigRepository
     */
    public function __construct(
        private readonly UpdateChecker $updateChecker,
        private readonly EntityRepository $userConfigRepository,
    ) {
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/update-check',
        name: 'api.action.payone_commerce_platform.update_check',
        methods: [ 'GET' ],
        defaults: [ '_acl' => [ 'system.plugin_maintain' ] ],
    )]
    public function status(Context $context): JsonResponse
    {
        $status = $this->updateChecker->status();
        $seen   = $this->seenVersion($context);

        return new JsonResponse([
            ...$status,
            'notified' => null !== $status['latestVersion'] && $seen === $status['latestVersion'],
        ]);
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/update-check/notified',
        name: 'api.action.payone_commerce_platform.update_check_notified',
        methods: [ 'POST' ],
        defaults: [ '_acl' => [ 'system.plugin_maintain' ] ],
    )]
    public function notified(Request $request, Context $context): Response
    {
        $version = $request->request->getString('version');
        $userId  = $this->userId($context);

        if (null === $userId || !preg_match('/^\d+\.\d+\.\d+\z/', $version)) {
            return new Response(null, Response::HTTP_BAD_REQUEST);
        }
        $existing = $this->userConfig($userId, $context);
        // The user may lack the rights for user_config; the entry only concerns the user's own notice.
        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($existing, $userId, $version): void {
            $this->userConfigRepository->upsert([ [
                'id'     => $existing?->getId() ?? Uuid::randomHex(),
                'userId' => $userId,
                'key'    => self::USER_CONFIG_KEY,
                'value'  => [ 'notifiedVersion' => $version ],
            ] ], $context);
        });

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private function seenVersion(Context $context): string|null
    {
        $userId = $this->userId($context);
        $value  = null === $userId ? null : $this->userConfig($userId, $context)?->getValue();
        /** @var mixed $seen */
        $seen = $value['notifiedVersion'] ?? null;

        return \is_string($seen) ? $seen : null;
    }

    private function userConfig(string $userId, Context $context): UserConfigEntity|null
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('userId', $userId))
            ->addFilter(new EqualsFilter('key', self::USER_CONFIG_KEY))
            ->setLimit(1);

        return $context->scope(
            Context::SYSTEM_SCOPE,
            fn (Context $context) => $this->userConfigRepository->search($criteria, $context)->getEntities()->first(),
        );
    }

    private function userId(Context $context): string|null
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }
}
