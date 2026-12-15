<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * A search() over several fields treats them as one document, in SQL (LIKE chain) and in memory.
	 */
	class SearchAcrossFieldsTest extends TestCase {

		/** @var int Id of the user inserted by the current test; it has no posts */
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
		 * Inserts a user whose username holds 'alpha' and password holds 'beta', and a JSON fixture alike.
		 * @return void
		 */
		protected function setUp(): void {
			$pid = getmypid();
			$username = "saf_{$pid}_alpha";
			$connection = self::em()->getConnection();

			$connection->execute(
				'INSERT INTO users (username, password, banned) VALUES (:username, :password, :banned)',
				['username' => $username, 'password' => 'beta', 'banned' => false]
			);

			$statement = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $username]);

			if ($statement === null) {
				throw new \RuntimeException("Could not read back user {$username}");
			}

			$row = $statement->fetch('assoc');

			$this->assertIsArray($row);
			$this->assertIsNumeric($row['id']);

			$this->userId = (int)$row['id'];
			$this->jsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "saf_test_{$pid}.json";

			file_put_contents($this->jsonPath, json_encode([
				['title' => 'alpha', 'body' => 'beta']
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
		 * Lists search strings and whether they match a document holding 'alpha' in one field and 'beta' in the other.
		 * @return array<string, array{string, bool}>
		 */
		public static function searches(): array {
			return [
				'required terms in different fields' => ['+alpha +beta', true],
				'required term missing'              => ['+alpha +gamma', false],
				'excluded term in other field'       => ['alpha -beta', false],
				'excluded term absent'               => ['alpha -gamma', true],
				'optional term in second field'      => ['gamma beta', true],
				'no optional term present'           => ['gamma delta', false]
			];
		}

		/**
		 * A LIKE-chain search() over two columns treats them as one document.
		 * @param string $terms
		 * @param bool $matches
		 * @return void
		 */
		#[DataProvider('searches')]
		public function testDatabaseSearchTreatsFieldsAsOneDocument(string $terms, bool $matches): void {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where u.id = {$this->userId} and search(u.username, u.password, \"{$terms}\")
			");

			$this->assertCount($matches ? 1 : 0, $rows);
		}

		/**
		 * An in-memory search() over two fields gives the same result as the database.
		 * @param string $terms
		 * @param bool $matches
		 * @return void
		 */
		#[DataProvider('searches')]
		public function testInMemorySearchTreatsFieldsAsOneDocument(string $terms, bool $matches): void {
			$source = "json_source('" . addslashes($this->jsonPath) . "')";

			$rows = self::em()->getAll("
				range of j is {$source}
				retrieve (j.title)
				where search(j.title, j.body, \"{$terms}\")
			");

			$this->assertCount($matches ? 1 : 0, $rows);
		}

		/**
		 * A NULL field contains no excluded term, so it doesn't stop the row from matching.
		 * @return void
		 */
		public function testNullFieldDoesNotBlockExcludedTerm(): void {
			file_put_contents($this->jsonPath, json_encode([
				['title' => 'alpha', 'body' => null]
			]));

			$source = "json_source('" . addslashes($this->jsonPath) . "')";

			$rows = self::em()->getAll("
				range of j is {$source}
				retrieve (j.title)
				where search(j.title, j.body, \"alpha -gamma\")
			");

			$this->assertCount(1, $rows);
		}
	}
