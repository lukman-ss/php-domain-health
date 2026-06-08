<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Http;

use RuntimeException;
use Throwable;

final class HttpError extends RuntimeException
{
    public const DNS = 'dns';
    public const SSL = 'ssl';
    public const TIMEOUT = 'timeout';
    public const CONNECTION = 'connection';
    public const CURL = 'curl';

    public function __construct(
        private readonly string $type,
        string $message,
        private readonly int $curlCode = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $curlCode, $previous);
    }

    public static function fromCurl(int $curlCode, string $message): self
    {
        return new self(self::typeFromCurlCode($curlCode), $message, $curlCode);
    }

    public function type(): string
    {
        return $this->type;
    }

    public function curlCode(): int
    {
        return $this->curlCode;
    }

    private static function typeFromCurlCode(int $curlCode): string
    {
        return match ($curlCode) {
            CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY => self::DNS,
            CURLE_OPERATION_TIMEDOUT => self::TIMEOUT,
            CURLE_SSL_CONNECT_ERROR,
            CURLE_SSL_CERTPROBLEM,
            CURLE_SSL_CACERT_BADFILE,
            CURLE_SSL_CIPHER,
            CURLE_SSL_CACERT => self::SSL,
            CURLE_COULDNT_CONNECT,
            CURLE_RECV_ERROR,
            CURLE_SEND_ERROR => self::CONNECTION,
            default => self::CURL,
        };
    }
}
