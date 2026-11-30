<?php

	namespace Quellabs\ObjectQuel\Tests\PostgreSQL;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * Drops an indexed column and its index in one `alter` statement against
	 * the suite's PostgreSQL connection, the index drop declared after the
	 * column drop — the shape a generated migration's down() takes when it
	 * reverts an added, indexed column. PostgreSQL drops an index along with
	 * its column, so this only succeeds when the index drop runs first.
	 */
	class AlterTableDropIndexedColumnPostgresTest extends TestCase {

		/** @var string Table created by the test, dropped in tearDown(). */
		private string $tableName = '';

		/**
		 * Returns the suite's shared entity manager.
		 * @return EntityManager
		 */
		private static function em(): EntityManager {
			$em = $GLOBALS['test_em'];

			if (!$em instanceof EntityManager) {
				throw new \RuntimeException("Test bootstrap did not initialize \$GLOBALS['test_em']");
			}

			return $em;
		}

		/**
		 * Drops the test's table.
		 * @return void
		 */
		protected function tearDown(): void {
			if ($this->tableName !== '') {
				$connection = self::em()->getConnection();
				$connection->execute('DROP TABLE IF EXISTS ' . $connection->escapeIdentifier($this->tableName));
			}
		}

		public function testDropsAnIndexedColumnWithItsIndexDeclaredAfterIt(): void {
			$this->tableName = 'alt_pg_drop_indexed_' . getmypid();
			self::em()->executeQuery("create {$this->tableName} (id = integer identity, reference = string(64) nullable, primary key (id))");
			self::em()->executeQuery("alter {$this->tableName} (add index idx_reference (reference))");

			$result = self::em()->executeQuery("alter {$this->tableName} (drop reference, drop index idx_reference)");

			$this->assertNull($result);
			$this->assertArrayNotHasKey('reference', self::em()->getConnection()->getColumns($this->tableName));
			$this->assertArrayNotHasKey('idx_reference', self::em()->getConnection()->getIndexes($this->tableName));
		}
	}
