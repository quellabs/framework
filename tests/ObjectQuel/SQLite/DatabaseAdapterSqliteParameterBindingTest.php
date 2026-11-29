<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * Numeric parameters compare equal to numeric literals on SQLite, which never equates text with a number.
	 */
	class DatabaseAdapterSqliteParameterBindingTest extends TestCase {

		/**
		 * Returns the SQLite connection created by the test bootstrap.
		 * @return DatabaseAdapter
		 */
		private static function connection(): DatabaseAdapter {
			$em = $GLOBALS['test_em'];

			if (!$em instanceof EntityManager) {
				throw new \RuntimeException("Test bootstrap did not initialize \$GLOBALS['test_em']");
			}

			return $em->getConnection();
		}

		/**
		 * Runs a single-row query and returns that row.
		 * @param string $sql
		 * @param array<int|string, mixed> $parameters
		 * @return array<string, mixed>
		 */
		private function fetchRow(string $sql, array $parameters): array {
			$statement = self::connection()->execute($sql, $parameters);

			$this->assertNotNull($statement, self::connection()->getLastErrorMessage());

			$row = $statement->fetch('assoc');
			$this->assertIsArray($row);

			return $row;
		}

		/**
		 * Lists queries comparing bound values with literals, with their parameters.
		 * @return array<string, array{string, array<int|string, mixed>}>
		 */
		public static function numericComparisons(): array {
			return [
				'named integer'              => ['SELECT CASE WHEN :x = 1 THEN 1 ELSE 0 END AS r', ['x' => 1]],
				'named float'                => ['SELECT CASE WHEN :x = 1.5 THEN 1 ELSE 0 END AS r', ['x' => 1.5]],
				'positional integer'         => ['SELECT CASE WHEN ? = 1 THEN 1 ELSE 0 END AS r', [1]],
				'positional float'           => ['SELECT CASE WHEN ? = 1.5 THEN 1 ELSE 0 END AS r', [1.5]],
				'positional string, float'   => ["SELECT CASE WHEN ? = 'abc' AND ? = 1.5 THEN 1 ELSE 0 END AS r", ['abc', 1.5]],
				'repeated named float'       => ['SELECT CASE WHEN :x = 1.5 AND :x < 2 THEN 1 ELSE 0 END AS r', ['x' => 1.5]]
			];
		}

		/**
		 * A bound number equals the matching numeric literal.
		 * @param string $sql
		 * @param array<int|string, mixed> $parameters
		 * @return void
		 */
		#[DataProvider('numericComparisons')]
		public function testBoundNumberEqualsNumericLiteral(string $sql, array $parameters): void {
			$row = $this->fetchRow($sql, $parameters);

			$this->assertSame(1, (int)$row['r']);
		}

		/**
		 * Placeholder-like text inside a string literal is left untouched.
		 * @return void
		 */
		public function testPlaceholderTextInsideStringLiteralIsUnchanged(): void {
			$row = $this->fetchRow("SELECT ':x ?' AS s, CASE WHEN :x = 1.5 THEN 1 ELSE 0 END AS r", ['x' => 1.5]);

			$this->assertSame(':x ?', $row['s']);
			$this->assertSame(1, (int)$row['r']);
		}
	}
