<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * concat() accepts bound parameters in the database on every backend.
	 */
	class ConcatParameterTest extends TestCase {

		/** @var int Id of the user inserted by the current test */
		private int $userId = 0;

		/** @var string Username of the user inserted by the current test */
		private string $username = '';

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
		 * Inserts a user to concatenate against.
		 * @return void
		 */
		protected function setUp(): void {
			$this->username = 'ccp_' . getmypid();
			$connection = self::em()->getConnection();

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
		}

		/**
		 * Removes the inserted user.
		 * @return void
		 */
		protected function tearDown(): void {
			self::em()->getConnection()->execute('DELETE FROM users WHERE id = :id', ['id' => $this->userId]);
		}

		/**
		 * Lists parameter values and their expected text form.
		 * @return array<string, array{string|int|float, string}>
		 */
		public static function parameterValues(): array {
			return [
				'string'  => ['abc', 'abc'],
				'integer' => [5, '5'],
				'float'   => [1.5, '1.5']
			];
		}

		/**
		 * A parameter inside a projected concat() is converted to text.
		 * @param string|int|float $value
		 * @param string $text
		 * @return void
		 */
		#[DataProvider('parameterValues')]
		public function testParameterInProjection(string|int|float $value, string $text): void {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (v = concat(u.username, '-', :x))
				where u.id = {$this->userId}
			", ['x' => $value]);

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);
			$this->assertSame("{$this->username}-{$text}", $rows[0]['v']);
		}

		/**
		 * A parameter inside a concat() condition filters rows.
		 * @return void
		 */
		public function testParameterInCondition(): void {
			$query = "
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where u.id = {$this->userId} and concat(:prefix, u.username) = :expected
			";

			$this->assertCount(1, self::em()->getAll($query, ['prefix' => 'p-', 'expected' => "p-{$this->username}"]));
			$this->assertCount(0, self::em()->getAll($query, ['prefix' => 'q-', 'expected' => "p-{$this->username}"]));
		}

		/**
		 * A NULL parameter makes concat() NULL.
		 * @return void
		 */
		public function testNullParameterYieldsNull(): void {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				retrieve (v = concat(u.username, :x))
				where u.id = {$this->userId}
			", ['x' => null]);

			$this->assertCount(1, $rows);
			$this->assertIsArray($rows[0]);
			$this->assertNull($rows[0]['v']);
		}
	}
