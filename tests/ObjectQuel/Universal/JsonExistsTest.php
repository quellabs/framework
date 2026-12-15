<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Execution\Helpers\ConditionEvaluator;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstExists;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstIdentifier;

	/**
	 * exists() on a JSON-source range: supported where every result row must satisfy it, rejected elsewhere.
	 */
	class JsonExistsTest extends TestCase {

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
		 * Writes a two-row JSON fixture.
		 * @return void
		 */
		protected function setUp(): void {
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jex_test_' . getmypid() . '.json';

			file_put_contents($this->jsonPath, json_encode([
				['tag' => 'a'],
				['tag' => 'b']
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
		 * Runs a retrieve over range j and returns the j.tag values, ascending.
		 * @param string $retrieve Retrieve statement over range j
		 * @return string[]
		 */
		private function fetchTags(string $retrieve): array {
			$result = self::em()->executeQuery("range of j is {$this->jsonSource()} {$retrieve}");

			$this->assertNotNull($result);

			$tags = [];

			foreach ($result as $row) {
				$tag = $row['j.tag'];

				$this->assertIsString($tag);

				$tags[] = $tag;
			}

			sort($tags);

			return $tags;
		}

		/**
		 * Lists JSON-only queries where every result row must satisfy exists(j), with the tags they return.
		 * @return array<string, array{string, string[]}>
		 */
		public static function supportedExistsQueries(): array {
			return [
				'alone'      => ['retrieve (j.tag) where exists(j)', ['a', 'b']],
				'and-ed'     => ['retrieve (j.tag) where j.tag = "a" and exists(j)', ['a']],
				'nested and' => ['retrieve (j.tag) where (exists(j) and j.tag = "b") and 1 = 1', ['b']]
			];
		}

		/**
		 * exists(j) that every result row must satisfy runs without error; each JSON row exists.
		 * @param string $retrieve
		 * @param string[] $expectedTags
		 * @return void
		 */
		#[DataProvider('supportedExistsQueries')]
		public function testUnconditionalExistsOnJsonRange(string $retrieve, array $expectedTags): void {
			$this->assertSame($expectedTags, $this->fetchTags($retrieve));
		}

		/**
		 * exists(j) in a query joining a database range makes the in-memory JSON join an inner join.
		 * @return void
		 */
		public function testExistsMakesJsonJoinInner(): void {
			$userId = $this->insertUser('jex_' . getmypid());

			file_put_contents($this->jsonPath, json_encode([
				['uid' => $userId, 'tag' => 'hit']
			]));

			$query = "
				range of u is App\\Entities\\UserEntity
				range of j is {$this->jsonSource()}
				retrieve (u.id, j.tag)
				where u.id = {$userId} and u.id = j.uid and exists(j)
			";

			$decisions = array_map(fn($note) => $note->decision . ': ' . $note->reason, self::em()->explainQuery($query)->getNotes());

			$this->assertContains("EXISTS_TO_INNER: Range 'j' used in EXISTS; converted to INNER JOIN", $decisions);
			$this->assertContains("JSON_JOIN_TYPE: Non database range 'j' uses inner join: exists() on JSON range requires a match", $decisions);

			$rows = self::em()->getAll($query);

			$this->assertCount(1, $rows);
			$this->assertSame('hit', $rows[0]['j.tag']);
		}

		/**
		 * Lists queries over a JSON source with exists(j) where a row may lack a match.
		 * @return array<string, array{string}>
		 */
		public static function unsupportedExistsQueries(): array {
			return [
				'or in where'      => ['retrieve (j.tag) where j.tag = "zzz" or exists(j)'],
				'not in where'     => ['retrieve (j.tag) where not exists(j)'],
				'projection'       => ['retrieve (j.tag, e = exists(j))'],
				'aggregate filter' => ['retrieve (n = count(j.tag where exists(j)))']
			];
		}

		/**
		 * exists(j) where a row may lack a match is rejected before the query runs.
		 * @param string $retrieve
		 * @return void
		 */
		#[DataProvider('unsupportedExistsQueries')]
		public function testConditionalExistsOnJsonRangeIsRejected(string $retrieve): void {
			$this->expectException(QuelException::class);
			$this->expectExceptionMessage('exists(j) on a JSON source range is only allowed in the where clause');

			self::em()->executeQuery("range of j is {$this->jsonSource()} {$retrieve}");
		}

		/**
		 * The in-memory evaluator throws for an exists() that reaches it.
		 * @return void
		 */
		public function testEvaluatorThrowsForExists(): void {
			$this->expectException(QuelException::class);
			$this->expectExceptionMessage('exists() is not allowed on non-database ranges');

			ConditionEvaluator::evaluate(new AstExists(new AstIdentifier('j')), [], []);
		}
	}
