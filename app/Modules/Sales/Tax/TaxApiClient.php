<?php

namespace App\Modules\Sales\Tax;

use App\Modules\Sales\Models\TaxProfile;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

final class TaxApiClient implements TaxGateway
{
    public const BASE = 'https://tp.tax.gov.ir/requestsmanager/api/v2/';

    public function __construct(private Factory $http, private TaxJose $jose) {}

    private function request(TaxProfile $profile, string $path, string $method = 'GET', ?array $body = null, array $query = []): array
    {
        if (! in_array($path, ['server-information', 'fiscal-information', 'taxpayer', 'inquiry-by-uid', 'inquiry-invoice-status', 'invoice'], true)) {
            throw new \LogicException('Unapproved tax API operation.');
        }
        if ($profile->signer_mode !== 'uploaded_key' || ! $profile->private_key || ! $profile->certificate_pem) {
            throw new TaxTransportException;
        }
        try {
            $nonce = $this->decode($this->http->acceptJson()->connectTimeout(10)->timeout(30)->withoutRedirecting()->get(self::BASE.'nonce'));
            if (! is_string($nonce['nonce'] ?? null) || $nonce['nonce'] === '' || strlen($nonce['nonce']) > 4096) {
                throw new TaxTransportException;
            }
            $token = $this->jose->sign(TaxJose::json(['nonce' => $nonce['nonce'], 'clientId' => $profile->memory_id]), $profile->certificate_pem, $profile->private_key, $profile->key_password);
        } catch (\Throwable) {
            throw new TaxTransportException;
        }
        $url = self::BASE.$path.($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $pending = $this->http->acceptJson()->withToken($token)->withHeaders(['Accept-Charset' => 'utf-8'])->connectTimeout(10)->timeout(30)->withoutRedirecting();
        $sending = $path === 'invoice' && $method === 'POST';
        try {
            $response = $method === 'POST' ? $pending->withBody(TaxJose::json($body ?? []), 'application/json')->post($url) : $pending->get($url);

            return $this->decode($response, $sending);
        } catch (TaxTransportException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new TaxTransportException($sending);
        }
    }

    private function decode(Response $r, bool $sending = false): array
    {
        if (! $r->successful() || strlen($r->body()) > 2097152) {
            throw new TaxTransportException($sending, $r->status());
        }
        try {
            $data = json_decode($r->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new TaxTransportException($sending, $r->status());
        }
        if (! is_array($data)) {
            throw new TaxTransportException($sending, $r->status());
        }

        return $data;
    }

    public function serverInformation(TaxProfile $p): array
    {
        return $this->request($p, 'server-information');
    }

    public function fiscalInformation(TaxProfile $p): array
    {
        return $this->request($p, 'fiscal-information', query: ['memoryId' => $p->memory_id]);
    }

    public function taxpayer(TaxProfile $p, string $economicCode): array
    {
        return $this->request($p, 'taxpayer', query: ['economicCode' => $economicCode]);
    }

    public function submit(TaxProfile $p, string $uid, array $invoice): array
    {
        if (! Str::isUuid($uid)) {
            throw new \InvalidArgumentException('A persisted request UUID is required.');
        }
        $fiscal = $this->fiscalInformation($p);
        $seller = $invoice['header']['tins'] ?? null;
        if (! is_string($seller) || $seller === '' || ($fiscal['economicCode'] ?? null) !== $seller) {
            throw new TaxTransportException;
        }
        $info = $this->serverInformation($p);
        $keys = $info['publicKeys'] ?? [];
        if (! $keys || ! is_array($keys)) {
            throw new TaxTransportException;
        }
        $key = $keys[0];
        $signed = $this->jose->sign(TaxJose::json($invoice), $p->certificate_pem, $p->private_key, $p->key_password);
        $payload = $this->jose->encrypt($signed, (string) ($key['key'] ?? ''), (string) ($key['id'] ?? ''));

        return $this->request($p, 'invoice', 'POST', [['header' => ['requestTraceId' => $uid, 'fiscalId' => $p->memory_id], 'payload' => $payload]]);
    }

    public function inquiry(TaxProfile $p, string $uid, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->request($p, 'inquiry-by-uid', query: ['fiscalId' => $p->memory_id, 'uidList' => $uid, 'start' => $start->format('Y-m-d\TH:i:s.uP'), 'end' => $end->format('Y-m-d\TH:i:s.uP')]);
    }

    public function buyerStatus(TaxProfile $p, string $taxId): array
    {
        return $this->request($p, 'inquiry-invoice-status', query: ['taxIds' => $taxId]);
    }
}
