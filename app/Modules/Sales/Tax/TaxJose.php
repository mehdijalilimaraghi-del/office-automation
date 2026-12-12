<?php

namespace App\Modules\Sales\Tax;

use App\Modules\Sales\Services\TaxCredentialValidator;
use DateTimeInterface;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Encryption\Algorithm\ContentEncryption\A256GCM;
use Jose\Component\Encryption\Algorithm\KeyEncryption\RSAOAEP256;
use Jose\Component\Encryption\JWEBuilder;
use Jose\Component\Encryption\Serializer\CompactSerializer as JweSerializer;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer as JwsSerializer;
use RuntimeException;
use SensitiveParameter;

final class TaxJose
{
    public function sign(string $payload, #[SensitiveParameter] string $certificate, #[SensitiveParameter] string $key, #[SensitiveParameter] ?string $password = null, ?DateTimeInterface $at = null): string
    {
        json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        app(TaxCredentialValidator::class)->inspect($certificate, $key, $password);
        try {
            $private = openssl_pkey_get_private($key, $password ?? '');
            $details = openssl_pkey_get_details($private);
            $values = ['kty' => 'RSA'];
            foreach (['n' => 'n', 'e' => 'e', 'd' => 'd', 'p' => 'p', 'q' => 'q', 'dp' => 'dmp1', 'dq' => 'dmq1', 'qi' => 'iqmp'] as $name => $source) {
                $values[$name] = rtrim(strtr(base64_encode($details['rsa'][$source]), '+/', '-_'), '=');
            }
            $jwk = new JWK($values);
            openssl_x509_export($certificate, $pem);
            $der = preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);
            $header = ['alg' => 'RS256', 'x5c' => [$der], 'sigT' => ($at ? \DateTimeImmutable::createFromInterface($at) : new \DateTimeImmutable)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), 'typ' => 'jose', 'crit' => ['sigT'], 'cty' => 'text/plain'];
            $jws = (new JWSBuilder(new AlgorithmManager([new RS256])))->withPayload($payload)->addSignature($jwk, $header)->build();

            return (new JwsSerializer)->serialize($jws, 0);
        } catch (\Throwable) {
            throw new RuntimeException('Tax signature could not be created.');
        }
    }

    public function encrypt(string $signedPayload, string $publicKeyBase64, string $keyId): string
    {
        $der = base64_decode($publicKeyBase64, true);
        if (! $der || strlen($der) > 16384 || $keyId === '' || strlen($keyId) > 255) {
            throw new RuntimeException('Invalid tax server encryption key.');
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $details = openssl_pkey_get_details(openssl_pkey_get_public($pem) ?: throw new RuntimeException('Invalid tax server encryption key.'));
        if ($details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            throw new RuntimeException('Tax server RSA key is too short.');
        }
        try {
            $key = (new JWKFactory)->fromKey($pem);
            $jwe = (new JWEBuilder(new AlgorithmManager([new RSAOAEP256, new A256GCM])))->withPayload($signedPayload)->withSharedProtectedHeader(['alg' => 'RSA-OAEP-256', 'enc' => 'A256GCM', 'kid' => $keyId])->addRecipient($key)->build();

            return (new JweSerializer)->serialize($jwe, 0);
        } catch (\Throwable) {
            throw new RuntimeException('Tax envelope could not be encrypted.');
        }
    }

    public static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
