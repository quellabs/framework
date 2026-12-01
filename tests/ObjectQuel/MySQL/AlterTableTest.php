<?php

	namespace Quellabs\ObjectQuel\Tests\MySQL;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\Exception\QuelException;

	/**
	 * Integration coverage for QUEL's `alter Name (op {, op})` statement,
	 * exercised end-to-end via EntityManager::executeQuery() against the
	 * suite's shared MySQL connection. Verifies the resulting schema via
	 * DatabaseAdapter::getColumns()/getPrimaryKeyColumns()/getIndexes(), not
	 * just that no exception was thrown — same rationale as CreateTableTest.
	 */
	class AlterTableTest extends TestCase {

		private static int $tableCounter = 0;

		/** @var string[] Tables created by the current test, dropped in tearDown() */
		private array $createdTables = [];

		private static function em(): EntityManager {
			$em = $GLOBALS['test_em'];

			if (!$em instanceof EntityManager) {
				throw new \RuntimeException("Test bootstrap did not initialize \$GLOBALS['test_em']");
			}

			return $em;
		}

		protected function tearDown(): void {
			$connection = self::em()->getConnection();

			foreach ($this->createdTables as $tableName) {
				$connection->execute('DROP TABLE IF EXISTS ' . $connection->escapeIdentifier($tableName));
			}

			$this->createdTables = [];
		}

		private function nextTableName(): string {
			return 'alt_test_' . getmypid() . '_' . (++self::$tableCounter);
		}

		private function createTargetTable(string $tableName, string $columns = 'id = integer identity, message = string(100), primary key (id)'): void {
			$this->createdTables[] = $tableName;

			self::em()->executeQuery("create {$tableName} ({$columns})");
		}

		public function testAddsAColumn(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName);

			$result = self::em()->executeQuery("alter {$tableName} (add view_count = integer)");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertSame('integer', $columns['view_count']->type);
			$this->assertFalse($columns['view_count']->nullable);
		}

		public function testDropsAColumn(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, legacy_flag = boolean, primary key (id)');

			$result = self::em()->executeQuery("alter {$tableName} (drop legacy_flag)");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertArrayNotHasKey('legacy_flag', $columns);
		}

		public function testRenamesAColumn(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, old_name = string(50), primary key (id)');

			$result = self::em()->executeQuery("alter {$tableName} (rename old_name to new_name)");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertArrayNotHasKey('old_name', $columns);
			$this->assertArrayHasKey('new_name', $columns);
		}

		public function testRetypesAColumn(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, price = integer, primary key (id)');

			$result = self::em()->executeQuery("alter {$tableName} (retype price = decimal(10,2))");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertSame('decimal', $columns['price']->type);
			$this->assertSame(10, $columns['price']->precision);
			$this->assertSame(2, $columns['price']->scale);
			$this->assertFalse($columns['price']->nullable);
		}

		public function testCombinesMultipleColumnOperationsInOneStatement(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, legacy_flag = boolean, old_name = string(50), primary key (id)');

			$result = self::em()->executeQuery("
				alter {$tableName} (
					add view_count = integer,
					drop legacy_flag,
					rename old_name to new_name
				)
			");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertArrayHasKey('view_count', $columns);
			$this->assertArrayNotHasKey('legacy_flag', $columns);
			$this->assertArrayHasKey('new_name', $columns);
		}

		public function testReplacesThePrimaryKey(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer, tenant_id = integer, primary key (id)');

			$result = self::em()->executeQuery("alter {$tableName} (primary key (tenant_id))");

			$this->assertNull($result);

			$this->assertSame(['tenant_id'], self::em()->getConnection()->getPrimaryKeyColumns($tableName));
		}

		public function testDropsThePrimaryKey(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer, primary key (id)');

			$result = self::em()->executeQuery("alter {$tableName} (drop primary key)");

			$this->assertNull($result);

			$this->assertSame([], self::em()->getConnection()->getPrimaryKeyColumns($tableName));
		}

		public function testRejectsDroppingAPrimaryKeyThatDoesNotExist(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer');

			$this->expectException(QuelException::class);

			self::em()->executeQuery("alter {$tableName} (drop primary key)");
		}

		public function testAddsAnIndex(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, tenant_id = integer, primary key (id)');

			$result = self::em()->executeQuery("alter {$tableName} (add index idx_tenant (tenant_id))");

			$this->assertNull($result);

			$indexes = self::em()->getConnection()->getIndexes($tableName);
			$this->assertArrayHasKey('idx_tenant', $indexes);
			$this->assertSame(['tenant_id'], $indexes['idx_tenant']['columns']);
		}

		public function testDropsAnIndex(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, tenant_id = integer, primary key (id)');
			self::em()->executeQuery("alter {$tableName} (add index idx_tenant (tenant_id))");

			$result = self::em()->executeQuery("alter {$tableName} (drop index idx_tenant)");

			$this->assertNull($result);

			$this->assertArrayNotHasKey('idx_tenant', self::em()->getConnection()->getIndexes($tableName));
		}

		public function testAddsAColumnAndIndexesItInTheSameStatement(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName);

			$result = self::em()->executeQuery("
				alter {$tableName} (
					add view_count = integer,
					add index idx_view_count (view_count)
				)
			");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertArrayHasKey('view_count', $columns);

			$indexes = self::em()->getConnection()->getIndexes($tableName);
			$this->assertArrayHasKey('idx_view_count', $indexes);
		}

		/**
		 * The shape a generated down() takes when it reverts an added,
		 * indexed column: the column drop declared before its index drop.
		 * MySQL removes the index along with its last column, so the index
		 * drop has to run first.
		 * @return void
		 */
		public function testDropsAnIndexedColumnWithItsIndexDeclaredAfterIt(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, 'id = integer identity, reference = string(64) nullable, primary key (id)');
			self::em()->executeQuery("alter {$tableName} (add index idx_reference (reference))");

			$result = self::em()->executeQuery("alter {$tableName} (drop reference, drop index idx_reference)");

			$this->assertNull($result);
			$this->assertArrayNotHasKey('reference', self::em()->getConnection()->getColumns($tableName));
			$this->assertArrayNotHasKey('idx_reference', self::em()->getConnection()->getIndexes($tableName));
		}

		/**
		 * Replacing the index a foreign key relies on: the new index is added
		 * before the old one is dropped, as declared. MySQL refuses to drop
		 * an index a foreign key still needs (1553), so the drop may not run
		 * ahead of the add.
		 * @return void
		 */
		public function testReplacesAnIndexAForeignKeyReliesOn(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();

			$this->createInnoDbTable($referencedTable, 'id INT PRIMARY KEY');
			$this->createInnoDbTable($tableName, 'id INT PRIMARY KEY, relation_id INT NOT NULL, type VARCHAR(8) NOT NULL, number VARCHAR(50) NOT NULL, UNIQUE KEY uniq_old (relation_id, type, number)');
			$this->createdTables = [$tableName, $referencedTable];
			self::em()->executeQuery("alter {$tableName} (add foreign key (relation_id) references {$referencedTable} (id))");

			$result = self::em()->executeQuery("alter {$tableName} (add unique index uniq_new (relation_id, number), drop index uniq_old)");

			$this->assertNull($result);
			$indexes = self::em()->getConnection()->getIndexes($tableName);
			$this->assertArrayHasKey('uniq_new', $indexes);
			$this->assertArrayNotHasKey('uniq_old', $indexes);
		}

		public function testRejectsAddingAColumnThatAlreadyExists(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName);

			$this->expectException(QuelException::class);

			self::em()->executeQuery("alter {$tableName} (add message = string(100))");
		}

		/**
		 * `enum(...)` uses the same shared column-definition grammar as
		 * `create` (see ColumnDefinitionClause), so `alter ... add` must
		 * accept it identically — real native ENUM on this suite's MySQL
		 * connection.
		 */
		public function testAddsAnEnumColumn(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName);

			$result = self::em()->executeQuery("alter {$tableName} (add status = enum('active', 'inactive', 'banned'))");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			if (self::em()->getConnection()->getDatabaseType() === 'pgsql') {
				$this->assertSame('string', $columns['status']->type);
				$this->assertNull($columns['status']->values);
			} else {
				$this->assertSame('enum', $columns['status']->type);
				$this->assertSame(['active', 'inactive', 'banned'], $columns['status']->values);
			}
		}

		/**
		 * `retype` carries a column definition through the same grammar too.
		 */
		public function testRetypesAColumnToEnum(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName, "id = integer identity, status = string(20), primary key (id)");

			$result = self::em()->executeQuery("alter {$tableName} (retype status = enum('active', 'inactive'))");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			if (self::em()->getConnection()->getDatabaseType() === 'pgsql') {
				$this->assertSame('string', $columns['status']->type);
				$this->assertNull($columns['status']->values);
			} else {
				$this->assertSame('enum', $columns['status']->type);
				$this->assertSame(['active', 'inactive'], $columns['status']->values);
			}
		}

		/**
		 * `backfill` lets a required column be added to an already-populated
		 * table: existing rows get the literal value, the column ends up
		 * NOT NULL, and (on MySQL) the transient DEFAULT used to write that
		 * value is dropped again afterward — not a second, persisted source
		 * of truth alongside the entity's own declared default.
		 */
		public function testAddsARequiredColumnWithBackfillOnAPopulatedTable(): void {
			$tableName = $this->nextTableName();
			$this->createTargetTable($tableName);

			$quoted = self::em()->getConnection()->escapeIdentifier($tableName);
			self::em()->getConnection()->execute("INSERT INTO {$quoted} (id, message) VALUES (1, 'first'), (2, 'second')");

			$result = self::em()->executeQuery("alter {$tableName} (add status = string(20) backfill 'pending')");

			$this->assertNull($result);

			$columns = self::em()->getConnection()->getColumns($tableName);
			$this->assertSame('string', $columns['status']->type);
			$this->assertFalse($columns['status']->nullable);
			// The transient DEFAULT was dropped again after the backfill ran.
			$this->assertNull($columns['status']->default);

			$rows = self::em()->getConnection()->execute("SELECT id, status FROM {$quoted} ORDER BY id")->fetchAll('assoc');
			$this->assertSame('pending', $rows[0]['status']);
			$this->assertSame('pending', $rows[1]['status']);

			// A row inserted afterward, with an explicit value, is unaffected.
			self::em()->getConnection()->execute("INSERT INTO {$quoted} (id, message, status) VALUES (3, 'third', 'active')");
			$newRow = self::em()->getConnection()->execute("SELECT status FROM {$quoted} WHERE id = 3")->fetchAssoc();
			$this->assertSame('active', $newRow['status']);
		}

		/**
		 * ObjectQuel's `create` has no ENGINE clause, so a table it creates
		 * gets whatever MySQL's default_storage_engine is — MyISAM in this
		 * suite's test server, which silently accepts (and ignores) a FK
		 * constraint instead of erroring, the same reason
		 * DatabaseAdapterForeignKeyMySqlTest builds its fixture tables with
		 * raw `... ENGINE=InnoDB` SQL rather than through the DSL. Both
		 * tables here are built the same way so `alter`'s add/drop foreign
		 * key sub-operations under test — themselves ordinary ObjectQuel
		 * DDL — actually register against a real constraint-enforcing
		 * engine.
		 */
		private function createInnoDbTable(string $tableName, string $columnsSql): void {
			$this->createdTables[] = $tableName;
			$connection = self::em()->getConnection();
			$quoted = $connection->escapeIdentifier($tableName);
			$engine = $connection->getDatabaseType() === 'pgsql' ? '' : ' ENGINE=InnoDB';
			$connection->execute("CREATE TABLE {$quoted} ({$columnsSql}){$engine}");
		}

		public function testAddsAForeignKey(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();

			$this->createInnoDbTable($referencedTable, 'id INT PRIMARY KEY');
			$this->createInnoDbTable($tableName, 'id INT PRIMARY KEY, author_id INT NOT NULL');

			// Drop order matters: the referencing table must go before the
			// referenced one, or the FK constraint blocks the DROP TABLE.
			$this->createdTables = [$tableName, $referencedTable];

			$result = self::em()->executeQuery("alter {$tableName} (add foreign key (author_id) references {$referencedTable} (id) on delete cascade)");

			$this->assertNull($result);

			$foreignKeys = self::em()->getConnection()->getForeignKeys($tableName);
			$name = "fk_{$tableName}_author_id";
			$this->assertArrayHasKey($name, $foreignKeys);
			$this->assertSame(['author_id'], $foreignKeys[$name]->columns);
			$this->assertSame($referencedTable, $foreignKeys[$name]->referencedTable);
			$this->assertSame(['id'], $foreignKeys[$name]->referencedColumns);
			$this->assertSame('CASCADE', $foreignKeys[$name]->onDelete);
		}

		public function testDropsAForeignKey(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();

			$this->createInnoDbTable($referencedTable, 'id INT PRIMARY KEY');
			$this->createInnoDbTable($tableName, 'id INT PRIMARY KEY, author_id INT NOT NULL');
			$this->createdTables = [$tableName, $referencedTable];

			self::em()->executeQuery("alter {$tableName} (add foreign key (author_id) references {$referencedTable} (id))");

			$result = self::em()->executeQuery("alter {$tableName} (drop foreign key (author_id))");

			$this->assertNull($result);
			$this->assertArrayNotHasKey("fk_{$tableName}_author_id", self::em()->getConnection()->getForeignKeys($tableName));
		}

		/**
		 * A child table with a parent_id column, an index on it and a foreign
		 * key that relies on that index.
		 * @param string $referencedTable
		 * @param string $tableName
		 * @return void
		 */
		private function createRelation(string $referencedTable, string $tableName): void {
			$this->createInnoDbTable($referencedTable, 'id INT PRIMARY KEY');
			$this->createInnoDbTable($tableName, 'id INT PRIMARY KEY, parent_id INT NOT NULL, KEY idx_parent (parent_id)');
			$this->createdTables = [$tableName, $referencedTable];
			self::em()->executeQuery("alter {$tableName} (add foreign key (parent_id) references {$referencedTable} (id))");
		}

		/**
		 * Removing a relation in one statement: the foreign key goes first, then
		 * the index it relied on, then the column, in whatever order written.
		 * @return void
		 */
		public function testRemovesARelationInOneAlter(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();
			$this->createRelation($referencedTable, $tableName);

			$result = self::em()->executeQuery("alter {$tableName} (drop index idx_parent, drop parent_id, drop foreign key (parent_id))");

			$this->assertNull($result);
			$connection = self::em()->getConnection();
			$this->assertArrayNotHasKey('parent_id', $connection->getColumns($tableName));
			$this->assertArrayNotHasKey('idx_parent', $connection->getIndexes($tableName));
			$this->assertSame([], $connection->getForeignKeys($tableName));
		}

		/**
		 * Adding a relation in one statement: the foreign key comes last and
		 * uses the index added with it, so MySQL keeps no index of its own.
		 * @return void
		 */
		public function testAddsARelationInOneAlter(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();
			$this->createInnoDbTable($referencedTable, 'id INT PRIMARY KEY');
			$this->createInnoDbTable($tableName, 'id INT PRIMARY KEY');
			$this->createdTables = [$tableName, $referencedTable];

			$result = self::em()->executeQuery("alter {$tableName} (add foreign key (parent_id) references {$referencedTable} (id), add index idx_parent (parent_id), add parent_id = integer)");

			$this->assertNull($result);
			$connection = self::em()->getConnection();
			$this->assertSame(['idx_parent'], array_keys($connection->getIndexes($tableName)));
			$this->assertArrayHasKey("fk_{$tableName}_parent_id", $connection->getForeignKeys($tableName));
		}

		/**
		 * Redefining the index a foreign key relies on, under the same name:
		 * on MySQL one statement, so the foreign key never lacks an index.
		 * @return void
		 */
		public function testRedefinesAnIndexAForeignKeyReliesOn(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();
			$this->createRelation($referencedTable, $tableName);

			$result = self::em()->executeQuery("alter {$tableName} (drop index idx_parent, add unique index idx_parent (parent_id))");

			$this->assertNull($result);
			$this->assertSame('unique', self::em()->getConnection()->getIndexes($tableName)['idx_parent']['type']);
		}

		/**
		 * Dropping a foreign key together with the index it relied on.
		 * @return void
		 */
		public function testDropsAForeignKeyAndTheIndexItReliedOn(): void {
			$referencedTable = $this->nextTableName();
			$tableName = $this->nextTableName();
			$this->createRelation($referencedTable, $tableName);

			$result = self::em()->executeQuery("alter {$tableName} (drop index idx_parent, drop foreign key (parent_id))");

			$this->assertNull($result);
			$this->assertArrayNotHasKey('idx_parent', self::em()->getConnection()->getIndexes($tableName));
			$this->assertSame([], self::em()->getConnection()->getForeignKeys($tableName));
		}
	}
