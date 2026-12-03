<?php

	namespace Quellabs\ObjectQuel\Tests\Support;

	use Cake\Database\Connection;
	use Cake\Database\Driver\Sqlite;
	use Quellabs\AnnotationReader\Configuration as AnnotationReaderConfiguration;
	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * The SQLite database and EntityManager shared by the SQLite test suite.
	 * Built once per process, so SQLite tests run against SQLite under any
	 * PHPUnit configuration, not only under phpunit.sqlite.xml.
	 */
	class SqliteTestEnvironment {

		/** @var array<string, string> Relationship fixture tables, keyed by name, with the columns after `id` */
		private const RELATIONSHIP_TABLES = [
			'rel_customers'                       => '',
			'rel_orders_cascade'                  => ', customer_id INTEGER',
			'rel_orders_no_cascade'               => ', customer_id INTEGER',
			'rel_users'                           => '',
			'rel_profiles'                        => ', user_id INTEGER',
			'rel_profiles_unidirectional'         => ', user_id INTEGER',
			'rel_profiles_unidirectional_persist' => ', user_id INTEGER',
			'rel_profiles_no_cascade'             => ', user_id INTEGER',
			'rel_departments'                     => '',
			'rel_employees'                       => ', department_id INTEGER',
			'rel_posts'                           => '',
			'rel_tags'                            => '',
			'rel_categories'                      => '',
			'rel_post_tags'                       => ', post_id INTEGER, tag_id INTEGER, category_id INTEGER',
			'rel_audit_logs'                      => ', post_tag_id INTEGER, lazy_post_tag_id INTEGER',
			'rel_friend_users'                    => '',
			'rel_friendships'                     => ', user_a_id INTEGER, user_b_id INTEGER',
			'rel_soft_parents'                    => ', deleted_at DATETIME NULL',
			'rel_plain_child_of_soft_parent'      => ', parent_id INTEGER',
			'rel_soft_child_of_soft_parent'       => ', parent_id INTEGER, deleted_at DATETIME NULL',
			'rel_plain_parents'                   => '',
			'rel_soft_child_of_plain_parent'      => ', parent_id INTEGER, deleted_at DATETIME NULL',
			'rel_bool_soft_parents'               => ', is_deleted BOOLEAN NOT NULL DEFAULT 0',
			'rel_bool_soft_children'              => ', parent_id INTEGER',
			'rel_bool_soft_children_own_delete'   => ', is_deleted BOOLEAN NOT NULL DEFAULT 0, parent_id INTEGER',
			'rel_div_customers'                   => ', name VARCHAR(100) NOT NULL',
			'rel_div_orders'                      => ', customer_id INTEGER',
			'rel_div_order_items'                 => ', order_id INTEGER, product_id INTEGER',
			'rel_div_products'                    => ', category VARCHAR(100) NOT NULL',
			'rel_div_bundle_items'                => ', bundle VARCHAR(100) NOT NULL, product_id INTEGER'
		];

		/** @var string[] Remaining fixture tables, created after the relationship tables */
		private const FIXTURE_TABLES = [
			'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, banned BOOLEAN NOT NULL DEFAULT 0)',
			'CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(255) NOT NULL, content TEXT NOT NULL DEFAULT \'\', published BOOLEAN NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, test_enum VARCHAR(50), test_json TEXT, user_id INTEGER, deleted_at DATETIME NULL)',
			'CREATE TABLE versioned_entities (id INTEGER PRIMARY KEY AUTOINCREMENT, label VARCHAR(255) NOT NULL, version INTEGER NOT NULL)',
			'CREATE TABLE uuid_versioned_entities (id INTEGER PRIMARY KEY AUTOINCREMENT, label VARCHAR(255) NOT NULL, token VARCHAR(36) NOT NULL)',
			'CREATE TABLE sequence_component_entities (token VARCHAR(36) NOT NULL, seq INTEGER NOT NULL, amount INTEGER NOT NULL, PRIMARY KEY (token, seq))',
			'CREATE TABLE string_pk_entities (code VARCHAR(20) PRIMARY KEY, position INTEGER NOT NULL)',
			'CREATE TABLE search_term_entities (id INTEGER PRIMARY KEY AUTOINCREMENT, label VARCHAR(255) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT \'\')',
			'CREATE TABLE sti_vehicles (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, vehicle_type VARCHAR(50) NOT NULL)',
			'CREATE TABLE default_column_test (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, priority INTEGER NOT NULL DEFAULT 99)',
			'CREATE TABLE accounts (id INTEGER PRIMARY KEY AUTOINCREMENT, label VARCHAR(255) NOT NULL)',
			'CREATE TABLE credentials (id INTEGER PRIMARY KEY AUTOINCREMENT, secret VARCHAR(255) NOT NULL, account_id INTEGER UNIQUE REFERENCES accounts(id))',
			'CREATE TABLE cki_orders (tenant_id INTEGER NOT NULL, number VARCHAR(20) NOT NULL, amount INTEGER NOT NULL, PRIMARY KEY (tenant_id, number))',
			'CREATE TABLE cki_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, order_tenant_id INTEGER NOT NULL, order_number VARCHAR(20) NOT NULL, line_amount INTEGER NOT NULL)',
			'CREATE TABLE cki_order_lines_lazy (id INTEGER PRIMARY KEY AUTOINCREMENT, order_tenant_id INTEGER NOT NULL, order_number VARCHAR(20) NOT NULL)',
			'CREATE TABLE cki_optional_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, order_tenant_id INTEGER NOT NULL, order_number VARCHAR(20) NULL)',
			'CREATE TABLE cki_optional_order_lines_lazy (id INTEGER PRIMARY KEY AUTOINCREMENT, order_tenant_id INTEGER NOT NULL, order_number VARCHAR(20) NULL)',
			'CREATE TABLE cki_generated_key_orders (tenant_id INTEGER NOT NULL, token VARCHAR(36) NOT NULL, amount INTEGER NOT NULL, PRIMARY KEY (tenant_id, token))',
			'CREATE TABLE cki_sequence_orders (group_id INTEGER NOT NULL, seq INTEGER NOT NULL, PRIMARY KEY (group_id, seq))',
			'CREATE TABLE ck_required_orders (tenant_id INTEGER NOT NULL, number VARCHAR(20) NOT NULL, amount INTEGER NOT NULL, PRIMARY KEY (tenant_id, number))',
			'CREATE TABLE ck_required_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, order_tenant_id INTEGER NOT NULL, order_number VARCHAR(20) NOT NULL, line_amount INTEGER NOT NULL)',
			'CREATE TABLE ck_optional_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, order_tenant_id INTEGER NOT NULL, order_number VARCHAR(20) NOT NULL, line_amount INTEGER NOT NULL)',
			'CREATE TABLE non_pk_ref_users (id INTEGER PRIMARY KEY AUTOINCREMENT, email VARCHAR(255) NOT NULL)',
			'CREATE TABLE non_pk_ref_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_email VARCHAR(255) NOT NULL)'
		];

		/** @var string[] Fixture entity directories, relative to tests/ObjectQuel */
		private const FIXTURE_ENTITY_PATHS = [
			'Fixtures/RelationshipEntities',
			'Fixtures/CompositeKeyRelationshipEntities',
			'Fixtures/NonPkReferenceEntities'
		];

		/** @var EntityManager|null The shared EntityManager, created on first use */
		private static ?EntityManager $entityManager = null;

		/**
		 * Returns the shared SQLite EntityManager, creating the database on first use.
		 * @return EntityManager
		 */
		public static function entityManager(): EntityManager {
			if (self::$entityManager === null) {
				self::$entityManager = self::createEntityManager();
			}

			return self::$entityManager;
		}

		/**
		 * Returns the Cake connection behind the shared SQLite EntityManager.
		 * @return Connection
		 */
		public static function connection(): Connection {
			return self::entityManager()->getConnection()->getConnection();
		}

		/**
		 * Creates the temporary SQLite database, its fixture schema, and an EntityManager on it.
		 * @return EntityManager
		 */
		private static function createEntityManager(): EntityManager {
			if (!extension_loaded('pdo_sqlite')) {
				throw new \RuntimeException('The SQLite test suite requires pdo_sqlite.');
			}

			$databaseFile = tempnam(sys_get_temp_dir(), 'objectquel-sqlite-');

			if ($databaseFile === false) {
				throw new \RuntimeException('Unable to create the SQLite test database.');
			}

			$connection = new Connection([
				'driver'   => Sqlite::class,
				'database' => $databaseFile
			]);

			self::createSchema($connection);

			register_shutdown_function(static function () use ($connection, $databaseFile): void {
				$connection->getDriver()->disconnect();
				@unlink($databaseFile);
			});

			return new EntityManager(self::createConfiguration(), $connection);
		}

		/**
		 * Enables foreign keys and creates every fixture table.
		 * @param Connection $connection
		 * @return void
		 */
		private static function createSchema(Connection $connection): void {
			$connection->execute('PRAGMA foreign_keys = ON');

			foreach (self::RELATIONSHIP_TABLES as $table => $columns) {
				$connection->execute("CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT{$columns})");
			}

			foreach (self::FIXTURE_TABLES as $statement) {
				$connection->execute($statement);
			}
		}

		/**
		 * Builds the ObjectQuel configuration: app entities plus the fixture entity directories.
		 * @return Configuration
		 */
		private static function createConfiguration(): Configuration {
			$testsDirectory = dirname(__DIR__);
			$projectDirectory = dirname($testsDirectory, 2);

			$configuration = new Configuration();
			$configuration->setEntityNamespace('App\\Entities');
			$configuration->setEntityPath($projectDirectory . '/src/Entities');
			$configuration->setProxyDir(sys_get_temp_dir() . '/objectquel-sqlite-phpunit-proxies');

			// Mirrors the app's own config/app.php setting; src/Entities and the
			// fixture directories carry #[...] attributes alongside their @Orm docblocks.
			$appConfig = require $projectDirectory . '/config/app.php';
			$annotationSource = $appConfig['annotation_source'] ?? AnnotationReaderConfiguration::SOURCE_DOCBLOCKS;

			if (!is_string($annotationSource)) {
				throw new \RuntimeException('annotation_source must be a string');
			}

			$configuration->setAnnotationSource($annotationSource);

			foreach (self::FIXTURE_ENTITY_PATHS as $path) {
				$configuration->addAdditionalEntityPath($testsDirectory . '/' . $path);
			}

			return $configuration;
		}
	}
