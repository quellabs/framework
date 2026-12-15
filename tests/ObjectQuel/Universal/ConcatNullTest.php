<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * concat() returns NULL when any argument is NULL, on every database and in memory (MySQL semantics).
	 */
	class ConcatNullTest extends TestCase {

		/** @var int Id of the user inserted by the current test */
		private int $userId = 0;

		/** @var string Username of the user inserted by the current test */
		private string $username = '';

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
		 * Inserts a user and writes a JSON fixture with a NULL and a non-NULL field.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();
			$connection = self::em()->getConnection();

			$this->username = "cnt_{$pid}";

			$connection->execute(
				'INSERT INTO users (username, password, banned) VALUES (:username, :password, :banned)',
				['username' => $this->username, 'password' => 'pw', 'banned' => false]
			);

			$statement = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $this->username]);

			if ($statement === null) {
				throw new \RuntimeException("Could not read back user {$this->username}");
			}

			$row = $statement->fetch('assoc');

			$this->assertIsArray($row);
			$this->assertIsNumeric($row['id']);

			$this->userId = (int)$row['id'];
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "cnt_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['name' => 'a', 'suffix' => null]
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
		 * Runs a single-row query and returns the value of its 'v' column.
		 * @param string $query
		 * @return mixed
		 */
		private function fetchValue(string $query): mixed {
			$rows = self::em()->getAll($query);

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);

			return $rows[0]['v'];
		}

		/**
		 * Returns the json_source() expression for the fixture file.
		 * @return string
		 */
		private function jsonSource(): string {
			return "json_source('" . addslashes($this->jsonPath) . "')";
		}

		/**
		 * A NULL argument makes a database-evaluated concat() NULL.
		 * @return void
		 */
		public function testDatabaseConcatWithNullIsNull(): void {
			$this->assertNull($this->fetchValue("
				range of u is App\\Entities\\UserEntity
				retrieve (v = concat(u.username, null, 'x'))
				where u.id = {$this->userId}
			"));
		}

		/**
		 * Without NULL arguments a database-evaluated concat() joins its arguments.
		 * @return void
		 */
		public function testDatabaseConcatWithoutNullJoinsArguments(): void {
			$this->assertSame("{$this->username}x", $this->fetchValue("
				range of u is App\\Entities\\UserEntity
				retrieve (v = concat(u.username, 'x'))
				where u.id = {$this->userId}
			"));
		}

		/**
		 * A NULL JSON field makes an in-memory concat() NULL.
		 * @return void
		 */
		public function testInMemoryConcatWithNullIsNull(): void {
			$this->assertNull($this->fetchValue("
				range of j is {$this->jsonSource()}
				retrieve (v = concat(j.name, j.suffix))
			"));
		}

		/**
		 * Without NULL arguments an in-memory concat() joins its arguments.
		 * @return void
		 */
		public function testInMemoryConcatWithoutNullJoinsArguments(): void {
			$this->assertSame('ax', $this->fetchValue("
				range of j is {$this->jsonSource()}
				retrieve (v = concat(j.name, 'x'))
			"));
		}

		/**
		 * A NULL argument in a constant query makes concat() NULL.
		 * @return void
		 */
		public function testConstantConcatWithNullIsNull(): void {
			$this->assertNull($this->fetchValue("retrieve (v = concat('a', null))"));
		}

		/**
		 * A concat() condition with a NULL argument matches no rows, in the database and in memory.
		 * @return void
		 */
		public function testConcatWithNullInConditionMatchesNothing(): void {
			$this->assertCount(0, self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where u.id = {$this->userId} and concat(u.username, null) = '{$this->username}'
			"));

			$this->assertCount(0, self::em()->getAll("
				range of j is {$this->jsonSource()}
				retrieve (j.name)
				where concat(j.name, j.suffix) = 'a'
			"));
		}
	}
