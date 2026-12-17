<?php

declare(strict_types=1);

namespace AfasTest;

use OpenSSLAsymmetricKey;
use RuntimeException;
use SensitiveParameter;
use Uri\Rfc3986\Uri;

/**
 * Ephemeral EC P-256 key that signs DPoP proofs (RFC 9449) with ES256.
 * The key only lives for one PHP request, so an access token bound to it
 * cannot be reused anywhere else.
 */
final class DpopKey
{
    private const int COORDINATE_BYTES = 32;

    /** @param array{kty: string, crv: string, x: string, y: string} $publicJwk */
    private function __construct(
        private readonly OpenSSLAsymmetricKey $privateKey,
        public readonly array $publicJwk,
    ) {
    }

    public static function generate(): self
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);

        if ($privateKey === false) {
            throw new RuntimeException('Kan geen EC P-256-sleutel aanmaken voor DPoP. Controleer de OpenSSL-installatie van PHP.');
        }

        $details = openssl_pkey_get_details($privateKey);

        if (! isset($details['ec']['x'], $details['ec']['y'])) {
            throw new RuntimeException('Kan de publieke DPoP-sleutel niet uitlezen.');
        }

        return new self($privateKey, [
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => self::base64Url(self::leftPad($details['ec']['x'])),
            'y' => self::base64Url(self::leftPad($details['ec']['y'])),
        ]);
    }

    public function proof(
        string $method,
        string $url,
        ?string $nonce = null,
        #[SensitiveParameter] ?string $accessToken = null,
    ): string {
        $claims = [
            'jti' => bin2hex(random_bytes(16)),
            'htm' => $method,
            'htu' => self::withoutQueryAndFragment($url),
            'iat' => time(),
        ];

        if ($nonce !== null) {
            $claims['nonce'] = $nonce;
        }

        if ($accessToken !== null) {
            $claims['ath'] = self::base64Url(hash('sha256', $accessToken, true));
        }

        $header = [
            'typ' => 'dpop+jwt',
            'alg' => 'ES256',
            'jwk' => $this->publicJwk,
        ];

        $signingInput = self::base64Url(self::json($header)) . '.' . self::base64Url(self::json($claims));

        if (! openssl_sign($signingInput, $derSignature, $this->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Kan de DPoP-proof niet ondertekenen.');
        }

        return "{$signingInput}." . self::base64Url(self::derToRawSignature($derSignature));
    }

    /** JWK SHA-256 thumbprint (RFC 7638), the value AFAS puts in the token's cnf.jkt claim. */
    public function thumbprint(): string
    {
        $canonicalJwk = self::json([
            'crv' => $this->publicJwk['crv'],
            'kty' => $this->publicJwk['kty'],
            'x' => $this->publicJwk['x'],
            'y' => $this->publicJwk['y'],
        ]);

        return self::base64Url(hash('sha256', $canonicalJwk, true));
    }

    /** JWS ES256 requires the raw R||S signature (RFC 7518 section 3.4), while OpenSSL returns DER. */
    private static function derToRawSignature(string $der): string
    {
        $offset = 0;

        if (ord($der[$offset++]) !== 0x30) {
            throw new RuntimeException('Onverwacht formaat van de ECDSA-handtekening.');
        }

        $sequenceLength = ord($der[$offset++]);

        if ($sequenceLength & 0x80) {
            $offset += $sequenceLength & 0x7F;
        }

        $r = self::readDerInteger($der, $offset);
        $s = self::readDerInteger($der, $offset);

        return self::leftPad($r) . self::leftPad($s);
    }

    private static function readDerInteger(string $der, int &$offset): string
    {
        if (ord($der[$offset++]) !== 0x02) {
            throw new RuntimeException('Onverwacht formaat van de ECDSA-handtekening.');
        }

        $length = ord($der[$offset++]);
        $integer = substr($der, $offset, $length);
        $offset += $length;

        return ltrim($integer, "\0");
    }

    private static function leftPad(string $bytes): string
    {
        if (strlen($bytes) > self::COORDINATE_BYTES) {
            throw new RuntimeException('Onverwachte lengte van een P-256-waarde.');
        }

        return str_pad($bytes, self::COORDINATE_BYTES, "\0", STR_PAD_LEFT);
    }

    private static function withoutQueryAndFragment(string $url): string
    {
        $uri = Uri::parse($url) ?? throw new RuntimeException("Ongeldige URL voor DPoP-proof: {$url}");

        return $uri->withQuery(null)->withFragment(null)->toRawString();
    }

    /** @param array<string, mixed> $value */
    private static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
