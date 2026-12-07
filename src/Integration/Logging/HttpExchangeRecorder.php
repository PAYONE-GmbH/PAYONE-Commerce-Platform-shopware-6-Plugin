<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Logging;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Records the raw HTTP traffic of the PAYONE SDK while an ApiAudit call is running,
 * so the audit log shows exactly what PAYONE answered, error responses included.
 */
final class HttpExchangeRecorder
{
    public const MIDDLEWARE = 'pcp_http_exchange';

    private const MAX_BODY_BYTES = 1048576;

    /** @var array<int, list<array<string, mixed>>> */
    private array $scopes = [];

    public function begin(): void
    {
        $this->scopes[] = [];
    }

    /** @return list<array<string, mixed>> */
    public function end(): array
    {
        return array_pop($this->scopes) ?? [];
    }

    /** @return callable(callable): callable */
    public function middleware(): callable
    {
        return fn (callable $handler): callable => function (
            RequestInterface $request,
            array $options,
        ) use ($handler): PromiseInterface {
            if ([] === $this->scopes) {
                /** @var PromiseInterface $promise */
                $promise = $handler($request, $options);

                return $promise;
            }
            $started  = hrtime(true);
            $exchange = [
                'method'  => $request->getMethod(),
                'uri'     => (string) $request->getUri(),
                'request' => $this->body($request->getBody()),
            ];

            /** @var PromiseInterface $promise */
            $promise = $handler($request, $options);

            return $promise->then(
                function (ResponseInterface $response) use ($exchange, $started): ResponseInterface {
                    $this->add(
                        $exchange + [
                            'status_code' => $response->getStatusCode(),
                            'duration_ms' => $this->duration($started),
                            'response'    => $this->body($response->getBody()),
                        ],
                    );

                    return $response;
                },
                function (mixed $reason) use ($exchange, $started): PromiseInterface {
                    $this->add(
                        $exchange + [
                            'status_code' => null,
                            'duration_ms' => $this->duration($started),
                            'error'       => $reason instanceof \Throwable ? $reason->getMessage() : 'Request failed.',
                        ],
                    );

                    return Create::rejectionFor($reason);
                },
            );
        };
    }

    /** @param array<string, mixed> $exchange */
    private function add(array $exchange): void
    {
        $scope = array_key_last($this->scopes);

        if (null !== $scope) {
            $this->scopes[$scope][] = $exchange;
        }
    }

    /**
     * Only JSON is kept: the sanitizer redacts by key, so free text could leak personal data.
     *
     * @return array<array-key, mixed>|string|null
     */
    private function body(StreamInterface $stream): array|string|null
    {
        if (!$stream->isSeekable()) {
            return '[unreadable body]';
        }
        $size = $stream->getSize();

        if (0 === $size) {
            return null;
        }

        if (null === $size || $size > self::MAX_BODY_BYTES) {
            return sprintf('[body not logged, %s bytes]', $size ?? 'unknown');
        }
        $stream->rewind();
        $contents = $stream->getContents();
        $stream->rewind();

        try {
            /** @var array<array-key, mixed>|scalar|null $decoded */
            $decoded = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return sprintf('[non-JSON body, %d bytes]', strlen($contents));
        }

        return is_array($decoded) ? $decoded : sprintf('[non-JSON body, %d bytes]', strlen($contents));
    }

    private function duration(int $started): float
    {
        return (float) (hrtime(true) - $started) / 1000000.0;
    }
}
