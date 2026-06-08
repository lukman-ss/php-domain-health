<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Support;

use JsonException;

final class JsonDecoder
{
    /**
     * @return array{payload: array<mixed>|null, error: string|null}
     */
    public static function decodeArray(string $json): array
    {
        try {
            $payload = json_decode($json, true, 512, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            return [
                'payload' => null,
                'error' => $error->getMessage(),
            ];
        }

        if (!is_array($payload)) {
            return [
                'payload' => null,
                'error' => 'Decoded JSON is not an object or array.',
            ];
        }

        return [
            'payload' => $payload,
            'error' => null,
        ];
    }
}
