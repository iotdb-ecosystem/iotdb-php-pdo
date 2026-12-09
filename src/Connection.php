<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;

final class Connection
{
    private readonly Transport $transport;
    private readonly string $baseUrl;
    private ?string $database;

    public function __construct(
        string $baseUrl,
        private readonly string $username,
        private readonly string $password,
        private readonly Model $model = Model::TREE,
        private readonly int $treeApiVersion = 2,
        ?string $database = null,
        private readonly int $timeoutSeconds = 10,
        ?Transport $transport = null,
    ) {
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('baseUrl must be an absolute HTTP URL without embedded credentials or query parameters.');
        }
        if ($username === '' || $timeoutSeconds < 1 || $timeoutSeconds > 300) {
            throw new InvalidArgumentException('username and a timeout between 1 and 300 seconds are required.');
        }
        if ($model === Model::TREE && !in_array($treeApiVersion, [1, 2], true)) {
            throw new InvalidArgumentException('Tree REST version must be 1 or 2.');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->database = $database;
        $this->transport = $transport ?? new StreamTransport();
    }

    public function setDatabase(?string $database): void
    {
        if ($database === '') {
            throw new InvalidArgumentException('database cannot be empty.');
        }
        $this->database = $database;
    }

    public function prepare(string $sql): Statement
    {
        return new Statement($this, $sql);
    }

    public function query(string $sql, int $rowLimit = 1000): RowSet
    {
        return $this->executeQuery($sql, [], $rowLimit);
    }

    public function exec(string $sql): int
    {
        if ($sql === '' || trim($sql) !== $sql) {
            throw new InvalidArgumentException('sql must be non-empty and have no surrounding whitespace.');
        }
        $sql = SqlParameters::bind($sql, []);
        $payload = ['sql' => $sql];
        if ($this->model === Model::TABLE && $this->database !== null) {
            $payload['database'] = $this->database;
        }
        $response = $this->request($this->route('nonQuery'), $payload);
        return (int) ($response['affectedRows'] ?? $response['affected_rows'] ?? 0);
    }

    public function executeQuery(string $sql, array $parameters = [], int $rowLimit = 1000): RowSet
    {
        if ($sql === '' || trim($sql) !== $sql || $rowLimit < 1 || $rowLimit > 100000) {
            throw new InvalidArgumentException('sql must be non-empty and rowLimit must be between 1 and 100000.');
        }
        $sql = SqlParameters::bind($sql, $parameters);
        $payload = ['sql' => $sql];
        if ($this->model === Model::TABLE) {
            if ($this->database !== null) {
                $payload['database'] = $this->database;
            }
            $payload['row_limit'] = $rowLimit;
        } else {
            $payload[$this->treeApiVersion === 1 ? 'rowLimit' : 'row_limit'] = $rowLimit;
        }

        return RowSetMapper::map($this->request($this->route('query'), $payload), $this->model);
    }

    private function route(string $operation): string
    {
        return $this->model === Model::TABLE
            ? '/rest/table/v1/' . $operation
            : '/rest/v' . $this->treeApiVersion . '/' . $operation;
    }

    private function request(string $route, array $payload): array
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new DatabaseException('Request data could not be encoded.', previous: $exception);
        }
        try {
            $response = $this->transport->post($this->baseUrl . $route, [
                'Accept' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->username . ':' . $this->password),
                'Content-Type' => 'application/json',
            ], $body, $this->timeoutSeconds);
        } catch (Throwable $exception) {
            throw new DatabaseException('The REST request could not be completed.', previous: $exception);
        }
        try {
            $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DatabaseException('The REST response was not valid JSON.', $response->status, previous: $exception);
        }
        if (!is_array($decoded)) {
            throw new DatabaseException('The REST response must be a JSON object.', $response->status);
        }
        $serverCode = isset($decoded['code']) && is_numeric($decoded['code']) ? (int) $decoded['code'] : null;
        if ($response->status < 200 || $response->status >= 300 || ($serverCode !== null && !in_array($serverCode, [0, 200], true))) {
            throw new DatabaseException((string) ($decoded['message'] ?? 'The server rejected the request.'), $response->status, $serverCode);
        }

        return $decoded;
    }
}
