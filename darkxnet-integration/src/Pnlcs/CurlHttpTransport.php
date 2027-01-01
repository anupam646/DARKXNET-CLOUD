<?php

declare(strict_types=1);

namespace Darkxnet\Pnlcs;

use RuntimeException;

final class CurlHttpTransport
{
    /**
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    public static function send(string $method, string $url, array $headers, string $body): array
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('The PHP curl extension is required for PNLCS API requests.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Unable to initialize the PNLCS HTTP client.');
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        if (!curl_setopt_array($handle, $options)) {
            curl_close($handle);
            throw new RuntimeException('Unable to configure the PNLCS HTTP client.');
        }

        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlError = curl_errno($handle);
        curl_close($handle);
        if ($response === false || $curlError !== 0) {
            throw new RuntimeException('PNLCS API request failed at the transport layer.');
        }

        return ['status' => $status, 'body' => $response];
    }
}
