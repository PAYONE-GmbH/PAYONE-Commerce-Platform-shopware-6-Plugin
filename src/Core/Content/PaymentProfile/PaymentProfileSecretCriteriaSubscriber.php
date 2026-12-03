<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile;

use Shopware\Core\Framework\DataAbstractionLayer\Event\EntitySearchedEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Exception\ApiProtectionException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The core checks filters, sortings and aggregations against ApiAware, but not the score field of a query. A
 * score is multiplied with that field and returned, which reveals a numeric prefix of the secret. Nothing in the
 * plugin scores by a secret, so such a criteria is rejected in every scope.
 */
final readonly class PaymentProfileSecretCriteriaSubscriber implements EventSubscriberInterface
{
    private const SECRET_FIELDS = [ 'apisecret', 'testapisecret' ];

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [ EntitySearchedEvent::class => 'rejectSecretScoreFields' ];
    }

    public function rejectSecretScoreFields(EntitySearchedEvent $event): void
    {
        if (PaymentProfileDefinition::ENTITY_NAME !== $event->getDefinition()->getEntityName()) {
            return;
        }

        foreach ($event->getCriteria()->getQueries() as $query) {
            $accessor = $query->getScoreField();

            if (null === $accessor) {
                continue;
            }
            $parts = explode('.', $accessor);

            if (in_array(strtolower(end($parts)), self::SECRET_FIELDS, true)) {
                throw new ApiProtectionException($accessor);
            }
        }
    }
}
