<?php

declare(strict_types=1);

namespace Devixa\License;

/**
 * Ed25519 licence keys in the format Devixa POS verifies (App\Domain\License\License::verify):
 *   base64url(payload JSON) . "." . base64url(detached signature of the payload bytes)
 * The private key (LICENSE_PRIVATE_KEY, base64 of the 64-byte libsodium secret key) never leaves this server.
 * The POS gets the public key (LICENSE_PUBLIC_KEY, base64 of 32 bytes) in its .env.
 */
final class Signer
{
    /** @return array{private: string, public: string} both base64 */
    public static function generate(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'private' => base64_encode(sodium_crypto_sign_secretkey($pair)),
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ];
    }

    public static function configured(): bool
    {
        $secret = base64_decode((string) Env::get('LICENSE_PRIVATE_KEY'), true);

        return $secret !== false && strlen($secret) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES;
    }

    private static function secret(): string
    {
        $secret = base64_decode((string) Env::get('LICENSE_PRIVATE_KEY'), true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \RuntimeException('LICENSE_PRIVATE_KEY is missing or invalid. Run: php bin/console keygen');
        }

        return $secret;
    }

    public static function publicKey(): string
    {
        return base64_encode(sodium_crypto_sign_publickey_from_secretkey(self::secret()));
    }

    public static function sign(array $payload): string
    {
        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return self::b64url($raw).'.'.self::b64url(sodium_crypto_sign_detached($raw, self::secret()));
    }

    /** Payload of a key signed by this server (signature only; expiry and binding are checked by the caller). */
    public static function verify(string $key): ?array
    {
        $parts = explode('.', trim($key));
        if (count($parts) !== 2) {
            return null;
        }
        $raw = self::b64urlDecode($parts[0]);
        $signature = self::b64urlDecode($parts[1]);
        $public = sodium_crypto_sign_publickey_from_secretkey(self::secret());
        if ($raw === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! sodium_crypto_sign_verify_detached($signature, $raw, $public)) {
            return null;
        }
        $payload = json_decode($raw, true);

        return is_array($payload) ? $payload : null;
    }

    public static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $value): ?string
    {
        if ($value === '' || preg_match('/[^A-Za-z0-9\-_]/', $value)) {
            return null;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    }
}
