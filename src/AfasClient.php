<?php

declare(strict_types=1);

namespace AfasTest;

use InvalidArgumentException;

/**
 * Read only access to the configured GetConnector. Only GET requests to fixed
 * paths are possible: there is no way to reach another endpoint or connector.
 *
 * @see https://docs.afas.help/profit/nl/get-connector
 */
final class AfasClient
{
    public const int DEFAULT_TAKE = 5;

    public const int MAX_TAKE = 100;

    public const int MAX_SKIP = 5000;

    public const string ORDER_BY_PATTERN = '-?[A-Za-z0-9_]+(,-?[A-Za-z0-9_]+)*';

    public function __construct(
        private readonly Config $config,
        private readonly OAuthClient $oauth,
        private readonly HttpClient $http,
    ) {
    }

    public function connectorRows(int $skip, int $take, ?string $orderBy): HttpResponse
    {
        if ($take < 1 || $take > self::MAX_TAKE) {
            throw new InvalidArgumentException('Take moet tussen 1 en ' . self::MAX_TAKE . ' liggen.');
        }

        if ($skip < 0 || $skip > self::MAX_SKIP) {
            throw new InvalidArgumentException('Skip moet tussen 0 en ' . self::MAX_SKIP . ' liggen.');
        }

        $query = [
            'skip' => $skip,
            'take' => $take,
        ];

        if ($orderBy !== null) {
            if (preg_match('/^' . self::ORDER_BY_PATTERN . '$/', $orderBy) !== 1) {
                throw new InvalidArgumentException('Sorteer op mag alleen veld-id\'s bevatten, gescheiden door komma\'s, met optioneel een - voor aflopend. Bijvoorbeeld: Id of -Datum,Id');
            }

            $query['orderbyfieldids'] = $orderBy;
        }

        return $this->get('connectors/' . rawurlencode($this->config->getConnector), $query);
    }

    public function connectorMetadata(): HttpResponse
    {
        return $this->get('metainfo/get/' . rawurlencode($this->config->getConnector));
    }

    /** Lists the connectors linked to the app connector of this client. */
    public function availableConnectors(): HttpResponse
    {
        return $this->get('metainfo');
    }

    /** @param array<string, int|string> $query */
    private function get(string $path, array $query = []): HttpResponse
    {
        $url = "{$this->config->baseUrl()}/{$path}";

        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $response = $this->send($url);

        if ($this->isDpopNonceChallenge($response)) {
            $response = $this->send($url);
        }

        if (! $response->isSuccessful()) {
            throw AfasException::apiRequestFailed($response, $this->config->getConnector, $this->oauth->usesDpop());
        }

        if ($response->json() === null) {
            throw AfasException::unexpectedResponse(
                $response,
                'Het antwoord van AFAS is geen geldige JSON.',
                ['Bekijk de response hieronder. Bij een HTML-pagina klopt het adres of de omgeving waarschijnlijk niet.'],
            );
        }

        return $response;
    }

    private function send(string $url): HttpResponse
    {
        $headers = [
            'Accept: application/json',
            'Accept-Language: nl-nl',
            ...$this->oauth->authorizationHeaders('GET', $url),
        ];

        $response = $this->http->get($url, $headers);

        $this->oauth->rememberDpopNonce($response);

        return $response;
    }

    private function isDpopNonceChallenge(HttpResponse $response): bool
    {
        if ($response->status !== 401) {
            return false;
        }

        if (! $this->oauth->usesDpop()) {
            return false;
        }

        return str_contains((string) $response->header('www-authenticate'), 'use_dpop_nonce');
    }
}
