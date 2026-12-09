<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

use Countable;
use IteratorAggregate;
use Traversable;

/** @implements IteratorAggregate<int, array<string, mixed>> */
final class RowSet implements IteratorAggregate, Countable
{
    private readonly int $totalRows;

    /** @param list<string> $columns @param list<array<string, mixed>> $rows */
    public function __construct(private readonly array $columns, private array $rows)
    {
        $this->totalRows = count($rows);
    }

    public function fetch(): array|false
    {
        return array_shift($this->rows);
    }

    public function fetchAll(): array
    {
        $rows = $this->rows;
        $this->rows = [];
        return $rows;
    }

    public function columnCount(): int
    {
        return count($this->columns);
    }

    public function rowCount(): int
    {
        return $this->totalRows;
    }

    public function count(): int
    {
        return $this->rowCount();
    }

    public function getIterator(): Traversable
    {
        yield from $this->fetchAll();
    }
}
