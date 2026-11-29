<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * Where conditions in queries that combine a database range with a JSON-source range, or use only a JSON source.
	 */
	class MixedSourceConstantConditionTest extends TestCase {

		/** @var int[] User ids inserted by the current test, removed in tearDown() */
		private array $userIds = [];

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
		 * Inserts two lower-case users and writes a two-row JSON fixture.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();

			$this->userIds[] = $this->insertUser("mscc_a_{$pid}");
			$this->userIds[] = $this->insertUser("mscc_b_{$pid}");

			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "mscc_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['tag' => 'nomatch', 'flag' => 0],
				['tag' => 'flagset', 'flag' => 1]
			]));
		}

		/**
		 * Removes the inserted users and the JSON fixture.
		 * @return void
		 */
		protected function tearDown(): void {
			$connection = self::em()->getConnection();

			foreach ($this->userIds as $id) {
				$connection->execute('DELETE FROM users WHERE id = :id', ['id' => $id]);
			}

			$this->userIds = [];
			@unlink($this->jsonPath);
		}

		/**
		 * Inserts a user and returns its id.
		 * @param string $username
		 * @return int
		 */
		private function insertUser(string $username): int {
			$connection = self::em()->getConnection();

			$connection->execute(
				'INSERT INTO users (username, password, banned) VALUES (:username, :password, :banned)',
				['username' => $username, 'password' => 'pw', 'banned' => false]
			);

			$row = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $username])->fetch('assoc');
			$this->assertIsArray($row);

			return (int)$row['id'];
		}

		/**
		 * Replaces the %A% placeholder with the first user's id and %PID% with the process id.
		 * @param string $condition
		 * @return string
		 */
		private function expandPlaceholders(string $condition): string {
			return str_replace(['%A%', '%PID%'], [(string)$this->userIds[0], (string)getmypid()], $condition);
		}

		/**
		 * Runs a query over the test users cross-joined with the JSON fixture.
		 * @param string $condition Quel condition AND-ed with the user scope
		 * @return array<int, array<string, mixed>>
		 */
		private function runMixedQuery(string $condition): array {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			$result = self::em()->executeQuery("
				range of u is App\\Entities\\UserEntity
				range of j is json_source('" . addslashes($this->jsonPath) . "')
				retrieve (u.id, j.tag)
				where (u.id = {$a} or u.id = {$b}) and {$condition}
			");

			$this->assertNotNull($result);

			$rows = [];

			foreach ($result as $row) {
				$rows[] = $row;
			}

			return $rows;
		}

		/**
		 * Lists mixed-query conditions with the number of (user, json) pairs they must keep.
		 * @return array<string, array{string, int}>
		 */
		public static function mixedConditions(): array {
			return [
				'false constant'                   => ['1 = 2', 0],
				'true constant'                    => ['2 = 2', 4],
				'json or false constant'           => ['(j.flag = 1 or 1 = 2)', 2],
				'json or true constant'            => ['(j.flag = 1 or 2 = 2)', 4],
				'db or false constant'             => ['(u.id = %A% or 1 = 2)', 2],
				'db or json or false constant'     => ['(u.id = %A% or j.flag = 1 or 1 = 2)', 3]
			];
		}

		/**
		 * A constant condition filters a mixed query like any other condition.
		 * @param string $condition
		 * @param int $expectedCount
		 * @return void
		 */
		#[DataProvider('mixedConditions')]
		public function testConstantConditionInMixedQuery(string $condition, int $expectedCount): void {
			$rows = $this->runMixedQuery($this->expandPlaceholders($condition));

			$this->assertCount($expectedCount, $rows);
		}

		/**
		 * Lists conditions whose outcome depends on the database dialect.
		 * @return array<string, array{string}>
		 */
		public static function dialectDependentConditions(): array {
			return [
				'string comparison with case difference' => ['"abc" = "ABC"'],
				'division of integer literals'           => ['7 / 2 = 3'],
				'column comparison with case difference' => ['u.username = "MSCC_A_%PID%"']
			];
		}

		/**
		 * A database-only condition in a mixed query is decided by the database, matching a database-only query.
		 * @param string $condition
		 * @return void
		 */
		#[DataProvider('dialectDependentConditions')]
		public function testDatabaseConditionInMixedQueryFollowsDatabaseSemantics(string $condition): void {
			$condition = $this->expandPlaceholders($condition);
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			$databaseOnly = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where (u.id = {$a} or u.id = {$b}) and {$condition}
			");

			$mixed = $this->runMixedQuery($condition);

			// Each matching user pairs with both JSON rows
			$this->assertCount(count($databaseOnly) * 2, $mixed);
		}

		/**
		 * Lists JSON-only conditions with the tags they must match.
		 * @return array<string, array{string, string[]}>
		 */
		public static function jsonOnlyConditions(): array {
			return [
				'false constant'           => ['1 = 2', []],
				'true constant'            => ['2 = 2', ['flagset', 'nomatch']],
				'json or false constant'   => ['j.flag = 1 or 1 = 2', ['flagset']],
				'json or true constant'    => ['j.flag = 1 or 2 = 2', ['flagset', 'nomatch']],
				'json and false constant'  => ['j.flag = 1 and 1 = 2', []]
			];
		}

		/**
		 * A constant condition filters a query over only a JSON source.
		 * @param string $condition
		 * @param string[] $expectedTags Ascending
		 * @return void
		 */
		#[DataProvider('jsonOnlyConditions')]
		public function testConstantConditionInJsonOnlyQuery(string $condition, array $expectedTags): void {
			$result = self::em()->executeQuery("
				range of j is json_source('" . addslashes($this->jsonPath) . "')
				retrieve (j.tag)
				where {$condition}
			");

			$this->assertNotNull($result);

			$tags = [];

			foreach ($result as $row) {
				$tags[] = $row['j.tag'];
			}

			sort($tags);

			$this->assertSame($expectedTags, $tags);
		}
	}
