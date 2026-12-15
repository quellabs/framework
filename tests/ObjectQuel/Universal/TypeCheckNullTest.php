<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * is_numeric(), is_integer() and is_float() return false for a NULL value, in the database and in memory.
	 */
	class TypeCheckNullTest extends TestCase {

		/** @var int Id of the user inserted by the current test; it has no posts */
		private int $userId = 0;

		/** @var string JSON fixture file written by the current test */
		private string $jsonPath = '';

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
		 * Inserts a user without posts and writes a JSON fixture with a NULL and a numeric field.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();
			$username = "tcn_{$pid}";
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
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "tcn_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['missing' => null, 'amount' => 5]
			]));
		}

		/**
		 * Removes the inserted user and the JSON fixture.
		 * @return void
		 */
		protected function tearDown(): void {
			self::em()->getConnection()->execute('DELETE FROM users WHERE id = :id', ['id' => $this->userId]);
			@unlink($this->jsonPath);
		}

		/**
		 * Runs a single-row query and returns that row.
		 * @param string $query
		 * @return array<string, mixed>
		 */
		private function fetchRow(string $query): array {
			$rows = self::em()->getAll($query);

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);

			return $rows[0];
		}

		/**
		 * Asserts a type-check result is true or false; engines return 1/0 or a boolean.
		 * @param bool $expected
		 * @param mixed $actual
		 * @return void
		 */
		private function assertCheckResult(bool $expected, mixed $actual): void {
			$this->assertNotNull($actual);
			$this->assertIsScalar($actual);
			$this->assertSame($expected, (bool)$actual);
		}

		/**
		 * Returns the json_source() expression for the fixture file.
		 * @return string
		 */
		private function jsonSource(): string {
			return "json_source('" . addslashes($this->jsonPath) . "')";
		}

		/**
		 * Columns of a left-joined range without a match are NULL, so every check yields false.
		 * p.id is numeric-typed; p.title is text and goes through a regexp match.
		 * @return void
		 */
		public function testChecksOnNullColumnAreFalse(): void {
			$row = $this->fetchRow("
				range of u is App\Entities\UserEntity
				range of p is App\Entities\PostEntity via u.id = p.userId
				retrieve (n = is_numeric(p.id), i = is_integer(p.id), f = is_float(p.id), t = is_numeric(p.title))
				where u.id = {$this->userId}
			");

			$this->assertCheckResult(false, $row['n']);
			$this->assertCheckResult(false, $row['i']);
			$this->assertCheckResult(false, $row['f']);
			$this->assertCheckResult(false, $row['t']);
		}

		/**
		 * A check on a NULL column doesn't hold in a condition, and its negation does.
		 * @return void
		 */
		public function testCheckOnNullColumnDoesNotMatch(): void {
			foreach (['is_numeric(p.id)', 'is_numeric(p.title)'] as $check) {
				$this->assertCount(0, self::em()->getAll("
					range of u is App\Entities\UserEntity
					range of p is App\Entities\PostEntity via u.id = p.userId
					retrieve (u.id)
					where u.id = {$this->userId} and {$check}
				"), $check);

				$this->assertCount(1, self::em()->getAll("
					range of u is App\Entities\UserEntity
					range of p is App\Entities\PostEntity via u.id = p.userId
					retrieve (u.id)
					where u.id = {$this->userId} and not {$check}
				"), "not {$check}");
			}
		}

		/**
		 * A non-nullable numeric column of the main range still gives a definite result.
		 * @return void
		 */
		public function testChecksOnNonNullColumnAreDefinite(): void {
			$row = $this->fetchRow("
				range of u is App\Entities\UserEntity
				retrieve (n = is_numeric(u.id), f = is_float(u.id))
				where u.id = {$this->userId} and is_integer(u.id)
			");

			$this->assertCheckResult(true, $row['n']);
			$this->assertCheckResult(false, $row['f']);
		}

		/**
		 * A null literal is not a number, so the check is false and its negation holds.
		 * @return void
		 */
		public function testNullLiteralIsFalse(): void {
			$row = $this->fetchRow("
				range of u is App\Entities\UserEntity
				retrieve (n = is_numeric(null))
				where u.id = {$this->userId}
			");

			$this->assertCheckResult(false, $row['n']);

			$this->assertCount(1, self::em()->getAll("
				range of u is App\Entities\UserEntity
				retrieve (u.id)
				where u.id = {$this->userId} and not is_numeric(null)
			"));
		}

		/**
		 * Checks on number and boolean literals produce one value each, including a false result.
		 * @return void
		 */
		public function testLiteralChecksAreRenderedOnce(): void {
			$row = $this->fetchRow("
				range of u is App\Entities\UserEntity
				retrieve (i = is_integer(2), f = is_integer(1.5), b = is_numeric(true))
				where u.id = {$this->userId}
			");

			$this->assertCheckResult(true, $row['i']);
			$this->assertCheckResult(false, $row['f']);
			$this->assertCheckResult(false, $row['b']);
		}

		/**
		 * In memory, a NULL JSON field yields false; a numeric one yields true.
		 * @return void
		 */
		public function testInMemoryChecksOnNullAreFalse(): void {
			$row = $this->fetchRow("
				range of j is {$this->jsonSource()}
				retrieve (n = is_numeric(j.missing), i = is_integer(j.missing), f = is_float(j.missing), a = is_numeric(j.amount))
			");

			$this->assertCheckResult(false, $row['n']);
			$this->assertCheckResult(false, $row['i']);
			$this->assertCheckResult(false, $row['f']);
			$this->assertCheckResult(true, $row['a']);

			$this->assertCount(0, self::em()->getAll("
				range of j is {$this->jsonSource()}
				retrieve (j.amount)
				where is_numeric(j.missing)
			"));

			$this->assertCount(1, self::em()->getAll("
				range of j is {$this->jsonSource()}
				retrieve (j.amount)
				where not is_numeric(j.missing)
			"));
		}
	}
