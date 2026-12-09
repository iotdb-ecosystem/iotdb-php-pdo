<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

use InvalidArgumentException;

final class RowSetMapper
{
    public static function map(array $response, Model $model): RowSet
    {
        $columns = self::arrayValue($response, $model === Model::TABLE
            ? ['column_names', 'columnNames', 'expressions', 'columns']
            : ['expressions', 'column_names', 'columnNames', 'columns']);
        $rows = self::arrayValue($response, ['rows', 'data']);
        $values = self::arrayValue($response, ['values']);
        if ($rows === [] && $values !== []) {
            if ($model === Model::TREE && self::isColumnar($values)) {
                $timestamps = self::arrayValue($response, ['timestamps']);
                if ($timestamps !== [] && !self::isTimeColumn($columns)) {
                    array_unshift($columns, 'Time');
                    $rows = [];
                    foreach ($timestamps as $index => $timestamp) {
                        $row = [$timestamp];
                        foreach ($values as $columnValues) {
                            $row[] = $columnValues[$index] ?? null;
                        }
                        $rows[] = $row;
                    }
                    return self::rowSet($columns, $rows);
                }
                $rowCount = count($timestamps);
                if ($rowCount === 0) {
                    foreach ($values as $columnValues) {
                        $rowCount = max($rowCount, count($columnValues));
                    }
                }
                $rows = self::transpose($values, $rowCount);
                if ($timestamps !== [] && self::isTimeColumn($columns)) {
                    foreach ($rows as $index => &$row) {
                        if (count($row) < count($columns)) {
                            array_unshift($row, $timestamps[$index] ?? null);
                        }
                    }
                    unset($row);
                } elseif ($timestamps !== []) {
                    array_unshift($columns, 'Time');
                    foreach ($rows as $index => &$row) {
                        array_unshift($row, $timestamps[$index] ?? null);
                    }
                    unset($row);
                }
            } else {
                $rows = array_map(static fn (mixed $row): array => is_array($row) ? array_values($row) : [$row], $values);
            }
        }

        return self::rowSet($columns, $rows);
    }

    private static function rowSet(array $columns, array $rows): RowSet
    {
        $columnNames = array_map(static fn (mixed $name, int $index): string => (string) ($name ?: 'column_' . ($index + 1)), $columns, array_keys($columns));
        $mapped = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $mapped[] = array_combine($columnNames, array_pad(array_slice(array_values($row), 0, count($columnNames)), count($columnNames), null)) ?: [];
        }

        return new RowSet($columnNames, $mapped);
    }

    private static function arrayValue(array $response, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($response[$key]) && is_array($response[$key])) {
                return array_values($response[$key]);
            }
        }

        return [];
    }

    private static function transpose(array $columns, int $rowCount): array
    {
        $rows = [];
        for ($rowIndex = 0; $rowIndex < $rowCount; $rowIndex++) {
            $row = [];
            foreach ($columns as $column) {
                $row[] = is_array($column) ? ($column[$rowIndex] ?? null) : null;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private static function isColumnar(array $values): bool
    {
        foreach ($values as $value) {
            if (!is_array($value)) {
                return false;
            }
        }
        return $values !== [];
    }

    private static function isTimeColumn(array $columns): bool
    {
        return isset($columns[0]) && strtolower((string) $columns[0]) === 'time';
    }
}
