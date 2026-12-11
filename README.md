> **Archived.** Superseded by [`iotdb-php-client`](https://github.com/iotdb-ecosystem/iotdb-php-client), the maintained PHP client for Apache IoTDB.

# PHP Data Access Adapter

A dependency-free PHP adapter for Tree and Table REST queries. It provides a familiar connection and prepared-statement interface, model-aware request routing, row mapping, and structured errors.

## Requirements

- PHP 8.1 or newer
- JSON support

## Install

```sh
composer require iotdbeco/iotdb-php-pdo
```

## Usage

```php
use IoTDB\PdoStyle\Connection;
use IoTDB\PdoStyle\Model;

$connection = new Connection(
    baseUrl: getenv('IOTDB_REST_URL'),
    username: getenv('IOTDB_USERNAME'),
    password: getenv('IOTDB_PASSWORD'),
    model: Model::TABLE,
    database: 'metrics',
);

$statement = $connection->prepare('SELECT site, value FROM readings WHERE site = :site');
$statement->execute(['site' => 'north']);
$rows = $statement->fetchAll();
```

Use `Model::TREE` for hierarchical paths and `Model::TABLE` for relational tables. Prepared values support positional and named placeholders, scalar values, and `NULL`. Keep credentials in environment variables or a secret store.

## Tests

```sh
composer test
```

The tests use a fake transport and do not require a running server.

## Provenance

This project is the Apache IoTDB counterpart of [`bearlord/pdo_taos`](https://github.com/bearlord/pdo_taos), a TDengine connector integration. Upstream is licensed under Apache-2.0; any upstream code adapted for IoTDB remains under that license. Attribution is recorded in [NOTICE](NOTICE).
