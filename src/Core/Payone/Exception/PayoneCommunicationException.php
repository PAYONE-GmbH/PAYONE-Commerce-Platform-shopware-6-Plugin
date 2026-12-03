<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Exception;

final class PayoneCommunicationException extends PayoneException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $uri,
        private readonly string $httpMethod,
        \Throwable|null $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getHttpMethod(): string
    {
        return $this->httpMethod;
    }
}
