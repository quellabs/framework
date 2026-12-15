<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * In-memory comparisons and arithmetic follow MySQL with its default case-insensitive collation.
	 */
	class InMemoryComparisonSemanticsTest extends TestCase {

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
		 * Writes a JSON fixture with one row of mixed-type fields.
		 * @return void
		 */
		protected function setUp(): void {
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'imcs_test_' . getmypid() . '.json';

			file_put_contents($this->jsonPath, json_encode([
				['code' => '01', 'num' => 1, 'name' => 'abc', 'mixed' => '12abc', 'flag' => true]
			]));
		}

		/**
		 * Removes the JSON fixture.
		 * @return void
		 */
		protected function tearDown(): void {
			@unlink($this->jsonPath);
		}

		/**
		 * Lists conditions on the fixture row and whether they hold.
		 * @return array<string, array{string, bool}>
		 */
		public static function conditions(): array {
			return [
				'numeric strings compare as text'    => ['j.code = "1"', false],
				'number against string is numeric'   => ['j.num = "01"', true],
				'string equality ignores case'       => ['j.name = "ABC"', true],
				'string inequality ignores case'     => ['j.name <> "ABC"', false],
				'string ordering ignores case'       => ['j.name < "B"', true],
				'IN ignores case'                    => ['j.name in ("x", "ABC")', true],
				'numeric strings in IN compare text' => ['j.code in ("1", "2")', false],
				'leading number in arithmetic'       => ['j.mixed + 1 = 13', true],
				'boolean in arithmetic'              => ['j.flag + 1 = 2', true],
				'integer division is fractional'     => ['j.num / 2 = 0.5', true],
				'division by zero is unknown'        => ['not (j.num / 0 = 1)', false]
			];
		}

		/**
		 * A condition on a JSON source is evaluated with MySQL comparison and arithmetic rules.
		 * @param string $condition
		 * @param bool $holds
		 * @return void
		 */
		#[DataProvider('conditions')]
		public function testConditionFollowsMysql(string $condition, bool $holds): void {
			$source = "json_source('" . addslashes($this->jsonPath) . "')";

			$rows = self::em()->getAll("
				range of j is {$source}
				retrieve (j.name)
				where {$condition}
			");

			$this->assertCount($holds ? 1 : 0, $rows);
		}
	}
