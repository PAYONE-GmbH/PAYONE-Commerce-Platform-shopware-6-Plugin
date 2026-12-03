<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\Log;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Payment\PaymentMethodDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

final class PayoneCommercePlatformLogDefinition extends EntityDefinition
{
    final public const ENTITY_NAME = 'payone_commerce_platform_log';

    #[\Override]
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    #[\Override]
    public function getEntityClass(): string
    {
        return PayoneCommercePlatformLogEntity::class;
    }

    #[\Override]
    public function getCollectionClass(): string
    {
        return PayoneCommercePlatformLogCollection::class;
    }

    #[\Override]
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(
            [
                (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
                (new StringField('message', 'message'))->addFlags(new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
                new IntField('level', 'level'),
                new StringField('channel', 'channel'),
                new StringField(
                    'environment',
                    'environment',
                    16,
                ),
                new StringField(
                    'type',
                    'type',
                    32,
                ),
                (new JsonField('context', 'context'))->addFlags(new SearchRanking(SearchRanking::MIDDLE_SEARCH_RANKING)),
                (new JsonField('extra', 'extra'))->addFlags(new SearchRanking(SearchRanking::LOW_SEARCH_RANKING)),
                new StringField(
                    'process_id',
                    'processId',
                    32,
                ),
                new FkField(
                    'payment_method_id',
                    'paymentMethodId',
                    PaymentMethodDefinition::class,
                ),
                new ManyToOneAssociationField(
                    'paymentMethod',
                    'payment_method_id',
                    PaymentMethodDefinition::class,
                    'id',
                    false,
                ),
                new FkField(
                    'order_id',
                    'orderId',
                    OrderDefinition::class,
                ),
                new ManyToOneAssociationField(
                    'order',
                    'order_id',
                    OrderDefinition::class,
                    'id',
                    false,
                ),
                new ReferenceVersionField(OrderDefinition::class, 'order_version_id'),
            ],
        );
    }
}
