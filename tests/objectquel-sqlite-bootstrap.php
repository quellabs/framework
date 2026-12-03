<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Quellabs\ObjectQuel\Tests\Support\SqliteTestEnvironment;

$GLOBALS['test_em'] = SqliteTestEnvironment::entityManager();
$GLOBALS['test_connection'] = SqliteTestEnvironment::connection();
