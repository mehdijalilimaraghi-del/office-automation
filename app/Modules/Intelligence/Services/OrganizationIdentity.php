<?php

namespace App\Modules\Intelligence\Services;

use App\Models\User;
use App\Modules\Intelligence\Models\IdentityLink;
use App\Modules\Intelligence\Models\IntegrationProvider;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class OrganizationIdentity
{
    private function provider(int $id): IntegrationProvider
    {
        $p = IntegrationProvider::findOrFail($id);
        abort_unless($p->is_active && $p->driver === 'oidc' && User::find($p->owner_id)?->isActive() && User::find($p->owner_id)?->hasPermission('settings.manage'), 403);

        return $p;
    }

    private function metadata(IntegrationProvider $p): array
    {
        $c = $p->configuration;
        $issuer = rtrim($c['issuer'], '/');
        $endpoint = $issuer.'/.well-known/openid-configuration';
        $data = Cache::remember('oidc:metadata:'.$p->id.':'.$p->revision, 300, function () use ($c, $endpoint) {
            $r = app(EndpointPolicy::class)->client($endpoint, $c['allowed_hosts'], (bool) ($c['allow_lan'] ?? false))->acceptJson()->get($endpoint);
            if (! $r->successful()) {
                throw new \DomainException('identity_metadata_unavailable');
            }

            return $r->json();
        });
        if (! is_array($data) || ($data['issuer'] ?? null) !== $c['issuer'] || ! in_array('code', $data['response_types_supported'] ?? [], true) || ! in_array('RS256', $data['id_token_signing_alg_values_supported'] ?? [], true) || ! in_array('S256', $data['code_challenge_methods_supported'] ?? [], true)) {
            throw new \DomainException('identity_metadata_invalid');
        }
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $name) {
            app(EndpointPolicy::class)->inspect($data[$name] ?? '', $c['allowed_hosts'], (bool) ($c['allow_lan'] ?? false));
        }

        return $data;
    }

    public function start(Request $r, int $id): string
    {
        $p = $this->provider($id);
        $metadata = $this->metadata($p);
        $redirect = route('intelligence.identity.callback');
        if (! str_starts_with($redirect, 'https://')) {
            throw new \DomainException('identity_https_required');
        }
        $state = Str::random(64);
        $nonce = Str::random(64);
        $verifier = Str::random(96);
        $intents = $r->session()->get('organization_identity', []);
        $intents = array_filter($intents, fn ($entry) => ($entry['expires'] ?? 0) > time());
        if (count($intents) >= 5) {
            array_shift($intents);
        }
        $intents[hash('sha256', $state)] = ['provider' => $p->id, 'revision' => $p->revision, 'expires' => time() + 600, 'nonce' => $nonce, 'verifier' => Crypt::encryptString($verifier), 'redirect' => $redirect];
        $r->session()->put('organization_identity', $intents);

        return $metadata['authorization_endpoint'].'?'.http_build_query(['client_id' => $p->configuration['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code', 'scope' => 'openid', 'state' => $state, 'nonce' => $nonce, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'], '', '&', PHP_QUERY_RFC3986);
    }

    public function complete(Request $r): User
    {
        $state = $r->query('state');
        if (! is_string($state) || strlen($state) !== 64) {
            throw new \DomainException('identity_state_invalid');
        }$key = hash('sha256', $state);
        $intents = $r->session()->get('organization_identity', []);
        $intent = $intents[$key] ?? null;
        unset($intents[$key]);
        $r->session()->put('organization_identity', $intents);
        if (! $intent || $intent['expires'] < time() || $r->has('error') || ! is_string($r->query('code')) || strlen($r->query('code')) > 4096) {
            throw new \DomainException('identity_transaction_invalid');
        }
        $p = $this->provider($intent['provider']);
        if ($p->revision !== $intent['revision']) {
            throw new \DomainException('identity_configuration_changed');
        }$c = $p->configuration;
        $metadata = $this->metadata($p);
        $method = $c['token_auth_method'] ?? 'client_secret_basic';
        if (! in_array($method, $metadata['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'], true)) {
            throw new \DomainException('identity_auth_method_unsupported');
        }
        $body = ['grant_type' => 'authorization_code', 'code' => $r->query('code'), 'redirect_uri' => $intent['redirect'], 'code_verifier' => Crypt::decryptString($intent['verifier'])];
        $client = app(EndpointPolicy::class)->client($metadata['token_endpoint'], $c['allowed_hosts'], (bool) ($c['allow_lan'] ?? false))->asForm()->acceptJson();
        if ($method === 'client_secret_basic') {
            $client = $client->withBasicAuth(urlencode($c['client_id']), urlencode($p->secrets['client_secret'] ?? ''));
        } else {
            $body['client_id'] = $c['client_id'];
            if ($method === 'client_secret_post') {
                $body['client_secret'] = $p->secrets['client_secret'] ?? '';
            }
        }
        $response = $client->post($metadata['token_endpoint'], $body);
        if (! $response->successful() || ! is_string($response->json('id_token'))) {
            throw new \DomainException('identity_exchange_failed');
        }
        $claims = $this->verify($p, $metadata, $response->json('id_token'), $intent['nonce']);
        if (isset($claims->at_hash)) {
            $access = $response->json('access_token');
            if (! is_string($access) || ! hash_equals($claims->at_hash, rtrim(strtr(base64_encode(substr(hash('sha256', $access, true), 0, 16)), '+/', '-_'), '='))) {
                throw new \DomainException('identity_access_hash_invalid');
            }
        }
        $link = IdentityLink::where('provider_id', $p->id)->where('subject_hash', hash('sha256', $claims->sub))->where('is_active', true)->first();
        $user = $link ? User::find($link->user_id) : null;
        if (! $user?->isActive()) {
            throw new \DomainException('identity_account_not_linked');
        }
        // Recheck local provider/link after network I/O; no claims create accounts or roles.
        $this->provider($p->id);
        if ($p->fresh()->revision !== $p->revision || ! $link->fresh()?->is_active || $link->fresh()->user_id !== $user->id || ! $user->fresh()?->isActive()) {
            throw new \DomainException('identity_configuration_changed');
        }

        return $user;
    }

    public function verify(IntegrationProvider $p, array $metadata, string $token, string $nonce): object
    {
        if (strlen($token) > 65536) {
            throw new \DomainException('identity_token_invalid');
        }$cacheKey = 'oidc:jwks:'.$p->id.':'.$p->revision;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $keys = Cache::remember($cacheKey, 300, function () use ($p, $metadata) {
                $c = $p->configuration;
                $r = app(EndpointPolicy::class)->client($metadata['jwks_uri'], $c['allowed_hosts'], (bool) ($c['allow_lan'] ?? false))->acceptJson()->get($metadata['jwks_uri']);
                if (! $r->successful()) {
                    throw new \DomainException('identity_keys_unavailable');
                }$keys = $r->json('keys');
                if (! is_array($keys) || count($keys) > 100) {
                    throw new \DomainException('identity_keys_invalid');
                }

                return ['keys' => array_values(array_filter($keys, fn ($k) => is_array($k) && ($k['kty'] ?? null) === 'RSA' && ($k['use'] ?? 'sig') === 'sig' && ($k['alg'] ?? 'RS256') === 'RS256' && ! isset($k['d'])))];
            });
            try {
                $claims = JWT::decode($token, JWK::parseKeySet($keys, 'RS256'));
                break;
            } catch (SignatureInvalidException|\UnexpectedValueException $e) {
                if ($attempt === 1) {
                    throw new \DomainException('identity_signature_invalid');
                }Cache::forget($cacheKey);
            }
        }
        $clientId = $p->configuration['client_id'];
        $aud = $claims->aud ?? [];
        $aud = is_string($aud) ? [$aud] : $aud;
        if (($claims->iss ?? null) !== $p->configuration['issuer'] || ! is_array($aud) || ! in_array($clientId, $aud, true) || (count($aud) > 1 && ($claims->azp ?? null) !== $clientId) || (isset($claims->azp) && $claims->azp !== $clientId) || ! is_int($claims->exp ?? null) || $claims->exp <= time() || ! is_int($claims->iat ?? null) || $claims->iat > time() + 60 || ! is_string($claims->sub ?? null) || $claims->sub === '' || strlen($claims->sub) > 255 || ! is_string($claims->nonce ?? null) || ! hash_equals($nonce, $claims->nonce)) {
            throw new \DomainException('identity_claims_invalid');
        }

        return $claims;
    }
}
