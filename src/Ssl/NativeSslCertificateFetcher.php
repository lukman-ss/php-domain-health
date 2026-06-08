<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Ssl;

use DateTimeImmutable;
use DateTimeZone;

final class NativeSslCertificateFetcher implements SslCertificateFetcher
{
    public function fetch(string $host, int $timeout = 10): SslCertificate
    {
        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);

        $errorCode = 0;
        $errorMessage = '';
        $client = @stream_socket_client(
            'ssl://' . $host . ':443',
            $errorCode,
            $errorMessage,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if ($client === false) {
            throw new SslCertificateError($errorMessage !== '' ? $errorMessage : 'Unable to connect to SSL endpoint.');
        }

        $parameters = stream_context_get_params($client);
        fclose($client);

        $certificate = $parameters['options']['ssl']['peer_certificate'] ?? null;

        if ($certificate === null) {
            throw new SslCertificateError('SSL certificate not available.');
        }

        $parsed = openssl_x509_parse($certificate);

        if ($parsed === false) {
            throw new SslCertificateError('Unable to parse SSL certificate.');
        }

        return new SslCertificate(
            issuer: $this->nameFrom($parsed['issuer'] ?? []),
            commonName: $this->commonNameFrom($parsed['subject'] ?? []),
            validFrom: $this->dateFromTimestamp($parsed['validFrom_time_t'] ?? null),
            validTo: $this->dateFromTimestamp($parsed['validTo_time_t'] ?? null),
        );
    }

    /**
     * @param mixed $issuer
     */
    private function nameFrom(mixed $issuer): string
    {
        if (!is_array($issuer)) {
            return 'Unknown';
        }

        foreach (['O', 'CN', 'OU'] as $key) {
            if (isset($issuer[$key]) && is_scalar($issuer[$key]) && (string) $issuer[$key] !== '') {
                return (string) $issuer[$key];
            }
        }

        return 'Unknown';
    }

    /**
     * @param mixed $subject
     */
    private function commonNameFrom(mixed $subject): string
    {
        if (!is_array($subject) || !isset($subject['CN']) || !is_scalar($subject['CN'])) {
            return 'Unknown';
        }

        return (string) $subject['CN'];
    }

    private function dateFromTimestamp(mixed $timestamp): DateTimeImmutable
    {
        if (!is_int($timestamp)) {
            throw new SslCertificateError('SSL certificate validity date not available.');
        }

        return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'));
    }
}
