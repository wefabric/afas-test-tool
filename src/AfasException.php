<?php

declare(strict_types=1);

namespace AfasTest;

use RuntimeException;

final class AfasException extends RuntimeException
{
    private const array LOGGED_DETAILS = [
        'Verzoek',
        'HTTP-status',
        'Duur',
        'cURL-fout',
        'error',
        'error_description',
        'externalMessage',
        'errorNumber',
        'profitLogReference',
        'WWW-Authenticate',
        'Retry-After',
    ];

    /**
     * @param list<string> $hints
     * @param array<string, string> $details
     */
    public function __construct(
        public readonly string $title,
        string $message,
        public readonly array $hints = [],
        public readonly array $details = [],
        public readonly ?HttpResponse $response = null,
    ) {
        parent::__construct($message);
    }

    public static function transportFailed(
        string $method,
        string $url,
        int $curlErrorNumber,
        string $curlError,
        int $durationMs,
        bool $responseTooLarge,
    ): self {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $timeout = HttpClient::TIMEOUT_SECONDS;

        $details = [
            'Verzoek' => "{$method} {$url}",
            'cURL-fout' => "{$curlErrorNumber}: {$curlError}",
            'Duur' => "{$durationMs} ms",
        ];

        if ($responseTooLarge) {
            return new self(
                'Antwoord te groot',
                'Het antwoord van AFAS was groter dan 10 MB en is afgebroken.',
                ['Vraag minder records tegelijk op met een lagere take.'],
                $details,
            );
        }

        [$title, $message, $hints] = match ($curlErrorNumber) {
            CURLE_COULDNT_RESOLVE_HOST => [
                'Host niet gevonden',
                "De naam {$host} kan niet worden opgezocht. Meestal betekent dit dat AFAS_ENVIRONMENT geen bestaand omgevingsnummer is, of dat AFAS_ENVIRONMENT_TYPE niet bij deze omgeving past.",
                [
                    'Controleer AFAS_ENVIRONMENT (5 cijfers, bijvoorbeeld 12345) en AFAS_ENVIRONMENT_TYPE (productie, test of accept) in .env.',
                    'Controleer of deze computer internettoegang heeft en DNS werkt.',
                ],
            ],
            CURLE_COULDNT_CONNECT => [
                'Geen verbinding',
                "Er kon geen verbinding met {$host} worden gemaakt.",
                ['Controleer de internetverbinding, firewall of proxy.'],
            ],
            CURLE_OPERATION_TIMEDOUT => [
                'Time-out',
                "AFAS antwoordde niet binnen {$timeout} seconden.",
                [
                    'AFAS verwerkt het verzoek mogelijk nog. Wacht enkele minuten voordat je het opnieuw probeert en herhaal niet direct.',
                    'Vraag minder records op met een lagere take.',
                    'Controleer de status van AFAS op afasstatus.nl.',
                ],
            ],
            CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CACERT, CURLE_SSL_CACERT_BADFILE, CURLE_SSL_CERTPROBLEM => [
                'TLS-fout',
                "Het TLS-certificaat van {$host} kon niet worden gecontroleerd.",
                [
                    'Controleer of PHP een geldige CA-bundel gebruikt (php.ini: curl.cainfo en openssl.cafile).',
                    'Schakel certificaatcontrole nooit uit: dat maakt de verbinding met AFAS onveilig.',
                ],
            ],
            default => [
                'Netwerkfout',
                "Het verzoek naar {$host} is mislukt zonder HTTP-antwoord.",
                ['Controleer de internetverbinding, firewall of proxy en probeer het later opnieuw.'],
            ],
        };

        return new self($title, $message, $hints, $details);
    }

