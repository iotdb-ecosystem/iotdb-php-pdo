<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

use RuntimeException;

final class StreamTransport implements Transport
{
    public function post(string $url, array $headers, string $body, int $timeout): HttpResponse
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $lines),
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new RuntimeException('The REST endpoint could not be reached.');
        }
        $statusLine = $http_response_header[0] ?? '';
        if (!preg_match('/\s(\d{3})\s/', $statusLine, $matches)) {
            throw new RuntimeException('The REST response did not include an HTTP status.');
        }

        return new HttpResponse((int) $matches[1], $response);
    }
}
