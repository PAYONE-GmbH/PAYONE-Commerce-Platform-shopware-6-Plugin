<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Serializer\Normalizer;

use Monolog\Level;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStruct;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class PluginConfigDenormalizer implements DenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): PluginConfigStruct {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                PluginConfigStruct::class,
                \get_debug_type($data),
            ));
        }

        return new PluginConfigStruct(
            active: \array_key_exists('active', $data) && $data['active'],
            minimumLogLevel: \array_key_exists('minimumLogLevel', $data)
                ? (int) $data['minimumLogLevel']
                : Level::Debug->value,
            keepLogsDays: match (true) {
                !\array_key_exists('keepLogsDays', $data) => 30,
                'forever' === $data['keepLogsDays']       => null,
                \is_numeric($data['keepLogsDays'])        => (int) $data['keepLogsDays'],
                default                                   => 30,
            },
            updateCheck: !\array_key_exists('updateCheck', $data) || (bool) $data['updateCheck'],
            merchantId: \array_key_exists('merchantId', $data) ? (string) $data['merchantId'] : '',
            apiKey: \array_key_exists('apiKey', $data) ? (string) $data['apiKey'] : '',
            apiSecret: \array_key_exists('apiSecret', $data) ? (string) $data['apiSecret'] : '',
            testApiKey: \array_key_exists('testApiKey', $data) ? (string) $data['testApiKey'] : '',
            testApiSecret: \array_key_exists('testApiSecret', $data) ? (string) $data['testApiSecret'] : '',
            environment: \array_key_exists('environment', $data) ? (string) $data['environment'] : 'test',
            authorizationMethod: \array_key_exists('authorizationMethod', $data)
                ? (string) $data['authorizationMethod']
                : 'preauthorization',
            saveUserEnteredDataToCustomer: \array_key_exists('saveUserEnteredDataToCustomer', $data)
                && $data['saveUserEnteredDataToCustomer'],
            submitOrderLineItems: \array_key_exists('submitOrderLineItems', $data)
                && $data['submitOrderLineItems'],
            statusAppointed: \array_key_exists('statusAppointed', $data)
                ? (string) $data['statusAppointed']
                : 'reopen',
            statusCapture: \array_key_exists('statusCapture', $data)
                ? (string) $data['statusCapture']
                : 'paid',
            statusPartialCapture: \array_key_exists('statusPartialCapture', $data)
                ? (string) $data['statusPartialCapture']
                : 'paid_partially',
            statusPaid: \array_key_exists('statusPaid', $data) ? (string) $data['statusPaid'] : 'paid',
            statusUnderpaid: \array_key_exists('statusUnderpaid', $data)
                ? (string) $data['statusUnderpaid']
                : 'paid_partially',
            statusCancelation: \array_key_exists('statusCancelation', $data)
                ? (string) $data['statusCancelation']
                : 'cancel',
            statusRefund: \array_key_exists('statusRefund', $data)
                ? (string) $data['statusRefund']
                : 'refund',
            statusPartialRefund: \array_key_exists('statusPartialRefund', $data)
                ? (string) $data['statusPartialRefund']
                : 'refund_partially',
            statusDebit: \array_key_exists('statusDebit', $data) ? (string) $data['statusDebit'] : 'paid',
            statusReminder: \array_key_exists('statusReminder', $data)
                ? (string) $data['statusReminder']
                : 'remind',
            statusVauthorization: \array_key_exists('statusVauthorization', $data)
                ? (string) $data['statusVauthorization']
                : '',
            statusVsettlement: \array_key_exists('statusVsettlement', $data)
                ? (string) $data['statusVsettlement']
                : '',
            statusTransfer: \array_key_exists('statusTransfer', $data)
                ? (string) $data['statusTransfer']
                : 'cancel',
            statusInvoice: \array_key_exists('statusInvoice', $data)
                ? (string) $data['statusInvoice']
                : 'paid',
            statusFailed: \array_key_exists('statusFailed', $data)
                ? (string) $data['statusFailed']
                : 'cancel',
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return PluginConfigStruct::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ PluginConfigStruct::class => false ];
    }
}
