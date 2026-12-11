> **已归档。** 由 [`iotdb-php-client`](https://github.com/iotdb-ecosystem/iotdb-php-client) 取代，后者是持续维护的 PHP 客户端。

# PHP 数据访问适配器

这是一个无第三方依赖的 PHP 数据访问适配器，支持树模型和表模型的 REST 查询，并提供连接、预处理语句、结果行映射和结构化错误处理。

## 环境要求

- PHP 8.1 或更高版本
- 启用 JSON 扩展

## 安装

```sh
composer require iotdbeco/iotdb-php-pdo
```

## 使用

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

树模型使用 `Model::TREE`，表模型使用 `Model::TABLE`。预处理参数支持位置占位符、命名占位符、标量值和 `NULL`。请通过环境变量或密钥管理服务提供凭据。

## 测试

```sh
composer test
```

测试使用模拟传输层，不需要连接在线服务。

## 上游来源

本项目是 [`bearlord/pdo_taos`](https://github.com/bearlord/pdo_taos) 的 Apache IoTDB 对应实现，该上游是面向 TDengine 的数据管道集成。上游采用 Apache-2.0 协议，本项目改编自上游的部分沿用该协议，署名见 [NOTICE](NOTICE)。
