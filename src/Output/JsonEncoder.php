<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

use JsonException;

final class JsonEncoder
{
    public static function encode(mixed $value): string
    {
        try {
            return json_encode(
                $value,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
            ) . PHP_EOL;
        } catch (JsonException $error) {
            return json_encode([
                'error' => 'Unable to encode JSON report.',
                'error_message' => $error->getMessage(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        }
    }
}
