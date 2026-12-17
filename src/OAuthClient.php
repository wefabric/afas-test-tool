<?php

declare(strict_types=1);

namespace AfasTest;

use DateTimeImmutable;

/**
 * OAuth 2.0 client credentials flow against AFAS Profit, with client_secret_post
 * authentication (supported by every Profit version) and optional DPoP binding.
 *
 * @see https://docs.afas.help/profit/nl/authentication
 */
final class OAuthClient
{
    private const int FALLBACK_EXPIRES_IN_SECONDS = 300;

    /** @var list<string> */
    public private(set) array $warnings = [];

    public private(set) ?HttpResponse $lastTokenResponse = null;

    private ?AccessToken $token = null;

    private ?string $dpopNonce = null;

    public function __construct(
        private readonly Config $config,
        private readonly HttpClient $http,
        public readonly ?DpopKey $dpopKey,
    ) {
    }

    public function usesDpop(): bool
    {
        return $this->dpopKey !== null;
    }

    public function accessToken(): AccessToken
    {
        if ($this->token === null) {
            return $this->requestToken();
        }

        if ($this->token->isExpired(new DateTimeImmutable())) {
            return $this->requestToken();
        }

        return $this->token;
    }

    public function requestToken(): AccessToken
    {
        $requestedAt = new DateTimeImmutable();

        $response = $this->sendTokenRequest();

        if ($this->isDpopNonceChallenge($response)) {
            $response = $this->sendTokenRequest();
        }

        $this->lastTokenResponse = $response;

        if (! $response->isSuccessful()) {
            throw AfasException::tokenRequestFailed($response, $this->usesDpop());
        }

        $this->token = $this->parseTokenResponse($response, $requestedAt);

        return $this->token;
    }

    /** @return list<string> */
    public function authorizationHeaders(string $method, string $url): array
    {
        $token = $this->accessToken();

        if (! $token->isDpopBound()) {
            return [$token->authorizationHeader()];
        }

        if ($this->dpopKey === null) {
            throw new AfasException(
                'DPoP-token zonder DPoP-sleutel',
                'AFAS gaf een DPoP-gebonden token terug terwijl er geen DPoP is aangevraagd.',
                ['Zet AFAS_USE_DPOP=true en probeer het opnieuw.'],
            );
        }

        return [
            $token->authorizationHeader(),
            'DPoP: ' . $this->dpopKey->proof($method, $url, $this->dpopNonce, $token->value),
        ];
    }

    /** AFAS may send a fresh DPoP-Nonce on any response; the next proof must carry the latest one. */
    public function rememberDpopNonce(HttpResponse $response): void
    {
        $nonce = $response->header('dpop-nonce');

        if ($nonce === null || $nonce === '') {
            return;
        }

        $this->dpopNonce = $nonce;
    }

    private function sendTokenRequest(): HttpResponse
    {
        $headers = ['Accept: application/json'];

        if ($this->dpopKey !== null) {
            $headers[] = 'DPoP: ' . $this->dpopKey->proof('POST', $this->config->tokenUrl(), $this->dpopNonce);
        }

        $response = $this->http->postForm($this->config->tokenUrl(), $headers, [
            'grant_type' => 'client_credentials',
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
        ]);

        $this->rememberDpopNonce($response);

        return $response;
    }

    private function isDpopNonceChallenge(HttpResponse $response): bool
    {
        if (! $this->usesDpop()) {
            return false;
        }

        if ($response->header('dpop-nonce') === null) {
            return false;
        }

        return ($response->json()['error'] ?? null) === 'use_dpop_nonce';
    }

    private function parseTokenResponse(HttpResponse $response, DateTimeImmutable $requestedAt): AccessToken
    {
        $data = $response->json();
        $configurationHint = ['Vraag de AFAS-beheerder of OAuth correct is ingericht voor de app connector.'];

        if ($data === null) {
            throw AfasException::unexpectedResponse($response, 'Het tokenantwoord is geen geldige JSON.', $configurationHint);
        }

        $accessToken = $data['access_token'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw AfasException::unexpectedResponse($response, 'Het tokenantwoord bevat geen access_token.', $configurationHint);
        }

        $tokenType = is_string($data['token_type'] ?? null) ? $data['token_type'] : 'Bearer';

        return new AccessToken(
            $accessToken,
            $tokenType,
            $this->expiresIn($data['expires_in'] ?? null),
            $requestedAt,
        );
    }

    private function expiresIn(mixed $expiresIn): int
    {
        // Before Profit 9 expires_in is returned as text, from Profit 9 on as a number.
        if (is_numeric($expiresIn)) {
            return max(0, (int) $expiresIn);
        }

        $fallback = self::FALLBACK_EXPIRES_IN_SECONDS;
        $this->warnings[] = "Het tokenantwoord bevat geen bruikbare expires_in. Er wordt uitgegaan van {$fallback} seconden.";

        return $fallback;
    }
}
