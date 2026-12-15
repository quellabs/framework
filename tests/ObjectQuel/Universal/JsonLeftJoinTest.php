<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * A JSON range linked to a database range by a join condition alone is left-joined: unmatched database rows stay.
	 */
	class JsonLeftJoinTest extends TestCase {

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
		 * Inserts two users and writes a JSON fixture with one row linked to the first.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();

			$this->insertUser("jlj_a_{$pid}");
			$this->insertUser("jlj_b_{$pid}");

			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "jlj_test_{$pid}.json";
			$this->writeJson([
				['uid' => $this->userIds[0], 'tag' => 'hit']
			]);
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
		 * Inserts a user and records its id.
		 * @param string $username
		 * @return void
		 */
		private function insertUser(string $username): void {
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

			$this->userIds[] = (int)$row['id'];
		}

		/**
		 * Writes the JSON fixture.
		 * @param list<array<string, mixed>> $rows
		 * @return void
		 */
		private function writeJson(array $rows): void {
			file_put_contents($this->jsonPath, json_encode($rows));
		}

		/**
		 * Runs a query over both test users and the JSON fixture and returns [user id => j.tag], ordered by user id.
		 * @param string $condition Condition AND-ed with the user scope
		 * @return array<int, mixed>
		 */
		private function tagsByUser(string $condition): array {
			$a = $this->userIds[0];
			$b = $this->userIds[1];
			$source = "json_source('" . addslashes($this->jsonPath) . "')";

			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				range of j is {$source}
				retrieve (u.id, j.tag)
				where (u.id = {$a} or u.id = {$b}) and {$condition}
			");

			$tags = [];

			foreach ($rows as $row) {
				$this->assertIsNumeric($row['u.id']);
				$tags[(int)$row['u.id']] = $row['j.tag'];
			}

			ksort($tags);

			return $tags;
		}

		/**
		 * A join condition alone keeps the unmatched user, with null JSON fields.
		 * @return void
		 */
		public function testJoinConditionAloneKeepsUnmatchedDatabaseRow(): void {
			$expected = [
				$this->userIds[0] => 'hit',
				$this->userIds[1] => null
			];

			$this->assertSame($expected, $this->tagsByUser('u.id = j.uid'));
		}

		/**
		 * A filter on a JSON field makes the join inner: the unmatched user is dropped.
		 * @return void
		 */
		public function testJsonFieldFilterMakesJoinInner(): void {
			$this->assertSame([$this->userIds[0] => 'hit'], $this->tagsByUser('u.id = j.uid and j.tag = "hit"'));
		}

		/**
		 * An empty JSON source keeps every database row, with null JSON fields.
		 * @return void
		 */
		public function testEmptyJsonSourceKeepsDatabaseRows(): void {
			$this->writeJson([]);

			$this->assertSame([$this->userIds[0], $this->userIds[1]], array_keys($this->tagsByUser('u.id = j.uid')));
		}

		/**
		 * A database-only condition next to the join condition still filters the result.
		 * @return void
		 */
		public function testDatabaseConditionStillFilters(): void {
			$condition = "u.id = j.uid and u.id = {$this->userIds[1]}";

			$this->assertSame([$this->userIds[1] => null], $this->tagsByUser($condition));
		}
	}