    public static function tokenRequestFailed(HttpResponse $response, bool $usedDpop): self
    {
        $details = self::responseDetails($response);
        $error = $details['error'] ?? null;
        $clientHints = [
            'Controleer AFAS_CLIENT_ID en AFAS_CLIENT_SECRET in .env op typefouten, spaties en ontbrekende tekens.',
            'Vraag de AFAS-beheerder of de client secret nog geldig is en niet is ingetrokken. Vanaf Profit 9 verlopen secrets, standaard na 180 dagen.',
            'Vraag de AFAS-beheerder of het authenticatietype van de app connector op OAuth of Hybride staat.',
        ];

        [$title, $message, $hints] = match (true) {
            $error === 'invalid_client' => [
                'Client ID of client secret ongeldig',
                'AFAS weigert de client authenticatie (invalid_client): de client is onbekend of de secret klopt niet.',
                $clientHints,
            ],
            $error === 'unauthorized_client', $error === 'unsupported_grant_type' => [
                'Client credentials flow niet toegestaan',
                "AFAS staat de client credentials flow niet toe voor deze client ({$error}).",
                ['Vraag de AFAS-beheerder of de app connector is ingericht als confidential client met client secret, zodat de client credentials flow is toegestaan.'],
            ],
            $error === 'invalid_scope' => [
                'Ongeldige scope',
                'AFAS keurt de scope van de tokenaanvraag af.',
                ['Deze applicatie stuurt geen scope mee, omdat AFAS die niet documenteert. Vraag de AFAS-beheerder of de app connector een scope vereist en zo ja welke.'],
            ],
            $error === 'use_dpop_nonce' => [
                'DPoP-nonce geweigerd',
                'AFAS vraagt om een DPoP-nonce, ook na een nieuwe poging met de ontvangen nonce.',
                ['Probeer het opnieuw. Blijft dit gebeuren, test dan zonder DPoP met AFAS_USE_DPOP=false.'],
            ],
            $error === 'invalid_dpop_proof' => [
                'DPoP-proof afgewezen',
                'AFAS keurt de meegestuurde DPoP-proof af.',
                [
                    'Controleer of de systeemklok van deze computer gelijk loopt: de proof bevat een tijdstempel.',
                    'Test zonder DPoP met AFAS_USE_DPOP=false om te zien of de basisverbinding werkt.',
                ],
            ],
            $error === 'invalid_request' => [
                'Ongeldige tokenaanvraag',
                'AFAS keurt de opbouw van de tokenaanvraag af (invalid_request).',
                ['Bekijk error_description in de technische details voor de precieze oorzaak.'],
            ],
            $response->status === 401 => [
                'Authenticatie geweigerd (401)',
                'AFAS accepteert de clientgegevens niet.',
                $clientHints,
            ],
            $response->status === 403 => self::forbidden(),
            $response->status === 404 => [
                'Tokenendpoint niet gevonden (404)',
                'Op dit adres is geen OAuth-tokenendpoint gevonden.',
                [
                    'Controleer AFAS_ENVIRONMENT en AFAS_ENVIRONMENT_TYPE.',
                    'Vraag de AFAS-beheerder of OAuth beschikbaar is voor deze omgeving en of de app connector op OAuth of Hybride staat.',
                ],
            ],
            $response->status === 429 => self::rateLimited($details),
            $response->status === 503 => self::unavailable($details),
            $response->status >= 500 => self::serverError($response->status, $details),
            $response->isRedirect() => self::redirected($response),
            default => [
                'Tokenaanvraag mislukt',
                "AFAS antwoordde met HTTP {$response->status}.",
                ['Bekijk de technische details en de response hieronder.'],
            ],
        };

        if (! $usedDpop) {
            if (self::mentions($details['error_description'] ?? '', 'dpop')) {
                $hints[] = 'De foutmelding noemt DPoP. Mogelijk vereist de app connector DPoP: zet AFAS_USE_DPOP=true en probeer het opnieuw.';
            }
        }

        return new self($title, $message, [...$hints, ...self::logReferenceHints($details)], $details, $response);
    }

