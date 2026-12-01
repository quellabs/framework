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
		 * Inserts two lower-case users and writes a two-row JSON fixture whose rows both link to the first user.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();

			$this->userIds[] = $this->insertUser("mscc_a_{$pid}");
			$this->userIds[] = $this->insertUser("mscc_b_{$pid}");

			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "mscc_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['uid' => $this->userIds[0], 'tag' => 'nomatch', 'flag' => 0, 'score' => 1.1, 'note' => str_repeat('x', 300)],
				['uid' => $this->userIds[0], 'tag' => 'flagset', 'flag' => 1, 'score' => 2, 'note' => 'short']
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
		 * Returns the JSON fixture path quoted for a json_source() call.
		 * @return string
		 */
		private function jsonSource(): string {
			return "json_source('" . addslashes($this->jsonPath) . "')";
		}

		/**
		 * Runs a query and returns its rows as a list.
		 * @param string $query
		 * @param array<string, mixed> $parameters
		 * @return array<int, array<string, mixed>>
		 */
		private function fetchRows(string $query, array $parameters = []): array {
			$result = self::em()->executeQuery($query, $parameters);

			$this->assertNotNull($result);

			$rows = [];

			foreach ($result as $row) {
				$rows[] = $row;
			}

			return $rows;
		}

		/**
		 * Runs a query over the test users combined with the JSON fixture.
		 * @param string $condition Quel condition AND-ed with the user scope
		 * @param array<string, mixed> $parameters
		 * @return array<int, array<string, mixed>>
		 */
		private function runMixedQuery(string $condition, array $parameters = []): array {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			return $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				range of j is {$this->jsonSource()}
				retrieve (u.id, j.tag)
				where (u.id = {$a} or u.id = {$b}) and {$condition}
			", $parameters);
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
		 * Lists conditions that link users to JSON rows, with the number of pairs they must keep.
		 * @return array<string, array{string, int}>
		 */
		public static function joinedConditions(): array {
			return [
				'left join'                          => ['u.id = j.uid', 2],
				'left join and false constant'       => ['u.id = j.uid and 1 = 2', 0],
				'left join and true constant'        => ['u.id = j.uid and 2 = 2', 2],
				'left join and json or false const'  => ['u.id = j.uid and (j.flag = 1 or 1 = 2)', 1],
				'inner join'                         => ['u.id = j.uid and j.flag = 1', 1],
				'inner join and false constant'      => ['u.id = j.uid and j.flag = 1 and 1 = 2', 0],
				'inner join and true constant'       => ['u.id = j.uid and j.flag = 1 and 2 = 2', 1]
			];
		}

		/**
		 * A constant condition filters a mixed query whose ranges are linked by a join condition.
		 * @param string $condition
		 * @param int $expectedCount
		 * @return void
		 */
		#[DataProvider('joinedConditions')]
		public function testConstantConditionInJoinedMixedQuery(string $condition, int $expectedCount): void {
			$rows = $this->runMixedQuery($condition);

			$this->assertCount($expectedCount, $rows);
		}

		/**
		 * Lists parameter-only conditions with their parameters and whether they hold.
		 * @return array<string, array{string, array<string, mixed>, bool}>
		 */
		public static function parameterConditions(): array {
			return [
				'integer parameter equal'     => [':x = 1', ['x' => 1], true],
				'integer parameter unequal'   => [':x = 2', ['x' => 1], false],
				'float parameter equal'       => [':x = 1.5', ['x' => 1.5], true],
				'float parameter unequal'     => [':x = 2.5', ['x' => 1.5], false],
				'string parameter equal'      => [':x = "abc"', ['x' => 'abc'], true],
				'string parameter unequal'    => [':x = "abd"', ['x' => 'abc'], false]
			];
		}

		/**
		 * A condition on parameters only filters a database-only query.
		 * @param string $condition
		 * @param array<string, mixed> $parameters
		 * @param bool $holds
		 * @return void
		 */
		#[DataProvider('parameterConditions')]
		public function testParameterConditionInDatabaseOnlyQuery(string $condition, array $parameters, bool $holds): void {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where (u.id = {$a} or u.id = {$b}) and {$condition}
			", $parameters);

			$this->assertCount($holds ? 2 : 0, $rows);
		}

		/**
		 * A condition on parameters only filters a mixed query.
		 * @param string $condition
		 * @param array<string, mixed> $parameters
		 * @param bool $holds
		 * @return void
		 */
		#[DataProvider('parameterConditions')]
		public function testParameterConditionInMixedQuery(string $condition, array $parameters, bool $holds): void {
			$rows = $this->runMixedQuery($condition, $parameters);

			$this->assertCount($holds ? 4 : 0, $rows);
		}

		/**
		 * A condition on parameters only filters a JSON-only query.
		 * @param string $condition
		 * @param array<string, mixed> $parameters
		 * @param bool $holds
		 * @return void
		 */
		#[DataProvider('parameterConditions')]
		public function testParameterConditionInJsonOnlyQuery(string $condition, array $parameters, bool $holds): void {
			$rows = $this->fetchRows("
				range of j is {$this->jsonSource()}
				retrieve (j.tag)
				where {$condition}
			", $parameters);

			$this->assertCount($holds ? 2 : 0, $rows);
		}

		/**
		 * Lists inner and outer conditions for a subquery range over the JSON source, with the pairs they must keep.
		 * @return array<string, array{string, string, int}>
		 */
		public static function tempTableConditions(): array {
			return [
				'no constant'                  => ['', 'and u.id = t.uid', 2],
				'false constant inside'        => ['where 1 = 2', 'and u.id = t.uid', 0],
				'true constant inside'         => ['where 2 = 2', 'and u.id = t.uid', 2],
				'json or false inside'         => ['where j.flag = 1 or 1 = 2', 'and u.id = t.uid', 1],
				'false constant outside'       => ['', 'and u.id = t.uid and 1 = 2', 0],
				'true constant outside'        => ['', 'and u.id = t.uid and 2 = 2', 2]
			];
		}

		/**
		 * A constant condition filters inside and outside a subquery range that is materialized as a temp table.
		 * @param string $innerWhere Where clause of the subquery over the JSON source
		 * @param string $outerCondition Extra outer condition AND-ed with the user scope
		 * @param int $expectedCount
		 * @return void
		 */
		#[DataProvider('tempTableConditions')]
		public function testConstantConditionWithTempTableRange(string $innerWhere, string $outerCondition, int $expectedCount): void {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				range of t is (
					range of j is {$this->jsonSource()}
					retrieve (j.uid, j.tag, j.flag)
					{$innerWhere}
				)
				retrieve (u.id, t.tag)
				where (u.id = {$a} or u.id = {$b}) {$outerCondition}
			");

			$this->assertCount($expectedCount, $rows);
		}

		/**
		 * Temp-table JSON columns are typed by their values: integer ids link, numbers compare at double precision, long strings fit.
		 * @return void
		 */
		public function testTempTableColumnsFromJsonAreTypedByTheirValues(): void {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				range of t is (
					range of j is {$this->jsonSource()}
					retrieve (j.uid, j.score, j.note)
				)
				retrieve (u.id, t.note)
				where (u.id = {$a} or u.id = {$b}) and u.id = t.uid and t.score = 1.1
			");

			$this->assertCount(1, $rows);
			$this->assertSame($a, (int)$rows[0]['u.id']);
			$this->assertSame(str_repeat('x', 300), $rows[0]['t.note']);
		}

		/**
		 * Lists queries projecting nothing from the database range (none reference it), with the JSON rows each user pairs with.
		 * @return array<string, array{string, int}>
		 */
		public static function unprojectedDatabaseRangeQueries(): array {
			return [
				'no condition'          => ['retrieve (j.tag)', 2],
				'true constant'         => ['retrieve (j.tag) where 1 = 1', 2],
				'false constant'        => ['retrieve (j.tag) where 1 = 2', 0],
				'json condition'        => ['retrieve (j.tag) where j.flag = 1', 1]
			];
		}

		/**
		 * A database range that contributes rows but no projected values still multiplies the JSON rows by its row count.
		 * @param string $retrieve Retrieve clause, optionally with a where clause
		 * @param int $jsonRowsPerUser
		 * @return void
		 */
		#[DataProvider('unprojectedDatabaseRangeQueries')]
		public function testUnprojectedDatabaseRangeKeepsItsRowCount(string $retrieve, int $jsonRowsPerUser): void {
			$userCount = (int)self::em()->getConnection()->execute('SELECT COUNT(*) AS c FROM users')->fetch('assoc')['c'];

			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				range of j is {$this->jsonSource()}
				{$retrieve}
			");

			$this->assertCount($userCount * $jsonRowsPerUser, $rows);

			foreach ($rows as $row) {
				$this->assertSame(['j.tag'], array_keys($row));
			}
		}

		/**
		 * A unique retrieve over an unprojected database range returns each JSON value once.
		 * @return void
		 */
		public function testUniqueRetrieveOverUnprojectedDatabaseRange(): void {
			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				range of j is {$this->jsonSource()}
				retrieve unique (j.tag)
			");

			$tags = array_column($rows, 'j.tag');
			sort($tags);

			$this->assertSame(['flagset', 'nomatch'], $tags);
		}

		/**
		 * Lists constant conditions, with parameters, whose value may differ between SQL and PHP.
		 * @return array<string, array{string, array<string, mixed>}>
		 */
		public static function crossStageConstants(): array {
			return [
				'false constant'                          => ['1 = 2', []],
				'true constant'                           => ['2 = 2', []],
				'string comparison with case difference'  => ['"abc" = "ABC"', []],
				'division of integer literals'            => ['7 / 2 = 3', []],
				'parameter comparison'                    => [':x = 1', ['x' => 1]],
				'json parameter alongside'                => [':x = 2', ['x' => 1, 'f' => 1]]
			];
		}

		/**
		 * Returns whether the database considers a constant condition true, by filtering the two test users with it.
		 * @param string $condition
		 * @param array<string, mixed> $parameters
		 * @return bool
		 */
		private function databaseConsidersTrue(string $condition, array $parameters): bool {
			$a = $this->userIds[0];
			$b = $this->userIds[1];

			$rows = $this->fetchRows("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where (u.id = {$a} or u.id = {$b}) and {$condition}
			", array_diff_key($parameters, ['f' => true]));

			return count($rows) === 2;
		}

		/**
		 * A constant inside an OR spanning the database and JSON is decided by SQL, matching a database-only query.
		 * @param string $constant
		 * @param array<string, mixed> $parameters
		 * @return void
		 */
		#[DataProvider('crossStageConstants')]
		public function testConstantInCrossStageOrFollowsDatabaseSemantics(string $constant, array $parameters): void {
			$jsonCondition = isset($parameters['f']) ? 'j.flag = :f' : 'j.flag = 1';
			$rows = $this->runMixedQuery($this->expandPlaceholders("(u.id = %A% or {$jsonCondition} or {$constant})"), $parameters);

			// Without the constant, the OR keeps the first user's two pairs plus the second user's flagged pair
			$this->assertCount($this->databaseConsidersTrue($constant, $parameters) ? 4 : 3, $rows);
		}

		/**
		 * A parameter used only by the JSON stage isn't bound to the database stage's SQL, which doesn't contain it.
		 * @return void
		 */
		public function testParameterUsedOnlyByJsonStage(): void {
			$rows = $this->runMixedQuery('j.flag = :f', ['f' => 1]);

			$this->assertCount(2, $rows);
		}

		/**
		 * Lists cross-stage conditions around a constant SQL evaluates to NULL, with the pairs they must keep.
		 * @return array<string, array{string, int}>
		 */
		public static function unknownConstantConditions(): array {
			return [
				'unknown in or'               => ['(j.flag = 1 or null = 1)', 2],
				'not around unknown in or'    => ['not (j.flag = 1 or null = 1)', 0],
				'not around unknown in and'   => ['not (j.flag = 0 and null = 1)', 2]
			];
		}

		/**
		 * A constant that SQL evaluates to NULL stays unknown in memory: NOT around it doesn't turn it into true.
		 * @param string $condition
		 * @param int $expectedCount
		 * @return void
		 */
		#[DataProvider('unknownConstantConditions')]
		public function testUnknownConstantInCrossStageConditionStaysUnknown(string $condition, int $expectedCount): void {
			$rows = $this->runMixedQuery($condition);

			$this->assertCount($expectedCount, $rows);
		}

		/**
		 * A constant under NOT inside a cross-stage condition is decided by SQL too.
		 * @return void
		 */
		public function testConstantUnderNotInCrossStageCondition(): void {
			$rows = $this->runMixedQuery($this->expandPlaceholders('not (u.id = %A% and (j.flag = 1 or 1 = 2))'));

			// Only the first user's flagged pair is excluded
			$this->assertCount(3, $rows);
		}
	}
