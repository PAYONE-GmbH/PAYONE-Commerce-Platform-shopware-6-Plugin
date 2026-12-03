<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Webhook;

use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;

/**
 * @psalm-type References = array{merchantReference: string|null}
 * @psalm-type StatusOutput = array{paymentStatus: string|null, openAmount?: int, collectedAmount?: int, cancelledAmount?: int, refundedAmount?: int, chargebackAmount?: int}
 * @psalm-type Event = array{
 *     id: string, merchantId: string, type: string, created: string,
 *     checkout: array{id: string|null, checkoutStatus: string|null, merchantReference: string|null, references: References, statusOutput?: StatusOutput},
 *     commerceCase: array{id: string|null, merchantReference: string|null},
 *     payment: array{id: string|null, status: string|null, paymentOutput: array{references: References}},
 *     paymentExecution: array{id: string|null, paymentId: string|null, merchantReference: string|null, events: list<array{paymentStatus: string|null}>},
 *     refund: array{refundOutput: array{references: References}}
 * }
 */
final class WebhookPayload
{
    /**
     * @param array<array-key, mixed> $data
     * @return Event
     */
    public static function fromArray(array $data): array
    {
        foreach ([
            'id',
            'merchantId',
            'type',
            'created',
        ] as $key) {
            $value = ArrayData::string($data, $key);

            if ('' === $value || strlen($value) > 100) {
                throw new \InvalidArgumentException('Invalid webhook metadata.', 400);
            }
        }
        $checkout     = ArrayData::array($data, 'checkout');
        $commerceCase = ArrayData::array($data, 'commerceCase');
        $payment      = ArrayData::array($data, 'payment');
        $execution    = ArrayData::array($data, 'paymentExecution');
        $events       = [];

        /** @var mixed $event */
        foreach (ArrayData::array($execution, 'events') as $event) {
            if (!is_array($event)) {
                throw new \InvalidArgumentException('Invalid payment execution event.', 400);
            }
            $events[] = [ 'paymentStatus' => ArrayData::nullableString($event, 'paymentStatus') ];
        }
        $result = [
            'id'               => ArrayData::string($data, 'id'),
            'merchantId'       => ArrayData::string($data, 'merchantId'),
            'type'             => ArrayData::string($data, 'type'),
            'created'          => ArrayData::string($data, 'created'),
            'checkout'         => [
                'id'                => self::identifier($checkout, 'id'),
                'checkoutStatus'    => ArrayData::nullableString($checkout, 'checkoutStatus'),
                'merchantReference' => self::identifier($checkout, 'merchantReference'),
                'references'        => self::references($checkout),
            ],
            'commerceCase'     => [
                'id'                => self::identifier($commerceCase, 'id'),
                'merchantReference' => self::identifier($commerceCase, 'merchantReference'),
            ],
            'payment'          => [
                'id'            => self::identifier($payment, 'id'),
                'status'        => ArrayData::nullableString($payment, 'status'),
                'paymentOutput' => [ 'references' => self::references(ArrayData::array($payment, 'paymentOutput')) ],
            ],
            'paymentExecution' => [
                'id'                => self::identifier($execution, 'id'),
                'paymentId'         => self::identifier($execution, 'paymentId'),
                'merchantReference' => self::identifier($execution, 'merchantReference'),
                'events'            => $events,
            ],
            'refund'           => [
                'refundOutput' => [
                    'references' => self::references(ArrayData::array(ArrayData::array($data, 'refund'), 'refundOutput')),
                ],
            ],
        ];

        if (isset($checkout['statusOutput'])) {
            $output  = ArrayData::array($checkout, 'statusOutput');
            $summary = [ 'paymentStatus' => ArrayData::nullableString($output, 'paymentStatus') ];

            foreach ([
                'openAmount',
                'collectedAmount',
                'cancelledAmount',
                'refundedAmount',
                'chargebackAmount',
            ] as $key) {
                if (isset($output[$key])) {
                    $value = ArrayData::integer($output, $key);

                    if ($value < 0) {
                        throw new \InvalidArgumentException('Invalid webhook summary.', 400);
                    }
                    $summary[$key] = $value;
                }
            }
            $result['checkout']['statusOutput'] = $summary;
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return References
     */
    private static function references(array $data): array
    {
        return [
            'merchantReference' => self::identifier(ArrayData::array($data, 'references'), 'merchantReference'),
        ];
    }

    /** @param array<array-key, mixed> $data */
    private static function identifier(array $data, string $key): string|null
    {
        $value = ArrayData::nullableString($data, $key);

        if (null !== $value && strlen($value) > 100) {
            throw new \InvalidArgumentException('Invalid webhook identifier.', 400);
        }

        return $value;
    }
}
