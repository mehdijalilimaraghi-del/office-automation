<?php

namespace App\Modules\Sales\Services;

use Illuminate\Validation\ValidationException;

class TaxCredentialValidator
{
    public function normalizeCertificate(#[\SensitiveParameter] string $certificate): string
    {
        if (strlen($certificate) > 65536) {
            throw ValidationException::withMessages(['certificate_file' => 'حجم فایل گواهی بیش از حد مجاز است.']);
        }
        $pem = str_starts_with(ltrim($certificate), '-----BEGIN CERTIFICATE-----') ? ltrim($certificate) : "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($certificate), 64, "\n")."-----END CERTIFICATE-----\n";
        $parsed = @openssl_x509_read($pem);
        if (! $parsed || ! openssl_x509_export($parsed, $normalized)) {
            throw ValidationException::withMessages(['certificate_file' => 'فایل گواهی باید دارای ساختار معتبر PEM یا DER باشد.']);
        }

        return $normalized;
    }

    public function inspect(#[\SensitiveParameter] string $certificate, #[\SensitiveParameter] string $key, #[\SensitiveParameter] ?string $password): array
    {
        $certificate = $this->normalizeCertificate($certificate);
        $fail = fn () => throw ValidationException::withMessages(['certificate_file' => 'گواهی و کلید معتبر، منطبق و دارای اعتبار زمانی را بارگذاری کنید.']);
        if (! str_starts_with(ltrim($certificate), '-----BEGIN CERTIFICATE-----') || ! preg_match('/\A\s*-----BEGIN (?:ENCRYPTED PRIVATE KEY|PRIVATE KEY|RSA PRIVATE KEY)-----/', $key) || strlen($certificate) > 65536 || strlen($key) > 65536) {
            $fail();
        }
        try {
            $cert = @openssl_x509_read($certificate);
            $private = @openssl_pkey_get_private($key, $password ?? '');
        } catch (\Throwable) {
            $fail();
        }
        if (! $cert || ! $private || ! @openssl_x509_check_private_key($cert, $private)) {
            $fail();
        }
        $details = openssl_pkey_get_details($private);
        $info = openssl_x509_parse($cert);
        if (! $info || ! $details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048 || ($info['validFrom_time_t'] ?? PHP_INT_MAX) > time() || ($info['validTo_time_t'] ?? 0) <= time()) {
            $fail();
        }

        return ['thumbprint' => strtoupper(openssl_x509_fingerprint($cert, 'sha256')), 'subject' => $info['subject']['CN'] ?? '', 'issuer' => $info['issuer']['CN'] ?? '', 'valid_from' => gmdate('c', $info['validFrom_time_t']), 'valid_to' => gmdate('c', $info['validTo_time_t']), 'key_bits' => $details['bits'], 'check' => 'local_pair_only'];
    }
}
