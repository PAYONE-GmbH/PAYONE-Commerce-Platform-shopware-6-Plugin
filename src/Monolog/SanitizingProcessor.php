<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Monolog;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;

/**
 * Sanitizes every record of the plugin channel before any handler sees it, so the file log of the core gets the
 * same masked data as the plugin's log table.
 */
final readonly class SanitizingProcessor implements ProcessorInterface
{
    public function __construct(
        private SensitiveDataSanitizer $sanitizer,
    ) {
    }

    #[\Override]
    public function __invoke(LogRecord $record): LogRecord
    {
        try {
            return $record->with(
                message: $this->sanitizer->sanitizeString($record->message),
                context: $this->sanitizer->sanitizeArray($record->context),
                extra: $this->sanitizer->sanitizeArray($record->extra),
            );
        } catch (\Throwable $error) {
            // Logging must not break the caller, and unsanitized data must not reach a handler.
            return $record->with(
                message: 'Log record could not be sanitized.',
                context: [ 'sanitization_failed' => $error::class ],
                extra: [],
            );
        }
    }
}
