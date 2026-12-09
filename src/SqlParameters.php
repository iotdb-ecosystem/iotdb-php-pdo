<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

use InvalidArgumentException;

final class SqlParameters
{
    public static function bind(string $sql, array $parameters): string
    {
        $output = '';
        $length = strlen($sql);
        $quote = null;
        $position = 0;
        $mode = null;
        $positionStyle = null;
        $namedParameters = [];
        $usedNames = [];

        foreach ($parameters as $key => $value) {
            if (!is_string($key) || !preg_match('/^:?[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $name = ltrim($key, ':');
            if (array_key_exists($name, $namedParameters)) {
                throw new InvalidArgumentException('Named parameters cannot be supplied with duplicate keys.');
            }
            $namedParameters[$name] = $value;
        }

        for ($index = 0; $index < $length; $index++) {
            $character = $sql[$index];
            if ($quote !== null) {
                $output .= $character;
                if ($character === '\\' && isset($sql[$index + 1])) {
                    $output .= $sql[++$index];
                } elseif ($character === $quote) {
                    if (($sql[$index + 1] ?? null) === $quote) {
                        $output .= $sql[++$index];
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if (($character === '-' && ($sql[$index + 1] ?? null) === '-') || $character === '#') {
                $end = strpos($sql, "\n", $index);
                if ($end === false) {
                    $output .= substr($sql, $index);
                    break;
                }
                $output .= substr($sql, $index, $end - $index + 1);
                $index = $end;
                continue;
            }
            if ($character === '/' && ($sql[$index + 1] ?? null) === '*') {
                $end = strpos($sql, '*/', $index + 2);
                if ($end === false) {
                    $output .= substr($sql, $index);
                    break;
                }
                $output .= substr($sql, $index, $end - $index + 2);
                $index = $end + 1;
                continue;
            }
            if ($character === "'" || $character === '"' || $character === '`') {
                $quote = $character;
                $output .= $character;
                continue;
            }

            if ($character === '?') {
                if ($mode === 'named') {
                    throw new InvalidArgumentException('Positional and named parameters cannot be mixed.');
                }
                $mode = 'positional';
                if ($positionStyle === null) {
                    $positionStyle = array_key_exists(0, $parameters) ? 0 : (array_key_exists(1, $parameters) ? 1 : null);
                }
                if ($positionStyle === null) {
                    throw new InvalidArgumentException('A positional parameter is missing.');
                }
                $key = $position + $positionStyle;
                if (!array_key_exists($key, $parameters)) {
                    throw new InvalidArgumentException('A positional parameter is missing.');
                }
                $output .= self::literal($parameters[$key]);
                $position++;
                continue;
            }

            if ($character === ':' && ($sql[$index - 1] ?? null) !== ':'
                && preg_match('/\G:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $match, 0, $index) === 1) {
                if ($mode === 'positional') {
                    throw new InvalidArgumentException('Positional and named parameters cannot be mixed.');
                }
                $mode = 'named';
                $name = $match[1];
                if (!array_key_exists($name, $namedParameters)) {
                    throw new InvalidArgumentException('A named parameter is missing.');
                }
                $usedNames[$name] = true;
                $output .= self::literal($namedParameters[$name]);
                $index += strlen($match[0]) - 1;
                continue;
            }

            $output .= $character;
        }

        if ($quote !== null) {
            throw new InvalidArgumentException('SQL contains an unterminated quoted value.');
        }
        if (($mode === 'positional' && $position !== count($parameters))
            || ($mode === 'named' && (count($usedNames) !== count($namedParameters) || count($parameters) !== count($namedParameters)))
            || ($mode === null && $parameters !== [])) {
            throw new InvalidArgumentException('The parameter count does not match the statement.');
        }

        return $output;
    }

    private static function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }
        if (is_int($value) || is_float($value)) {
            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException('Non-finite numbers are not valid SQL parameters.');
            }
            return (string) $value;
        }
        if (is_string($value)) {
            return "'" . str_replace("'", "''", $value) . "'";
        }
        throw new InvalidArgumentException('SQL parameters must be scalar or null.');
    }
}
