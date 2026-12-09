<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

interface Transport
{
    public function post(string $url, array $headers, string $body, int $timeout): HttpResponse;
}
