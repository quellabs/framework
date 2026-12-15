<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * Regular expression matching and the regexp-based type checks give the same result on every backend.
	 */
	class RegexpMatchTest extends TestCase {

		/** @var int Id of the user inserted by the current test */
		private int $userId = 0;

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
		 * Inserts a user named rxp_<pid>_abc with a numeric password.
		 * @return void
		 */
		protected function setUp(): void {
			$username = 'rxp_' . getmypid() . '_abc';
			$connection = self::em()->getConnection();

			$connection->execute(
				'INSERT INTO users (username, password, banned) VALUES (:username, :password, :banned)',
				['username' => $username, 'password' => '12.5', 'banned' => false]
			);

			$statement = $connection->execute('SELECT id FROM users WHERE username = :username', ['username' => $username]);

			if ($statement === null) {
				throw new \RuntimeException("Could not read back user {$username}");
			}

			$row = $statement->fetch('assoc');

			$this->assertIsArray($row);
			$this->assertIsNumeric($row['id']);

			$this->userId = (int)$row['id'];
		}

		/**
		 * Removes the inserted user.
		 * @return void
		 */
		protected function tearDown(): void {
			self::em()->getConnection()->execute('DELETE FROM users WHERE id = :id', ['id' => $this->userId]);
		}

		/**
		 * Lists conditions on the inserted user and whether they hold.
		 * @return array<string, array{string, bool}>
		 */
		public static function conditions(): array {
			return [
				'pattern matches'           => ['u.username = /^rxp_[0-9]+_abc$/', true],
				'pattern does not match'    => ['u.username = /^abc/', false],
				'negated pattern'           => ['u.username <> /^abc/', true],
				'is_numeric on number text' => ['is_numeric(u.password)', true],
				'is_float on number text'   => ['is_float(u.password)', true],
				'is_integer on number text' => ['is_integer(u.password)', false],
				'is_numeric on name'        => ['is_numeric(u.username)', false]
			];
		}

		/**
		 * A regexp condition filters rows in the database.
		 * @param string $condition
		 * @param bool $holds
		 * @return void
		 */
		#[DataProvider('conditions')]
		public function testRegexpCondition(string $condition, bool $holds): void {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where u.id = {$this->userId} and {$condition}
			");

			$this->assertCount($holds ? 1 : 0, $rows);
		}
	}
