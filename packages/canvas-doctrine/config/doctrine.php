<?php

	return [
		'entity_paths'         => [__DIR__ . '/../src/Entities'],
		'entity_namespace'     => 'App\\Entities',
		'migrations_path'      => __DIR__ . '/../migrations',
		'migrations_namespace' => 'App\\Migrations',
		'migrations_table'     => 'doctrine_migrations',
		'development_mode'     => false,
		'cache_dir'            => __DIR__ . '/../storage/doctrine/cache',
		'connection'           => [
			'driver'   => 'pdo_mysql',
			'host'     => 'localhost',
			'port'     => 3306,
			'dbname'   => '',
			'user'     => '',
			'password' => '',
			'charset'  => 'utf8mb4'
		]
	];
