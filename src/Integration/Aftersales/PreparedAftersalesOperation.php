<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

final readonly class PreparedAftersalesOperation
{
    /**
     * @param \Closure(): object $call
     * @param array<string, mixed> $plan
     */
    public function __construct(
        public object $request,
        public \Closure $call,
        public array $plan,
        public bool $switchToExecution = false,
    ) {
    }
}
