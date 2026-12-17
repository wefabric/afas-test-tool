<?php

declare(strict_types=1);

namespace AfasTest;

use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface;
use InvalidArgumentException;
use SensitiveParameter;
use Uri\Rfc3986\Uri;

final readonly class Config
{
    private const string GET_CONNECTOR_PATTERN = '/^[A-Za-z0-9_.-]{1,100}$/';

    /** @param ?string $localBaseUrl Only for tests: points the clients at a mock server on this computer. */
    public function __construct(
        public string $environment,
        public EnvironmentType $environmentType,
        public string $clientId,
        #[SensitiveParameter] public string $clientSecret,
        public string $getConnector,
        public bool $useDpop,
        private ?string $localBaseUrl = null,
    ) {
        if ($localBaseUrl !== null) {
            self::assertLocal($localBaseUrl);
        }

        Secrets::register($clientId);
        Secrets::register($clientSecret);
    }

    public static function load(string $projectRoot): self
    {
        if (! is_file("{$projectRoot}/.env")) {
            throw new ConfigException([
                'Het bestand .env ontbreekt in de projectmap. Kopieer .env.example naar .env en vul de waarden in.',
            ]);
        }

        try {
            $values = Dotenv::createArrayBacked($projectRoot)->load();
        } catch (ExceptionInterface) {
            // The parser message can quote the offending value, which may be the secret.
            throw new ConfigException([
                'Het bestand .env kan niet worden gelezen. Zet waarden met spaties of tekens als # $ en " tussen enkele aanhalingstekens.',
            ]);
        }

        return self::fromArray($values);
    }

    /** @param array<string, ?string> $values */
    public static function fromArray(#[SensitiveParameter] array $values): self
    {
        $read = fn (string $key): string => trim((string) ($values[$key] ?? ''));

        $environment = $read('AFAS_ENVIRONMENT');
        $environmentType = EnvironmentType::tryFrom(strtolower($read('AFAS_ENVIRONMENT_TYPE') ?: EnvironmentType::Production->value));
        $clientId = $read('AFAS_CLIENT_ID');
        $clientSecret = $read('AFAS_CLIENT_SECRET');
        $getConnector = $read('AFAS_GETCONNECTOR');
        $useDpop = filter_var($read('AFAS_USE_DPOP') ?: 'false', FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        $problems = array_values(array_filter([
            self::environmentProblem($environment),
            $environmentType === null ? self::environmentTypeProblem() : null,
            self::clientIdProblem($clientId),
            $clientSecret === '' ? 'AFAS_CLIENT_SECRET is leeg.' : null,
            self::getConnectorProblem($getConnector),
            $useDpop === null ? 'AFAS_USE_DPOP moet true of false zijn.' : null,
        ]));

        if ($problems !== []) {
            throw new ConfigException($problems);
        }

        return new self($environment, $environmentType, $clientId, $clientSecret, $getConnector, (bool) $useDpop);
    }
    public function baseUrl(): string
    {
        return $this->localBaseUrl ?? "https://{$this->environment}.{$this->environmentType->hostLabel()}.afas.online/ProfitRestServices";
    }

    public function tokenUrl(): string
    {
        return "{$this->baseUrl()}/oauth/token";
    }

    /** @return array<string, string|bool> */
    public function __debugInfo(): array
    {
        return [
            'environment' => $this->environment,
            'environmentType' => $this->environmentType->value,
            'clientId' => Secrets::mask($this->clientId),
            'clientSecret' => '[verborgen]',
            'getConnector' => $this->getConnector,
            'useDpop' => $this->useDpop,
        ];
    }

    private static function environmentProblem(string $environment): ?string
    {
        if ($environment === '') {
            return 'AFAS_ENVIRONMENT is leeg. Vul het omgevingsnummer in: 5 cijfers, bijvoorbeeld 12345.';
        }

        if (preg_match('/^\d{5}$/', $environment) === 1) {
            return null;
        }

        if (preg_match('/^([A-Za-z0]?)(\d{5})[A-Za-z]{2}$/', $environment, $matches) !== 1) {
            return 'AFAS_ENVIRONMENT moet het omgevingsnummer zijn: 5 cijfers (10000 tot en met 99999), bijvoorbeeld 12345. Geen URL of omgevingscode.';
        }

        [, $codeLetter, $number] = $matches;
        $isZeroForO = $codeLetter === '0';
        $environmentType = EnvironmentType::fromCodeLetter($isZeroForO ? 'O' : $codeLetter);
        $advice = "AFAS_ENVIRONMENT bevat de omgevingscode {$environment}. Gebruik alleen het omgevingsnummer: AFAS_ENVIRONMENT={$number}.";

        if ($environmentType === null) {
            return "{$advice} Zet in AFAS_ENVIRONMENT_TYPE het omgevingstype: productie, test of accept.";
        }

        $zeroNote = $isZeroForO
            ? ' De 0 aan het begin is vrijwel zeker de letter O.'
            : '';

        return "{$advice} De eerste letter van een omgevingscode geeft het type aan (O productie, T test, A accept), dus AFAS_ENVIRONMENT_TYPE={$environmentType->value}.{$zeroNote}";
    }

    private static function environmentTypeProblem(): string
    {
        $values = implode(', ', EnvironmentType::values());

        return "AFAS_ENVIRONMENT_TYPE moet een van deze waarden zijn: {$values}. Laat de regel leeg of weg voor productie.";
    }

    private static function assertLocal(string $url): void
    {
        $uri = Uri::parse($url);

        if ($uri?->getScheme() !== 'http') {
            throw new InvalidArgumentException('Een lokale basis-URL moet met http:// beginnen.');
        }

        if (! in_array($uri->getHost(), ['127.0.0.1', 'localhost'], true)) {
            throw new InvalidArgumentException('Een lokale basis-URL mag alleen naar 127.0.0.1 of localhost wijzen.');
        }
    }

    private static function clientIdProblem(string $clientId): ?string
    {
        if ($clientId === '') {
            return 'AFAS_CLIENT_ID is leeg.';
        }

        if (preg_match('/\s/', $clientId) === 1) {
            return 'AFAS_CLIENT_ID bevat spaties of regeleinden.';
        }

        return null;
    }

    private static function getConnectorProblem(string $getConnector): ?string
    {
        if ($getConnector === '') {
            return 'AFAS_GETCONNECTOR is leeg. Vul de exacte naam van de GetConnector in.';
        }

        if (preg_match(self::GET_CONNECTOR_PATTERN, $getConnector) !== 1) {
            return 'AFAS_GETCONNECTOR bevat tekens die niet in een GetConnector-naam horen. Toegestaan zijn letters, cijfers, _ . en -.';
        }

        return null;
    }
}
