<?php

declare(strict_types=1);

use IoTDB\PdoStyle\Connection;
use IoTDB\PdoStyle\DatabaseException;
use IoTDB\PdoStyle\HttpResponse;
use IoTDB\PdoStyle\Model;
use IoTDB\PdoStyle\SqlParameters;
use IoTDB\PdoStyle\Statement;
use IoTDB\PdoStyle\Transport;

require __DIR__ . '/../src/Model.php';
require __DIR__ . '/../src/HttpResponse.php';
require __DIR__ . '/../src/Transport.php';
require __DIR__ . '/../src/StreamTransport.php';
require __DIR__ . '/../src/DatabaseException.php';
require __DIR__ . '/../src/SqlParameters.php';
require __DIR__ . '/../src/RowSet.php';
require __DIR__ . '/../src/RowSetMapper.php';
require __DIR__ . '/../src/Connection.php';
require __DIR__ . '/../src/Statement.php';

final class FakeTransport implements Transport
{
    public array $calls = [];

    public function __construct(private array $responses = [])
    {
    }

    public function post(string $url, array $headers, string $body, int $timeout): HttpResponse
    {
        $this->calls[] = compact('url', 'headers', 'body', 'timeout');

        return array_shift($this->responses) ?? new HttpResponse(200, '{"code":200}');
    }
}

function same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function fails(callable $callback, string $class): void
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if ($exception instanceof $class) {
            return;
        }
        throw $exception;
    }

    throw new RuntimeException('Expected exception: ' . $class);
}

$treeTransport = new FakeTransport([
    new HttpResponse(200, json_encode([
        'code' => 200,
        'expressions' => ['root.factory.device.temperature', 'root.factory.device.status'],
        'dataTypeList' => ['DOUBLE', 'INT32'],
        'timestamps' => [1000, 2000],
        'values' => [[21.5, 22.0], [1, 2]],
    ], JSON_THROW_ON_ERROR)),
    new HttpResponse(200, '{"code":200,"expressions":["value"],"values":[[7]]}'),
]);
$tree = new Connection('http://localhost:18080', 'user', 'secret', Model::TREE, 1, transport: $treeTransport);
$treeRows = $tree->query('SELECT temperature, status FROM root.factory.device');
same('http://localhost:18080/rest/v1/query', $treeTransport->calls[0]['url'], 'Tree query route');
same(3, $treeRows->columnCount(), 'Tree query columns include timestamp and measurements');
same(['Time' => 1000, 'root.factory.device.temperature' => 21.5, 'root.factory.device.status' => 1], $treeRows->fetch(), 'Tree columnar results include time');
same(2, $treeRows->rowCount(), 'Tree row count is stable after fetching');

$prepared = $tree->prepare('SELECT value FROM root.factory.device WHERE status = ?');
same(true, $prepared->execute([1 => null]), 'Prepared query executes');
same('SELECT value FROM root.factory.device WHERE status = NULL', json_decode($treeTransport->calls[1]['body'], true)['sql'], 'One-based null parameter binding');

$tableTransport = new FakeTransport([
    new HttpResponse(200, '{"code":200,"column_names":["time","site","value"],"data_types":["TIMESTAMP","STRING","DOUBLE"],"values":[[1000,"north",22.5],[2000,"south",18.25]]}'),
    new HttpResponse(200, '{"code":200,"affected_rows":3}'),
]);
$table = new Connection('https://localhost:18080', 'user', 'secret', Model::TABLE, database: 'metrics', transport: $tableTransport);
$tableRows = $table->query('SELECT * FROM readings', 25);
same('https://localhost:18080/rest/table/v1/query', $tableTransport->calls[0]['url'], 'Table query route');
same(['sql' => 'SELECT * FROM readings', 'database' => 'metrics', 'row_limit' => 25], json_decode($tableTransport->calls[0]['body'], true), 'Table query payload');
same(['time' => 1000, 'site' => 'north', 'value' => 22.5], $tableRows->fetch(), 'Table row mapping');
same(2, $tableRows->rowCount(), 'Table row count is stable after fetching');
same(3, $table->exec('INSERT INTO readings(time, value) VALUES (1000, 22.5)'), 'Table non-query affected rows');
same('https://localhost:18080/rest/table/v1/nonQuery', $tableTransport->calls[1]['url'], 'Table non-query route');

$namedSql = "SELECT :name, :name, '?' -- ?\nFROM readings /* :ignored */";
same("SELECT 'O''Reilly', 'O''Reilly', '?' -- ?\nFROM readings /* :ignored */", SqlParameters::bind($namedSql, ['name' => "O'Reilly"]), 'Named, quoted and commented values');
same('SELECT NULL', SqlParameters::bind('SELECT :optional', [':optional' => null]), 'Named null value');
same('SELECT NULL, 2', SqlParameters::bind('SELECT ?, ?', [1 => null, 2 => 2]), 'One-based positional values preserve null');
fails(fn () => SqlParameters::bind('SELECT ? + :value', [0 => 1, 'value' => 2]), InvalidArgumentException::class);
fails(fn () => SqlParameters::bind('SELECT ?', []), InvalidArgumentException::class);

$cteTransport = new FakeTransport([new HttpResponse(200, '{"code":200,"expressions":["value"],"values":[[1]]}')]);
$cte = new Connection('http://localhost:18080', 'user', 'secret', transport: $cteTransport);
$cte->prepare('WITH selected AS (SELECT 1) SELECT * FROM selected')->execute();
same('http://localhost:18080/rest/v2/query', $cteTransport->calls[0]['url'], 'Common table query route');

$errorConnection = new Connection('http://localhost:18080', 'user', 'secret', transport: new FakeTransport([
    new HttpResponse(503, '{"code":503,"message":"unavailable"}'),
]));
fails(fn () => $errorConnection->query('SELECT * FROM readings'), DatabaseException::class);
fails(fn () => $tree->query(''), InvalidArgumentException::class);

echo "PASS: 9 protocol, mapping and validation groups\n";
