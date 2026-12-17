<?php

declare(strict_types=1);

namespace AfasTest;

use DateTimeImmutable;
use SensitiveParameter;

final readonly class AccessToken
{
    public function __construct(
        #[SensitiveParameter] public string $value,
        public string $type,
        public int $expiresIn,
        public DateTimeImmutable $requestedAt,
    ) {
        Secrets::register($value);
    }

    public function isDpopBound(): bool
    {
        return strcasecmp($this->type, 'DPoP') === 0;
    }

    /** Counted from the moment the token was requested, so the estimate errs on the early side. */
    public function expiresAt(): DateTimeImmutable
    {
        return $this->requestedAt->modify("+{$this->expiresIn} seconds");
    }

    public function isExpired(DateTimeImmutable $now, int $marginSeconds = 30): bool
    {
        return $now->getTimestamp() >= $this->expiresAt()->getTimestamp() - $marginSeconds;
    }

    public function authorizationHeader(): string
    {
        $scheme = $this->isDpopBound() ? 'DPoP' : 'Bearer';

        return "Authorization: {$scheme} {$this->value}";
    }

    public function masked(): string
    {
        return Secrets::mask($this->value, 6);
    }

    /**
     * Decoded without verifying the signature: only meant for showing what AFAS issued.
     *
     * @return array<string, mixed>|null
     */
    public function unverifiedClaims(): ?array
    {
        $parts = explode('.', $this->value);

        if (count($parts) !== 3) {
            return null;
        }

        $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);

        if ($payload === false) {
            return null;
        }

        $claims = json_decode($payload, true);

        return is_array($claims) ? $claims : null;
    }

    /** @return array<string, string|int> */
    public function __debugInfo(): array
    {
        return [
            'value' => $this->masked(),
            'type' => $this->type,
            'expiresIn' => $this->expiresIn,
        ];
    }
}
