<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\Exception\QuelException;

	/**
	 * exists() on a subquery range: supported where every result row must satisfy it, rejected elsewhere.
	 */
	class SubqueryExistsTest extends TestCase {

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
		 * Inserts two users and writes a JSON fixture linking to the first.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();

			$this->insertUser("sqex_a_{$pid}");
			$this->insertUser("sqex_b_{$pid}");

			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "sqex_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['uid' => $this->userIds[0], 'tag' => 'hit']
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
		 * Builds a query over the test users joined to subquery range t.
		 * @param string $subquery Subquery defining t, exporting t.id and t.tag
		 * @param string $retrieve Retrieve list
		 * @param string $condition Condition AND-ed with the user scope and the join
		 * @return string
		 */
		private function buildQuery(string $subquery, string $retrieve, string $condition): string {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			return "
				range of u is App\\Entities\\UserEntity
				range of t is ({$subquery})
				retrieve ({$retrieve})
				where (u.id = {$a} or u.id = {$b}) and u.id = t.id {$condition}
			";
		}

		/**
		 * Lists the subquery kinds, a pure database subquery and one over a JSON source (a temp table), with their row counts.
		 * @return array<string, array{string, int}>
		 */
		public static function subqueryKinds(): array {
			return [
				'database subquery' => ['range of x is App\\Entities\\UserEntity retrieve (id = x.id, tag = x.username)', 2],
				'json subquery'     => ['range of j is %JSON% retrieve (id = j.uid, tag = j.tag)', 1]
			];
		}

		/**
		 * Replaces the %JSON% placeholder with this test's JSON source.
		 * @param string $subquery
		 * @return string
		 */
		private function expandJson(string $subquery): string {
			return str_replace('%JSON%', "json_source('" . addslashes($this->jsonPath) . "')", $subquery);
		}

		/**
		 * exists(t) that every result row must satisfy is accepted and keeps the same rows as the query without it.
		 * @param string $subquery
		 * @param int $expectedCount Rows the query returns with or without exists(t)
		 * @return void
		 */
		#[DataProvider('subqueryKinds')]
		public function testUnconditionalExistsOnSubqueryRange(string $subquery, int $expectedCount): void {
			$subquery = $this->expandJson($subquery);

			$without = self::em()->getAll($this->buildQuery($subquery, 'u.id, t.tag', ''));
			$with = self::em()->getAll($this->buildQuery($subquery, 'u.id, t.tag', 'and exists(t)'));

			$this->assertCount($expectedCount, $without);
			$this->assertEquals($without, $with);
		}

		/**
		 * Lists retrieve lists and conditions with exists(t) where a row may lack a match.
		 * @return array<string, array{string, string}>
		 */
		public static function conditionalExistsPositions(): array {
			return [
				'or in where'  => ['u.id', 'and (exists(t) or u.id = 0)'],
				'not in where' => ['u.id', 'and not exists(t)'],
				'projection'   => ['u.id, e = exists(t)', '']
			];
		}

		/**
		 * exists(t) where a row may lack a match is rejected with an error naming the subquery range.
		 * @param string $retrieve
		 * @param string $condition
		 * @return void
		 */
		#[DataProvider('conditionalExistsPositions')]
		public function testConditionalExistsOnSubqueryRangeIsRejected(string $retrieve, string $condition): void {
			$subquery = 'range of x is App\\Entities\\UserEntity retrieve (id = x.id, tag = x.username)';

			$this->expectException(QuelException::class);
			$this->expectExceptionMessage('exists(t) on a subquery range is only allowed in the where clause');

			self::em()->executeQuery($this->buildQuery($subquery, $retrieve, $condition));
		}
	}
