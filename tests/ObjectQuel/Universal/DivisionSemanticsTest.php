<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * Division follows MySQL on every backend and in memory: a fractional result for integers, NULL when dividing by zero.
	 */
	class DivisionSemanticsTest extends TestCase {

		/** @var int Id of the user inserted by the current test */
		private int $userId = 0;

		/**
		 * Returns the shared EntityManager created by the test bootstrap.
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
		 * Inserts a user so database-evaluated queries return one row.
		 * @return void
		 */
		protected function setUp(): void {
			$username = 'dvs_' . getmypid();
			$connection = self::em()->getConnection();

			$connection->execute(
				'INSERT INTO users (username, password, banned) VALUES (:username, :password, :banned)',
				['username' => $username, 'password' => 'pw', 'banned' => false]
			);

			$statement = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $username]);

			if ($statement === null) {
				throw new \RuntimeException("Could not read back user {$username}");
			}

			$row = $statement->fetch('assoc');

			$this->assertIsArray($row);
			$this->assertIsNumeric($row['id']);

			$this->userId = (int)$row['id'];
		}

		/**
		 * Removes the inserted user.
		 * @return void
		 */
		protected function tearDown(): void {
			self::em()->getConnection()->execute('DELETE FROM users WHERE id = :id', ['id' => $this->userId]);
		}

		/**
		 * Evaluates a value expression in the database, against the inserted user, and returns it.
		 * @param string $expression
		 * @param array<string, mixed> $parameters
		 * @return mixed
		 */
		private function databaseValue(string $expression, array $parameters = []): mixed {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (v = {$expression})
				where u.id = {$this->userId}
			", $parameters);

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);

			return $rows[0]['v'];
		}

		/**
		 * Asserts that a value is numerically equal to the expected number.
		 * @param float $expected
		 * @param mixed $actual
		 * @return void
		 */
		private function assertNumber(float $expected, mixed $actual): void {
			$this->assertIsNumeric($actual);
			$this->assertEqualsWithDelta($expected, (float)$actual, 0.00001);
		}

		/**
		 * Dividing integers in the database gives a fractional result.
		 * @return void
		 */
		public function testDatabaseIntegerDivisionIsFractional(): void {
			$this->assertNumber(3.5, $this->databaseValue('7 / 2'));
			$this->assertNumber(0.5, $this->databaseValue('u.id / (u.id * 2)'));
			$this->assertNumber(3.5, $this->databaseValue(':a / :b', ['a' => 7, 'b' => 2]));
		}

		/**
		 * Dividing by zero in the database gives NULL instead of an error.
		 * @return void
		 */
		public function testDatabaseDivisionByZeroIsNull(): void {
			$this->assertNull($this->databaseValue('7 / 0'));
			$this->assertNull($this->databaseValue('u.id / (u.id - u.id)'));
		}

		/**
		 * A division in a database condition compares as a fractional number.
		 * @return void
		 */
		public function testDatabaseDivisionInCondition(): void {
			$query = "
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where u.id = {$this->userId} and %s
			";

			$this->assertCount(1, self::em()->getAll(sprintf($query, '7 / 2 = 3.5')));
			$this->assertCount(0, self::em()->getAll(sprintf($query, '7 / 2 = 3')));
		}

		/**
		 * In memory, integer division is fractional and division by zero gives NULL.
		 * @return void
		 */
		public function testInMemoryDivision(): void {
			$rows = self::em()->getAll('retrieve (a = 7 / 2, b = 7 / 0)');

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);
			$this->assertNumber(3.5, $rows[0]['a']);
			$this->assertNull($rows[0]['b']);
		}
	}
