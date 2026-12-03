<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Removes empty objects from PAYONE responses that the PHP SDK cannot read.
 *
 * For a secured invoice (3390) the API answers with an empty `paymentProduct3392SpecificInput`, but the SDK model
 * requires `bankAccountInformation` and fails on the whole response. An empty object carries no information, so
 * dropping it changes nothing for us. Can go once the SDK accepts it (still the case in pcp-serversdk-php 1.15).
 */
final class SdkResponseCompatibility
{
    public const MIDDLEWARE = 'pcp_sdk_response_compatibility';

    /** Properties the SDK can only read with content. */
    private const EMPTY_PROPERTIES = [ 'paymentProduct3392SpecificInput' ];

    /** @return callable(callable): callable */
    public static function middleware(): callable
    {
        return static fn (callable $handler): callable => static function (
            RequestInterface $request,
            array $options,
        ) use ($handler): PromiseInterface {
            /** @var PromiseInterface $promise */
            $promise = $handler($request, $options);

            return $promise->then(static fn (ResponseInterface $response): ResponseInterface => self::clean($response));
        };
    }

    public static function clean(ResponseInterface $response): ResponseInterface
    {
        $body = (string) $response->getBody();

        if (!self::mentionsEmptyProperty($body)) {
            $response->getBody()->rewind();

            return $response;
        }

        try {
            // Objects stay objects, so everything else is encoded exactly as PAYONE sent it.
            /** @var mixed $data */
            $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            $response->getBody()->rewind();

            return $response;
        }

        $cleaned = json_encode(
            self::removeEmpty($data),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        );

        return $response->withBody(Utils::streamFor($cleaned));
    }

    private static function mentionsEmptyProperty(string $body): bool
    {
        foreach (self::EMPTY_PROPERTIES as $property) {
            if (str_contains($body, '"' . $property . '"')) {
                return true;
            }
        }

        return false;
    }

    private static function removeEmpty(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::removeEmpty(...), $value);
        }

        if (!$value instanceof \stdClass) {
            return $value;
        }

        /** @var mixed $child */
        foreach (get_object_vars($value) as $property => $child) {
            if (in_array($property, self::EMPTY_PROPERTIES, true)
                && ([] === $child || $child instanceof \stdClass && [] === get_object_vars($child))) {
                unset($value->{$property});

                continue;
            }
            $value->{$property} = self::removeEmpty($child);
        }

        return $value;
    }
}
