<?php

declare(strict_types=1);

namespace AfasTest;

use CurlHandle;
use LogicException;
use SensitiveParameter;
use Uri\Rfc3986\Uri;

final class HttpClient
{
    public const int CONNECT_TIMEOUT_SECONDS = 10;

    public const int TIMEOUT_SECONDS = 60;

    private const int MAX_RESPONSE_BYTES = 10 * 1024 * 1024;

    /** @var list<array{method: string, url: string, status: ?int, durationMs: int, note: ?string}> */
    public private(set) array $trace = [];

    private readonly Uri $baseUri;

    public function __construct(string $baseUrl)
    {
        $this->baseUri = new Uri($baseUrl);
    }

    /** @param list<string> $headers */
    public function get(string $url, array $headers): HttpResponse
    {
        return $this->send('GET', $url, $headers);
    }

    /**
     * @param list<string> $headers
     * @param array<string, string> $fields
     */
    public function postForm(string $url, array $headers, #[SensitiveParameter] array $fields): HttpResponse
    {
        if (! str_ends_with($this->allowedUri($url)->getPath(), '/oauth/token')) {
            throw new LogicException('POST-verzoeken zijn alleen toegestaan naar het OAuth-tokenendpoint.');
        }

        $headers[] = 'Content-Type: application/x-www-form-urlencoded';

        return $this->send('POST', $url, $headers, http_build_query($fields, '', '&', PHP_QUERY_RFC1738));
    }

    /** @param list<string> $headers */
    private function send(
        string $method,
        string $url,
        #[SensitiveParameter] array $headers,
        #[SensitiveParameter] ?string $body = null,
    ): HttpResponse {
        $uri = $this->allowedUri($url);

        $responseHeaders = [];
        $responseBody = '';
        $responseTooLarge = false;

        $handle = curl_init();

        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS_STR => (string) $uri->getScheme(),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'afas-getconnector-test/1.0 PHP/' . PHP_VERSION,
            CURLOPT_HEADERFUNCTION => function (CurlHandle $handle, string $line) use (&$responseHeaders): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = [];

                    return strlen($line);
                }

                $parts = explode(':', $line, 2);

                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))][] = trim($parts[1]);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function (CurlHandle $handle, string $chunk) use (&$responseBody, &$responseTooLarge): int {
                if (strlen($responseBody) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $responseTooLarge = true;

                    return 0;
                }

                $responseBody .= $chunk;

                return strlen($chunk);
            },
        ]);

        if ($method === 'POST') {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body ?? '');
        }

        $startedAt = hrtime(true);
        $completed = curl_exec($handle);
        $durationMs = intdiv(hrtime(true) - $startedAt, 1_000_000);

        if ($completed === false) {
            $this->trace[] = [
                'method' => $method,
                'url' => $url,
                'status' => null,
                'durationMs' => $durationMs,
                'note' => $responseTooLarge ? 'Antwoord te groot, afgebroken' : curl_error($handle),
            ];

            throw AfasException::transportFailed(
                $method,
                $url,
                curl_errno($handle),
                curl_error($handle),
                $durationMs,
                $responseTooLarge,
            );
        }

        $response = new HttpResponse(
            $method,
            $url,
            (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            $responseHeaders,
            $responseBody,
            $durationMs,
        );

        $this->trace[] = [
            'method' => $method,
            'url' => $url,
            'status' => $response->status,
            'durationMs' => $durationMs,
            'note' => null,
        ];

        return $response;
    }

    private function allowedUri(string $url): Uri
    {
        $uri = Uri::parse($url);

        if ($uri === null) {
            throw new LogicException("Ongeldige URL: {$url}");
        }

        if (! $this->isWithinBaseUri($uri)) {
            throw new LogicException("Verzoek naar {$url} geweigerd: alleen {$this->baseUri->toRawString()} is toegestaan.");
        }

        return $uri;
    }

    private function isWithinBaseUri(Uri $uri): bool
    {
        if ($uri->getScheme() !== $this->baseUri->getScheme()) {
            return false;
        }

        if ($uri->getHost() !== $this->baseUri->getHost()) {
            return false;
        }

        if ($uri->getPort() !== $this->baseUri->getPort()) {
            return false;
        }

        return str_starts_with($uri->getPath(), "{$this->baseUri->getPath()}/");
    }
}
