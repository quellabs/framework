<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\Tests\Support\SqliteTestEnvironment;

	/**
	 * The SQLite connection has a REGEXP implementation with MySQL semantics.
	 */
	class RegexpFunctionTest extends TestCase {

		/**
		 * Returns the shared SQLite test connection.
		 * @return DatabaseAdapter
		 */
		private static function connection(): DatabaseAdapter {
			return SqliteTestEnvironment::entityManager()->getConnection();
		}

		/**
		 * Runs a single-value SELECT and returns the value.
		 * @param string $sql
		 * @return mixed
		 */
		private function fetchValue(string $sql): mixed {
			$statement = self::connection()->execute($sql);

			$this->assertNotNull($statement);

			$row = $statement->fetch('num');

			$this->assertIsArray($row);

			return $row[0];
		}

		/**
		 * REGEXP and NOT REGEXP match case-insensitively and return 1/0.
		 * @return void
		 */
		public function testRegexpOperatorMatchesCaseInsensitively(): void {
			$this->assertSame(1, $this->fetchValue("SELECT 'Abc' REGEXP '^a'"));
			$this->assertSame(0, $this->fetchValue("SELECT 'Abc' REGEXP '^b'"));
			$this->assertSame(1, $this->fetchValue("SELECT 'Abc' NOT REGEXP '^b'"));
		}

		/**
		 * A NULL operand makes REGEXP and NOT REGEXP NULL.
		 * @return void
		 */
		public function testNullOperandYieldsNull(): void {
			$this->assertNull($this->fetchValue("SELECT NULL REGEXP 'a'"));
			$this->assertNull($this->fetchValue("SELECT NULL NOT REGEXP 'a'"));
		}

		/**
		 * An invalid pattern makes the statement fail.
		 * @return void
		 */
		public function testInvalidPatternFails(): void {
			$statement = self::connection()->execute("SELECT 'a' REGEXP '('");

			$this->assertNull($statement);
			$this->assertStringContainsString("Invalid regular expression '('", self::connection()->getLastErrorMessage());
		}
	}
