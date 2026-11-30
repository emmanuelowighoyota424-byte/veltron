<?php
declare(strict_types=1);

namespace Veltron\Services;

/**
 * Minimal server-side Tudowebs read client.
 * Only the documented initial GET operations are exposed here. No order,
 * payment or wallet mutation endpoint is assumed.
 */
final class TudowebsClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeout = 20
    ) {
        if (!extension_loaded('curl')) {
            throw new \RuntimeException('PHP cURL extension is required.');
        }
        if ($this->apiKey === '') {
            throw new \RuntimeException('Tudowebs API key is not configured.');
        }
    }

    public function catalog(): array { return $this->get('/catalog'); }
    public function plan(): array { return $this->get('/plan'); }

    private function get(string $path): array
    {
        $url = rtrim($this->baseUrl, '/') . $path;
        $ch = curl_init($url);
        if ($ch === false) throw new \RuntimeException('Unable to initialize provider request.');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'VeltronDigital/1.0 (+server-side integration)',
        ]);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new \RuntimeException('Tudowebs connection failed: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            // Never include Authorization headers or secrets in logs/exceptions.
            throw new \RuntimeException('Tudowebs returned HTTP ' . $status . '.');
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Tudowebs returned an invalid JSON response.');
        }
        if (!is_array($decoded)) {
            throw new \RuntimeException('Tudowebs response has an unexpected shape.');
        }
        return $decoded;
    }
}
