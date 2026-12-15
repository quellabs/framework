<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * In-memory conditions treat a comparison with a missing or null JSON field as unknown, as SQL does.
	 */
	class JsonNullComparisonTest extends TestCase {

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
		 * Writes a JSON fixture where row "a" has no x and row "b" has x = 1.
		 * @return void
		 */
		protected function setUp(): void {
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jnc_test_' . getmypid() . '.json';

			file_put_contents($this->jsonPath, json_encode([
				['tag' => 'a'],
				['tag' => 'b', 'x' => 1]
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

			$statement = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $username]);

			if ($statement === null) {
				throw new \RuntimeException("Could not read back user {$username}");
			}

			$row = $statement->fetch('assoc');

			$this->assertIsArray($row);
			$this->assertIsNumeric($row['id']);

			$id = (int)$row['id'];
			$this->userIds[] = $id;

			return $id;
		}

		/**
		 * Returns the JSON fixture path quoted for a json_source() call.
		 * @return string
		 */
		private function jsonSource(): string {
			return "json_source('" . addslashes($this->jsonPath) . "')";
		}

		/**
		 * Runs a query and returns its rows as a list.
		 * @param string $query
		 * @return array<int, array<string, mixed>>
		 */
		private function fetchRows(string $query): array {
			$result = self::em()->executeQuery($query);

			$this->assertNotNull($result);

			$rows = [];

			foreach ($result as $row) {
				$rows[] = $row;
			}

			return $rows;
		}

		/**
		 * Lists JSON-only conditions with the tags they must match.
		 * @return array<string, array{string, string[]}>
		 */
		public static function jsonConditions(): array {
			return [
				'equals'                   => ['j.x = 1', ['b']],
				'not equals'               => ['j.x <> 1', []],
				'not of equals'            => ['not (j.x = 1)', []],
				'less than'                => ['j.x < 5', ['b']],
				'not greater or equal'     => ['not (j.x >= 5)', ['b']],
				'in'                       => ['j.x in (1, 2)', ['b']],
				'not in'                   => ['not (j.x in (2, 3))', ['b']],
				'arithmetic'               => ['j.x + 1 <> 3', ['b']],
				'is_null still decides'    => ['is_null(j.x)', ['a']],
				'or with unknown and true' => ['j.x = 1 or j.tag = "a"', ['a', 'b']]
			];
		}

		/**
		 * A condition on a missing field is unknown, so neither it nor its negation keeps the row.
		 * @param string $condition
		 * @param string[] $expectedTags Ascending
		 * @return void
		 */
		#[DataProvider('jsonConditions')]
		public function testConditionOnMissingField(string $condition, array $expectedTags): void {
			$rows = $this->fetchRows("
				range of j is {$this->jsonSource()}
				retrieve (j.tag)
				where {$condition}
			");

			$tags = array_column($rows, 'j.tag');
			sort($tags);

			$this->assertSame($expectedTags, $tags);
		}

		/**
		 * A projected comparison with a missing field is NULL.
		 * @return void
		 */
		public function testProjectedComparisonOnMissingFieldIsNull(): void {
			$rows = $this->fetchRows("
				range of j is {$this->jsonSource()}
				retrieve (j.tag, matches = (j.x = 1))
				sort by j.tag asc
			");

			$this->assertCount(2, $rows);
			$this->assertNull($rows[0]['matches']);
			$this->assertTrue((bool)$rows[1]['matches']);
		}

		/**
		 * A comparison with a NULL constant in a constant-only query is NULL, and as a condition keeps no row.
		 * @return void
		 */
		public function testConstantNullComparison(): void {
			$projected = $this->fetchRows('retrieve (v = (null = 1))');
			$filtered = $this->fetchRows('retrieve (v = 1) where null = 1');
			$negated = $this->fetchRows('retrieve (v = 1) where not (null = 1)');

			$this->assertCount(1, $projected);
			$this->assertNull($projected[0]['v']);
			$this->assertCount(0, $filtered);
			$this->assertCount(0, $negated);
		}

		/**
		 * A join condition comparing a missing JSON field matches nothing; the row with the field still joins.
		 * @return void
		 */
		public function testJoinOnMissingFieldMatchesNothing(): void {
			$userId = $this->insertUser('jnc_' . getmypid());

			file_put_contents($this->jsonPath, json_encode([
				['tag' => 'nouid'],
				['tag' => 'hasuid', 'uid' => $userId]
			]));

			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				range of j is {$this->jsonSource()}
				retrieve (u.id, j.tag)
				where u.id = {$userId} and u.id = j.uid
			");

			$this->assertCount(1, $rows);
			$this->assertEquals($userId, $rows[0]['u.id']);
			$this->assertSame('hasuid', $rows[0]['j.tag']);
		}

		/**
		 * A temp-table column holding a comparison that is NULL for every JSON row can still be created and read.
		 * @return void
		 */
		public function testTempTableColumnOfNullComparisons(): void {
			$rows = $this->fetchRows("
				range of t is (
					range of j is {$this->jsonSource()}
					retrieve (j.tag, unknown = (j.missing = 1))
				)
				retrieve (t.tag, t.unknown)
			");

			$this->assertCount(2, $rows);
			$this->assertNull($rows[0]['t.unknown']);
			$this->assertNull($rows[1]['t.unknown']);
		}
	}
