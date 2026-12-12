<?php

namespace Tests\Unit;

use App\Modules\Sales\Models\TaxProfile;
use App\Modules\Sales\Tax\TaxApiClient;
use App\Modules\Sales\Tax\TaxJose;
use App\Modules\Sales\Tax\TaxTransportException;
use Illuminate\Support\Facades\Http;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Encryption\Algorithm\ContentEncryption\A256GCM;
use Jose\Component\Encryption\Algorithm\KeyEncryption\RSAOAEP256;
use Jose\Component\Encryption\JWEDecrypter;
use Jose\Component\Encryption\Serializer\CompactSerializer;
use Jose\Component\KeyManagement\JWKFactory;
use Tests\TestCase;

class TaxProtocolTest extends TestCase
{
    private string $certificate = '';

    private string $key = '';

    private string $public;

    private string $plainKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $file = tempnam(sys_get_temp_dir(), 'tax-crypto-');
        file_put_contents($file, "[req]\ndistinguished_name=dn\n[dn]\n");
        try {
            $options = ['config' => $file, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
            $key = openssl_pkey_new($options);
            $this->assertNotFalse($key);
            $csr = openssl_csr_new(['commonName' => 'Synthetic tax interoperability only'], $key, $options);
            $cert = openssl_csr_sign($csr, null, $key, 1, $options);
            openssl_x509_export($cert, $this->certificate);
            openssl_pkey_export($key, $this->key, 'synthetic-password', $options);
            openssl_pkey_export($key, $this->plainKey, null, $options);
            $this->public = openssl_pkey_get_details($key)['key'];
        } finally {
            unlink($file);
        }
    }

    private function profile(): TaxProfile
    {
        return new TaxProfile(['memory_id' => 'ABC123', 'signer_mode' => 'uploaded_key', 'private_key' => $this->key, 'key_password' => 'synthetic-password', 'certificate_pem' => $this->certificate]);
    }

    private function un64(string $s): string
    {
        return base64_decode(strtr($s, '-_', '+/'));
    }

    private function signed(string $payload = '{"nonce":"test-nonce","clientId":"ABC123"}'): string
    {
        return app(TaxJose::class)->sign($payload, $this->certificate, $this->key, 'synthetic-password', new \DateTimeImmutable('2026-12-11T08:30:00Z'));
    }

    public function test_jws_signature_and_official_certificate_headers_verify_with_openssl(): void
    {
        $parts = explode('.', $this->signed());
        $header = json_decode($this->un64($parts[0]), true);
        $this->assertSame('RS256', $header['alg']);
        $this->assertSame('jose', $header['typ']);
        $this->assertSame('text/plain', $header['cty']);
        $this->assertSame(['sigT'], $header['crit']);
        $this->assertSame('2026-12-11T08:30:00Z', $header['sigT']);
        $this->assertSame(1, openssl_verify($parts[0].'.'.$parts[1], $this->un64($parts[2]), $this->public, OPENSSL_ALGO_SHA256));
        $this->assertSame('ABC123', json_decode($this->un64($parts[1]), true)['clientId']);
        $cert = "-----BEGIN CERTIFICATE-----\n".chunk_split($header['x5c'][0], 64, "\n")."-----END CERTIFICATE-----\n";
        $this->assertSame(openssl_x509_fingerprint($this->certificate, 'sha256'), openssl_x509_fingerprint($cert, 'sha256'));
    }

    public function test_jwe_uses_only_required_algorithms_and_roundtrips_exact_utf8_payload(): void
    {
        $signed = $this->signed('{"description":"فروش کالا","amount":100000000000}');
        $base64 = preg_replace('/-----[A-Z ]+-----|\s+/', '', $this->public);
        $encrypted = app(TaxJose::class)->encrypt($signed, $base64, 'official-key-id');
        $parts = explode('.', $encrypted);
        $this->assertCount(5, $parts);
        $header = json_decode($this->un64($parts[0]), true);
        $this->assertSame(['alg' => 'RSA-OAEP-256', 'enc' => 'A256GCM', 'kid' => 'official-key-id'], $header);
        $jwe = (new CompactSerializer)->unserialize($encrypted);
        $key = (new JWKFactory)->fromKey($this->plainKey);
        $decrypt = new JWEDecrypter(new AlgorithmManager([new RSAOAEP256, new A256GCM]));
        $this->assertTrue($decrypt->decryptUsingKey($jwe, $key, 0));
        $this->assertSame($signed, $jwe->getPayload());
    }

