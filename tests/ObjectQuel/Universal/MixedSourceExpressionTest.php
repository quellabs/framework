<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * Conditions whose operands mix a JSON field and a database field are evaluated in memory, not sent to SQL.
	 */
	class MixedSourceExpressionTest extends TestCase {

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
		 * Inserts a user and writes a JSON fixture with one row linked to it.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();
			$connection = self::em()->getConnection();

			$this->username = "mse_{$pid}";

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
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "mse_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['uid' => $this->userId, 'offset' => 5, 'tag' => 'hit']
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
		 * Lists mixed conditions, with %ID% and %NAME% for the user's id and username, and whether they hold.
		 * @return array<string, array{string, bool}>
		 */
		public static function mixedConditions(): array {
			return [
				'ifnull holds'         => ['ifnull(j.uid, u.id) = u.id', true],
				'ifnull fails'         => ['ifnull(j.uid, u.id) = u.id + 1', false],
				'arithmetic holds'     => ['u.id + j.offset = %ID% + 5', true],
				'arithmetic fails'     => ['u.id + j.offset = %ID%', false],
				'concat holds'         => ['concat(u.username, j.tag) = "%NAME%hit"', true],
				'concat fails'         => ['concat(u.username, j.tag) = "%NAME%"', false],
				'single operand holds' => ['is_numeric(u.id + j.offset)', true],
				'single operand joins' => ['is_empty(u.id - j.uid)', true]
			];
		}

		/**
		 * A condition mixing JSON and database fields filters the joined rows in memory.
		 * @param string $condition
		 * @param bool $holds
		 * @return void
		 */
		#[DataProvider('mixedConditions')]
		public function testMixedConditionIsEvaluatedInMemory(string $condition, bool $holds): void {
			$condition = str_replace(['%ID%', '%NAME%'], [(string)$this->userId, $this->username], $condition);
			$source = "json_source('" . addslashes($this->jsonPath) . "')";

			$query = "
				range of u is App\\Entities\\UserEntity
				range of j is {$source}
				retrieve (u.id, j.tag)
				where u.id = {$this->userId} and {$condition}
			";

			foreach (self::em()->explainQuery($query)->getSql() as $sql) {
				$this->assertStringNotContainsString('j.', $sql);
			}

			$this->assertSame($holds ? ['hit'] : [], $this->matchedTags(self::em()->getAll($query)));
		}

		/**
		 * Returns the JSON tags of result rows that matched a JSON row. A NULL-tolerant condition such as
		 * ifnull() left-joins the JSON range, so a failing condition can still return the user with a null tag.
		 * @param array<int, array<string, mixed>> $rows
		 * @return array<int, mixed>
		 */
		private function matchedTags(array $rows): array {
			$tags = array_column($rows, 'j.tag');

			return array_values(array_filter($tags, fn($tag) => $tag !== null));
		}
	}