    public static function apiRequestFailed(HttpResponse $response, string $getConnector, bool $usedDpop): self
    {
        $details = self::responseDetails($response);
        $afasMessage = $details['externalMessage'] ?? '';

        [$title, $message, $hints] = match (true) {
            $response->status === 401 => self::unauthorized((string) $response->header('www-authenticate'), $usedDpop),
            $response->status === 403 => self::forbidden(),
            $response->status === 404 => [
                'Niet gevonden (404)',
                "AFAS vindt het opgevraagde endpoint niet. Meestal bestaat GetConnector '{$getConnector}' niet onder deze naam of is hij niet gekoppeld aan de app connector.",
                [
                    'Controleer de exacte naam in AFAS_GETCONNECTOR, inclusief hoofdletters en underscores.',
                    "Vraag de AFAS-beheerder of GetConnector '{$getConnector}' aan de app connector van deze client is toegevoegd.",
                ],
            ],
            $response->status === 429 => self::rateLimited($details),
            self::mentions($afasMessage, 'niet ondersteund', 'niet geautoriseerd', 'not supported', 'not authorized') => [
                'Geen toegang tot deze GetConnector',
                'Het token is geldig, maar geeft geen toegang tot deze GetConnector.',
                [
                    "Vraag de AFAS-beheerder om GetConnector '{$getConnector}' toe te voegen aan de app connector van deze client.",
                    'Vraag de AFAS-beheerder of de gebruiker of autorisatiegroep van de app connector rechten heeft op de gegevens in deze GetConnector.',
                ],
            ],
            self::mentions($afasMessage, 'geblokkeerd', 'blocked') => [
                'GetConnector geblokkeerd',
                'De definitie van deze GetConnector is in Profit geblokkeerd.',
                ['Vraag de AFAS-beheerder om de GetConnector te deblokkeren.'],
            ],
            self::mentions($afasMessage, 'connector-veld', 'connector field') => [
                'Onbekend veld in de sortering',
                'De GetConnector kent een veld uit de sortering (orderbyfieldids) niet.',
                ['Gebruik bij "Sorteer op" alleen veld-id\'s uit Metadata bekijken (kolom id).'],
            ],
            $response->status === 503 => self::unavailable($details),
            $response->status >= 500 => self::serverError($response->status, $details),
            $response->isRedirect() => self::redirected($response),
            default => [
                'API-aanroep mislukt',
                "AFAS antwoordde met HTTP {$response->status}.",
                ['Bekijk de technische details en de response hieronder.'],
            ],
        };

        return new self($title, $message, [...$hints, ...self::logReferenceHints($details)], $details, $response);
    }

    /** @param list<string> $hints */
    public static function unexpectedResponse(HttpResponse $response, string $message, array $hints): self
    {
        return new self('Onverwacht antwoord', $message, $hints, self::responseDetails($response), $response);
    }

    /** @return array<string, string> */
    public function logContext(): array
    {
        $context = ['title' => $this->title];

        foreach (self::LOGGED_DETAILS as $key) {
            if (isset($this->details[$key])) {
                $context[$key] = mb_substr($this->details[$key], 0, 300);
            }
        }

        return $context;
    }

    /** @return array{string, string, list<string>} */
    private static function unauthorized(string $challenge, bool $usedDpop): array
    {
        if (str_contains($challenge, 'invalid_dpop_proof')) {
            return [
                'DPoP-proof afgewezen (401)',
                'AFAS keurt de DPoP-proof bij de API-aanroep af.',
                [
                    'Controleer of de systeemklok van deze computer gelijk loopt.',
                    'Test zonder DPoP met AFAS_USE_DPOP=false om te zien of de basisverbinding werkt.',
                ],
            ];
        }

        if (str_contains($challenge, 'use_dpop_nonce')) {
            return [
                'DPoP-nonce geweigerd (401)',
                'AFAS vraagt om een DPoP-nonce, ook na een nieuwe poging met de ontvangen nonce.',
                ['Probeer het opnieuw. Blijft dit gebeuren, test dan zonder DPoP met AFAS_USE_DPOP=false.'],
            ];
        }

        if (str_contains($challenge, 'invalid_token')) {
            return [
                'Access token afgewezen (401)',
                'AFAS accepteert het meegestuurde access token niet.',
                [
                    'Het token is zojuist aangevraagd, dus verlopen is onwaarschijnlijk. Vraag de AFAS-beheerder of de app connector op OAuth of Hybride staat.',
                    $usedDpop
                        ? 'Controleer of DPoP is toegestaan voor deze app connector, of test zonder DPoP met AFAS_USE_DPOP=false.'
                        : 'Vereist de app connector DPoP-gebonden tokens? Zet dan AFAS_USE_DPOP=true.',
                ],
            ];
        }

        return [
            'Niet geautoriseerd (401)',
            'AFAS accepteert de authenticatie voor dit endpoint niet.',
            [
                'Vraag de AFAS-beheerder of de app connector op OAuth of Hybride staat en of deze GetConnector eraan gekoppeld is.',
            ],
        ];
    }

