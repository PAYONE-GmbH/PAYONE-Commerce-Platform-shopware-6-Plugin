<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Subscriber;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileDefinition;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateStore;
use Shopware\Core\Checkout\Payment\PaymentMethodDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeletedEvent;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A deleted profile must not leave its Apple Pay certificate and key behind in the private filesystem.
 */
final readonly class ApplePayCertificateCleanupSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private ApplePayCertificateStore $certificates,
        private Connection $connection,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            PaymentProfileDefinition::ENTITY_NAME . '.deleted' => 'cleanup',
            // Profiles go with their sales channel or payment method by ON DELETE CASCADE, without a DAL event.
            SalesChannelDefinition::ENTITY_NAME . '.deleted'   => 'cleanupOrphans',
            PaymentMethodDefinition::ENTITY_NAME . '.deleted'  => 'cleanupOrphans',
        ];
    }

    public function cleanup(EntityDeletedEvent $event): void
    {
        foreach ($event->getIds() as $profileId) {
            if (is_string($profileId)) {
                $this->certificates->deleteAll($profileId);
            }
        }
    }

    public function cleanupOrphans(): void
    {
        /** @var list<string> $existing */
        $existing = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(id)) FROM ' . PaymentProfileDefinition::ENTITY_NAME,
        );
        $this->certificates->deleteOrphans($existing);
    }
}
