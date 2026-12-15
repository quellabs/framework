<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * concat() renders booleans as 1/0, as MySQL does, on every backend and in memory.
	 */
	class ConcatBooleanTest extends TestCase {

		/** @var int Id of the banned user inserted by the current test */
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
		 * Inserts a banned user and writes a JSON fixture with boolean fields.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();
			$username = "ccb_{$pid}";
			$connection = self::em()->getConnection();

			$connection->execute(
				'INSERT INTO users (username, password, banned) VALUES (:username, :password, :banned)',
				['username' => $username, 'password' => 'pw', 'banned' => true]
			);

			$statement = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $username]);

			if ($statement === null) {
				throw new \RuntimeException("Could not read back user {$username}");
			}

			$row = $statement->fetch('assoc');

			$this->assertIsArray($row);
			$this->assertIsNumeric($row['id']);

			$this->userId = (int)$row['id'];
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "ccb_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['yes' => true, 'no' => false]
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
		 * @param array<string, mixed> $parameters
		 * @return mixed
		 */
		private function fetchValue(string $query, array $parameters = []): mixed {
			$rows = self::em()->getAll($query, $parameters);

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);

			return $rows[0]['v'];
		}

		/**
		 * Lists concat() calls over the banned user, and their expected result.
		 * @return array<string, array{string, string}>
		 */
		public static function databaseConcats(): array {
			return [
				'boolean column'   => ['concat(u.banned, "|")', '1|'],
				'boolean literals' => ['concat(true, "|", false)', '1|0']
			];
		}

		/**
		 * A boolean argument becomes 1 or 0 in a database-evaluated concat().
		 * @param string $concat
		 * @param string $expected
		 * @return void
		 */
		#[DataProvider('databaseConcats')]
		public function testDatabaseConcatRendersBooleansAsDigits(string $concat, string $expected): void {
			$this->assertSame($expected, $this->fetchValue("
				range of u is App\\Entities\\UserEntity
				retrieve (v = {$concat})
				where u.id = {$this->userId}
			"));
		}

		/**
		 * A boolean parameter becomes 1 or 0 in a database-evaluated concat().
		 * @return void
		 */
		public function testBooleanParametersRenderAsDigits(): void {
			$this->assertSame('1|0', $this->fetchValue("
				range of u is App\\Entities\\UserEntity
				retrieve (v = concat(:yes, '|', :no))
				where u.id = {$this->userId}
			", ['yes' => true, 'no' => false]));
		}

		/**
		 * Booleans become 1 or 0 in an in-memory concat(), including false.
		 * @return void
		 */
		public function testInMemoryConcatRendersBooleansAsDigits(): void {
			$this->assertSame('1|0', $this->fetchValue("retrieve (v = concat(true, '|', false))"));

			$source = "json_source('" . addslashes($this->jsonPath) . "')";

			$this->assertSame('1|0', $this->fetchValue("
				range of j is {$source}
				retrieve (v = concat(j.yes, '|', j.no))
			"));
		}
	}
