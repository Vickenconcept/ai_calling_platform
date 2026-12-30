<?php

namespace App\Calling\Mobile;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Reads the token Google gives the phone, and trusts it only when Google signed it, for our app, just now. */
class GoogleIdentity
{
    private const CERTS = 'https://www.googleapis.com/oauth2/v1/certs';

    public function available(): bool
    {
        return config('calling.mobile.google_client_ids') !== [];
    }

    /** @return array{email: string, name: string} */
    public function read(string $idToken): array
    {
        $parts = explode('.', $idToken);
        [$header, $claims] = [$this->decode($parts[0]), $this->decode($parts[1] ?? '')];
        $valid = count($parts) === 3
            && ($header['alg'] ?? null) === 'RS256'
            && ($certificate = $this->certificate((string) ($header['kid'] ?? ''))) !== null
            && openssl_verify($parts[0].'.'.$parts[1], $this->bytes($parts[2]), $certificate, OPENSSL_ALGO_SHA256) === 1
            && in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            && in_array($claims['aud'] ?? null, (array) config('calling.mobile.google_client_ids'), true)
            && (int) ($claims['exp'] ?? 0) > now()->getTimestamp()
            && ($claims['email_verified'] ?? false) === true
            && filled($claims['email'] ?? null);

        return $valid
            ? ['email' => mb_strtolower((string) $claims['email']), 'name' => (string) ($claims['name'] ?? '')]
            : throw new MobileError(401, 'invalid_credentials', 'Google sign-in did not work. Try again, or use your email.');
    }

    private function certificate(string $kid): ?string
    {
        $certificates = Cache::remember('mobile:google-certs', now()->addHour(), fn () => Http::timeout(10)->get(self::CERTS)->throw()->json());

        return is_array($certificates) ? ($certificates[$kid] ?? null) : null;
    }

    /** @return array<string, mixed> */
    private function decode(string $part): array
    {
        $data = json_decode($this->bytes($part), true);

        return is_array($data) ? $data : [];
    }

    private function bytes(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'));
    }
}