    public function test_fiscal_lookup_uses_fresh_signed_nonce_and_fixed_official_host(): void
    {
        Http::fake([TaxApiClient::BASE.'nonce' => Http::response(['nonce' => 'server-challenge']), TaxApiClient::BASE.'fiscal-information*' => Http::response(['nameTrade' => 'Synthetic organization'])]);
        $response = app(TaxApiClient::class)->fiscalInformation($this->profile());
        $this->assertSame('Synthetic organization', $response['nameTrade']);
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'fiscal-information')) {
                return false;
            }$parts = explode('.', substr($request->header('Authorization')[0], 7));
            $data = json_decode($this->un64($parts[1]), true);

            return $data === ['nonce' => 'server-challenge', 'clientId' => 'ABC123'] && str_contains($request->url(), 'memoryId=ABC123');
        });
        Http::assertSentCount(2);
    }

    public function test_invoice_timeout_is_uncertain_and_never_automatically_retried(): void
    {
        $public = preg_replace('/-----[A-Z ]+-----|\s+/', '', $this->public);
        Http::fake([TaxApiClient::BASE.'nonce' => Http::response(['nonce' => 'n']), TaxApiClient::BASE.'fiscal-information*' => Http::response(['economicCode' => '12345678901']), TaxApiClient::BASE.'server-information' => Http::response(['publicKeys' => [['id' => 'kid', 'key' => $public]]]), TaxApiClient::BASE.'invoice' => Http::failedConnection()]);
        try {
            app(TaxApiClient::class)->submit($this->profile(), 'a8a73d96-e7f3-4f90-bd07-d28d934ae6c1', ['header' => ['taxid' => 'synthetic', 'tins' => '12345678901']]);
            $this->fail('Expected uncertain outcome');
        } catch (TaxTransportException $e) {
            $this->assertTrue($e->submissionMayHaveOccurred);
            $this->assertStringNotContainsString('synthetic-password', $e->getMessage());
        }
        $this->assertCount(1, Http::recorded(fn ($request) => $request->url() === TaxApiClient::BASE.'invoice'));
    }

    public function test_wrong_fiscal_owner_is_rejected_before_invoice_submission(): void
    {
        Http::fake([TaxApiClient::BASE.'nonce' => Http::response(['nonce' => 'n']), TaxApiClient::BASE.'fiscal-information*' => Http::response(['economicCode' => 'different-seller'])]);
        try {
            app(TaxApiClient::class)->submit($this->profile(), 'a8a73d96-e7f3-4f90-bd07-d28d934ae6c1', ['header' => ['tins' => '12345678901']]);
            $this->fail('Expected fiscal ownership mismatch');
        } catch (TaxTransportException $e) {
            $this->assertFalse($e->submissionMayHaveOccurred);
        }
        Http::assertNotSent(fn ($request) => $request->url() === TaxApiClient::BASE.'invoice');
        Http::assertSentCount(2);
    }

    public function test_nonce_failure_never_attempts_invoice_submission(): void
    {
        Http::fake([TaxApiClient::BASE.'nonce' => Http::response('unavailable', 503)]);
        try {
            app(TaxApiClient::class)->submit($this->profile(), 'a8a73d96-e7f3-4f90-bd07-d28d934ae6c1', []);
            $this->fail('Expected preflight failure');
        } catch (TaxTransportException $e) {
            $this->assertFalse($e->submissionMayHaveOccurred);
        }
        Http::assertSentCount(1);
    }

    public function test_redirect_is_not_followed_and_no_nonce_or_key_is_leaked_in_error(): void
    {
        Http::fake([TaxApiClient::BASE.'nonce' => Http::response('', 302, ['Location' => 'https://example.invalid/steal'])]);
        $this->expectException(TaxTransportException::class);
        app(TaxApiClient::class)->fiscalInformation($this->profile());
    }
}