    /** @return array{string, string, list<string>} */
    private static function forbidden(): array
    {
        return [
            'Toegang geweigerd (403)',
            'AFAS weigert het verzoek. Volgens de AFAS-documentatie komt dit door een IP-restrictie.',
            [
                'Vraag de AFAS-beheerder of er IP-restricties op de app connector staan en laat het publieke IP-adres van deze computer toevoegen.',
                'Opnieuw proberen zonder aanpassing zal opnieuw mislukken.',
            ],
        ];
    }

    /**
     * @param array<string, string> $details
     * @return array{string, string, list<string>}
     */
    private static function rateLimited(array $details): array
    {
        $retryAfter = $details['Retry-After'] ?? null;

        return [
            'Te veel verzoeken (429)',
            $retryAfter === null
                ? 'AFAS beperkt tijdelijk het aantal verzoeken.'
                : "AFAS beperkt tijdelijk het aantal verzoeken en vraagt {$retryAfter} seconden te wachten.",
            ['Wacht even voordat je opnieuw test. Deze applicatie probeert zelf niet automatisch opnieuw.'],
        ];
    }

    /**
     * @param array<string, string> $details
     * @return array{string, string, list<string>}
     */
    private static function unavailable(array $details): array
    {
        $retryAfter = $details['retry_after'] ?? $details['Retry-After'] ?? null;

        return [
            'AFAS tijdelijk niet beschikbaar (503)',
            $retryAfter === null
                ? 'AFAS kan het verzoek nu niet verwerken.'
                : "AFAS kan het verzoek nu niet verwerken en vraagt {$retryAfter} seconden te wachten.",
            ['Controleer afasstatus.nl en probeer het later opnieuw.'],
        ];
    }

    /**
     * @param array<string, string> $details
     * @return array{string, string, list<string>}
     */
    private static function serverError(int $status, array $details): array
    {
        return [
            "Fout in AFAS Profit (HTTP {$status})",
            $details['externalMessage'] ?? 'AFAS meldt een interne fout zonder omschrijving.',
            [
                'Een ongeldige combinatie van skip, take of sortering geeft in Profit "Er is een onverwachte fout opgetreden".',
                'Te veel data in één keer opvragen geeft ook een HTTP 500: verlaag de take.',
            ],
        ];
    }

    /** @return array{string, string, list<string>} */
    private static function redirected(HttpResponse $response): array
    {
        $location = $response->header('location') ?? 'een onbekend adres';

        return [
            "Onverwachte doorverwijzing (HTTP {$response->status})",
            "AFAS verwijst door naar {$location}. Doorverwijzingen worden niet gevolgd.",
            ['Dit duidt meestal op een onjuist omgevingsnummer of endpoint. Controleer AFAS_ENVIRONMENT en AFAS_ENVIRONMENT_TYPE.'],
        ];
    }

    /**
     * @param array<string, string> $details
     * @return list<string>
     */
    private static function logReferenceHints(array $details): array
    {
        $reference = $details['profitLogReference'] ?? null;

        if ($reference === null) {
            return [];
        }

        return ["Geef de AFAS-beheerder logboekreferentie {$reference}. Daarmee staat de volledige foutmelding in het omgevingslogboek van Profit."];
    }

    private static function mentions(string $text, string ...$fragments): bool
    {
        $text = mb_strtolower($text);

        return array_any($fragments, fn (string $fragment): bool => str_contains($text, $fragment));
    }

    /** @return array<string, string> */
    private static function responseDetails(HttpResponse $response): array
    {
        $details = [
            'Verzoek' => "{$response->method} {$response->url}",
            'HTTP-status' => (string) $response->status,
            'Duur' => "{$response->durationMs} ms",
        ];

        $json = $response->json() ?? [];

        foreach (['error', 'error_description', 'error_uri', 'externalMessage', 'errorNumber', 'profitLogReference', 'retry_after'] as $key) {
            if (! array_key_exists($key, $json)) {
                continue;
            }

            $details[$key] = is_scalar($json[$key])
                ? (string) $json[$key]
                : (string) json_encode($json[$key], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $headers = [
            'www-authenticate' => 'WWW-Authenticate',
            'retry-after' => 'Retry-After',
            'location' => 'Location',
            'dpop-nonce' => 'DPoP-Nonce',
        ];

        foreach ($headers as $header => $label) {
            $value = $response->header($header);

            if ($value !== null) {
                $details[$label] = $value;
            }
        }

        return array_map(
            fn (string $value): string => Secrets::redact(mb_substr($value, 0, 1000)),
            $details,
        );
    }
}
