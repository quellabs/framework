<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilities;
	use Quellabs\ObjectQuel\Execution\ExecutionContext;
	use Quellabs\ObjectQuel\Execution\Executors\AlterTableExecutor;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstAlterTable;
	use Quellabs\ObjectQuel\ObjectQuel\Lexer;
	use Quellabs\ObjectQuel\ObjectQuel\Parser;
	use Quellabs\ObjectQuel\Tests\Support\FkTestSupport;

	/**
	 * A column drop or rename through AlterTableExecutor::execute() on a real
	 * SQLite connection. Before such a change the executor checks the table
	 * for bindings; SQLite has no stored routines, so it can have no bindings,
	 * and the check finds none instead of refusing the statement.
	 */
	class AlterTableDropColumnSqliteTest extends TestCase {
		use FkTestSupport;

		public function testFindsNoBindingsOnSqlite(): void {
			$adapter = $this->makeSqliteAdapter();
			$adapter->execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, note TEXT NULL)');

			$this->assertSame([], $adapter->findBindingTriggersOnTable('orders'));
		}

		public function testDropsAndRenamesAColumnThroughTheExecutor(): void {
			$adapter = $this->makeSqliteAdapter();
			$adapter->execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, note TEXT NULL, old_name TEXT NULL)');

			$ast = (new Parser(new Lexer('alter orders (drop note, rename old_name to new_name)'), $this->makeFkEntityStore()))->parse();
			self::assertInstanceOf(AstAlterTable::class, $ast);

			(new AlterTableExecutor($adapter, new PlatformCapabilities($adapter)))->execute($ast, new ExecutionContext([]));

			$columns = array_column($adapter->execute('PRAGMA table_info(orders)')->fetchAll('assoc'), 'name');
			$this->assertSame(['id', 'new_name'], $columns);
		}
	}
