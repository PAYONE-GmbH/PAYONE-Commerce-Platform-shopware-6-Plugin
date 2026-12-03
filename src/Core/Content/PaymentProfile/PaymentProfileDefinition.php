<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile;

use PayoneCommercePlatform\Shopware6\Enum\PaymentProfileFieldValue;
use Shopware\Core\Checkout\Payment\PaymentMethodDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Runtime;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

final class PaymentProfileDefinition extends EntityDefinition
{
    final public const ENTITY_NAME = 'payone_commerce_platform_payment_profile';

    #[\Override]
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    #[\Override]
    public function getEntityClass(): string
    {
        return PaymentProfileEntity::class;
    }

    #[\Override]
    public function getCollectionClass(): string
    {
        return PaymentProfileCollection::class;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function getDefaults(): array
    {
        $data = parent::getDefaults();

        $data['active']               = true;
        $data['authorizationMethod']  = PaymentProfileFieldValue::Inherit->value;
        $data['merchantId']           = PaymentProfileFieldValue::Inherit->value;
        $data['apiKey']               = PaymentProfileFieldValue::Inherit->value;
        $data['apiSecret']            = PaymentProfileFieldValue::Inherit->value;
        $data['testApiKey']           = PaymentProfileFieldValue::Inherit->value;
        $data['testApiSecret']        = PaymentProfileFieldValue::Inherit->value;
        $data['statusAppointed']      = PaymentProfileFieldValue::Inherit->value;
        $data['statusCapture']        = PaymentProfileFieldValue::Inherit->value;
        $data['statusPartialCapture'] = PaymentProfileFieldValue::Inherit->value;
        $data['statusPaid']           = PaymentProfileFieldValue::Inherit->value;
        $data['statusUnderpaid']      = PaymentProfileFieldValue::Inherit->value;
        $data['statusCancelation']    = PaymentProfileFieldValue::Inherit->value;
        $data['statusRefund']         = PaymentProfileFieldValue::Inherit->value;
        $data['statusPartialRefund']  = PaymentProfileFieldValue::Inherit->value;
        $data['statusDebit']          = PaymentProfileFieldValue::Inherit->value;
        $data['statusReminder']       = PaymentProfileFieldValue::Inherit->value;
        $data['statusVauthorization'] = PaymentProfileFieldValue::Inherit->value;
        $data['statusVsettlement']    = PaymentProfileFieldValue::Inherit->value;
        $data['statusTransfer']       = PaymentProfileFieldValue::Inherit->value;
        $data['statusInvoice']        = PaymentProfileFieldValue::Inherit->value;
        $data['statusFailed']         = PaymentProfileFieldValue::Inherit->value;

        return $data;
    }

    #[\Override]
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(
            [
                (new IdField('id', 'id'))->addFlags(
                    new PrimaryKey(),
                    new Required(),
                ),

                (new FkField(
                    'payment_method_id',
                    'paymentMethodId',
                    PaymentMethodDefinition::class,
                ))->addFlags(new Required()),
                new ManyToOneAssociationField(
                    'paymentMethod',
                    'payment_method_id',
                    PaymentMethodDefinition::class,
                    'id',
                    false,
                ),

                new FkField(
                    'sales_channel_id',
                    'salesChannelId',
                    SalesChannelDefinition::class,
                ),
                new ManyToOneAssociationField(
                    'salesChannel',
                    'sales_channel_id',
                    SalesChannelDefinition::class,
                    'id',
                    false,
                ),

                (new StringField('technical_name', 'technicalName'))->addFlags(new Required()),
                new BoolField('active', 'active'),
                new StringField('authorization_method', 'authorizationMethod', 32),
                new BoolField('provide_narrative_text', 'provideNarrativeText'),

                new StringField('merchant_id', 'merchantId'),
                new StringField('api_key', 'apiKey'),
                // Write-only for the Admin API: a role that may read profiles must not learn the PAYONE secrets.
                (new StringField('api_secret', 'apiSecret'))->removeFlag(ApiAware::class),
                new StringField('test_api_key', 'testApiKey'),
                (new StringField('test_api_secret', 'testApiSecret'))->removeFlag(ApiAware::class),
                // Whether the profile has its own secret instead of inheriting the plugin's, see PaymentProfileEntity.
                (new BoolField('api_secret_stored', 'apiSecretStored'))->addFlags(new Runtime()),
                (new BoolField('test_api_secret_stored', 'testApiSecretStored'))->addFlags(new Runtime()),

                new StringField('status_appointed', 'statusAppointed'),
                new StringField('status_capture', 'statusCapture'),
                new StringField('status_partial_capture', 'statusPartialCapture'),
                new StringField('status_paid', 'statusPaid'),
                new StringField('status_underpaid', 'statusUnderpaid'),
                new StringField('status_cancelation', 'statusCancelation'),
                new StringField('status_refund', 'statusRefund'),
                new StringField('status_partial_refund', 'statusPartialRefund'),
                new StringField('status_debit', 'statusDebit'),
                new StringField('status_reminder', 'statusReminder'),
                new StringField('status_vauthorization', 'statusVauthorization'),
                new StringField('status_vsettlement', 'statusVsettlement'),
                new StringField('status_transfer', 'statusTransfer'),
                new StringField('status_invoice', 'statusInvoice'),
                new StringField('status_failed', 'statusFailed'),

                new JsonField('extra_config', 'extraConfig'),
            ],
        );
    }
}
