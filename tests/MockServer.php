<?php

declare(strict_types=1);

namespace Tests;

use RuntimeException;

final class MockServer
{
    public const string CLIENT_ID = 'mock-client-id';

    public const string CLIENT_SECRET = 'mock-client-secret-value';

    public const string CONNECTOR = 'Test_Vacatures';

    private static ?self $shared = null;

    /** @param resource $process */
    private function __construct(
        private $process,
        public readonly int $port,
        public readonly string $stateDirectory,
    ) {
    }

    public static function shared(): self
    {
        return self::$shared ??= self::start();
    }

    public function baseUrl(): string
    {
        return "http://127.0.0.1:{$this->port}/ProfitRestServices";
    }

    public function forgetRequests(): void
    {
        $file = "{$this->stateDirectory}/requests.jsonl";

        if (is_file($file)) {
            unlink($file);
        }
    }

    /** @return list<array{method: string, uri: string, headers: array<string, string>, body: string}> */
    public function requests(): array
    {
        $file = "{$this->stateDirectory}/requests.jsonl";

        if (! is_file($file)) {
            return [];
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), $lines);
    }

    /** @return list<string> */
    public function issuedTokens(): array
    {
        $file = "{$this->stateDirectory}/tokens.json";

        if (! is_file($file)) {
            return [];
        }

        return array_keys(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    public function dpopProofs(): array
    {
        return array_values(array_filter(array_map(
            fn (array $request): ?string => $request['headers']['dpop'] ?? null,
            $this->requests(),
        )));
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);

        array_map(unlink(...), glob("{$this->stateDirectory}/*") ?: []);
        rmdir($this->stateDirectory);
    }

    private static function start(): self
    {
        $stateDirectory = sys_get_temp_dir() . '/afas-mock-' . bin2hex(random_bytes(6));
        mkdir($stateDirectory, 0700);

        $port = self::freePort();
        $logFile = "{$stateDirectory}/server.log";

        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/Mock/server.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
            $pipes,
            null,
            ['AFAS_MOCK_STATE_DIR' => $stateDirectory] + getenv(),
        );

        if (! is_resource($process)) {
            throw new RuntimeException('De mockserver kon niet worden gestart.');
        }

        $server = new self($process, $port, $stateDirectory);
        register_shutdown_function($server->stop(...));
        $server->waitUntilReachable();

        return $server;
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('Er is geen vrije poort gevonden voor de mockserver.');
        }

        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($address, strrpos($address, ':') + 1);
    }

    private function waitUntilReachable(): void
    {
        $deadline = microtime(true) + 5;

        while (microtime(true) < $deadline) {
            $request = curl_init("http://127.0.0.1:{$this->port}/");
            curl_setopt_array($request, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 100]);

            if (curl_exec($request) !== false) {
                return;
            }

            usleep(50_000);
        }

        throw new RuntimeException("De mockserver reageert niet op poort {$this->port}.");
    }
}
