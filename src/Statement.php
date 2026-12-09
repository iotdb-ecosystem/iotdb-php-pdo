<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

final class Statement
{
    private array $parameters = [];
    private ?RowSet $result = null;

    public function __construct(private readonly Connection $connection, private readonly string $sql)
    {
    }

    public function bindValue(string|int $parameter, mixed $value): bool
    {
        $this->parameters[$parameter] = $value;
        return true;
    }

    public function execute(?array $parameters = null): bool
    {
        $bound = $parameters ?? $this->parameters;
        if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN|WITH)\b/i', $this->sql) === 1) {
            $this->result = $this->connection->executeQuery($this->sql, $bound);
        } else {
            $sql = $bound === [] ? $this->sql : SqlParameters::bind($this->sql, $bound);
            $this->connection->exec($sql);
            $this->result = null;
        }
        $this->parameters = [];
        return true;
    }

    public function fetch(): array|false
    {
        return $this->result?->fetch() ?? false;
    }

    public function fetchAll(): array
    {
        return $this->result?->fetchAll() ?? [];
    }

    public function rowCount(): int
    {
        return $this->result?->rowCount() ?? 0;
    }

    public function columnCount(): int
    {
        return $this->result?->columnCount() ?? 0;
    }
}
