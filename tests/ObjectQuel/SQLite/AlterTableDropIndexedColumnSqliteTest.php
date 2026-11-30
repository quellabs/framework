<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilities;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\Execution\ExecutionContext;
	use Quellabs\ObjectQuel\Execution\Executors\AlterTableExecutor;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstAlterTable;
	use Quellabs\ObjectQuel\ObjectQuel\Lexer;
	use Quellabs\ObjectQuel\ObjectQuel\Parser;
	use Quellabs\ObjectQuel\Tests\Support\FkTestSupport;

	/**
	 * Drops an indexed column and its index in one `alter` statement, running
	 * AlterTableExecutor's compiled statements against a real SQLite
	 * connection. SQLite refuses to drop a column an index still covers, so
	 * this only succeeds when the index drop runs before the column drop,
	 * whatever their declared order — the shape a generated migration's
	 * down() takes when it reverts an added, indexed column. Runs
	 * compileSql() rather than execute(): execute()'s binding check scans
	 * triggers, which the SQLite adapter does not support.
	 */
	class AlterTableDropIndexedColumnSqliteTest extends TestCase {
		use FkTestSupport;

		/**
		 * Parses an `alter` statement, compiles it through AlterTableExecutor
		 * and runs the statements in order, failing on the first one the
		 * database refuses.
		 * @param DatabaseAdapter $adapter
		 * @param string $quel
		 * @return void
		 */
		private function alter(DatabaseAdapter $adapter, string $quel): void {
			$ast = (new Parser(new Lexer($quel), $this->makeFkEntityStore()))->parse();
			self::assertInstanceOf(AstAlterTable::class, $ast);

			foreach ((new AlterTableExecutor($adapter, new PlatformCapabilities($adapter)))->compileSql($ast) as $statement) {
				self::assertNotNull($adapter->execute($statement), $statement . ': ' . $adapter->getLastErrorMessage());
			}
		}

		/**
		 * Returns the names of a table's columns.
		 * @param DatabaseAdapter $adapter
		 * @param string $table
		 * @return list<string>
		 */
		private function columnNames(DatabaseAdapter $adapter, string $table): array {
			return array_column($adapter->execute("PRAGMA table_info({$table})")->fetchAll('assoc'), 'name');
		}

		/**
		 * Returns the names of a table's indexes.
		 * @param DatabaseAdapter $adapter
		 * @param string $table
		 * @return list<string>
		 */
		private function indexNames(DatabaseAdapter $adapter, string $table): array {
			return array_column($adapter->execute("PRAGMA index_list({$table})")->fetchAll('assoc'), 'name');
		}

		public function testDropsAnIndexedColumnWithItsIndexDeclaredAfterIt(): void {
			$adapter = $this->makeSqliteAdapter();
			$adapter->execute('CREATE TABLE portions (id INTEGER PRIMARY KEY, reference TEXT NULL, done INTEGER NOT NULL DEFAULT 0)');
			$adapter->execute('CREATE INDEX idx_reference ON portions (reference)');

			$this->alter($adapter, 'alter portions (drop reference, drop done, drop index idx_reference)');

			$this->assertSame(['id'], $this->columnNames($adapter, 'portions'));
			$this->assertNotContains('idx_reference', $this->indexNames($adapter, 'portions'));
		}
	}
