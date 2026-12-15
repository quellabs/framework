<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;

	/**
	 * is_empty() is true for a NULL value, so it keeps rows of a left-joined range without a match.
	 */
	class IsEmptyLeftJoinTest extends TestCase {

		/** @var int Id of the user inserted by the current test; it has no posts */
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
		 * Inserts a user without posts.
		 * @return void
		 */
		protected function setUp(): void {
			$username = 'iel_' . getmypid();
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
		 * is_empty() on a column of an unmatched left-joined range holds, so the row is kept.
		 * @return void
		 */
		public function testIsEmptyOnNullColumnKeepsUnmatchedRow(): void {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				range of p is App\\Entities\\PostEntity via u.id = p.userId
				retrieve (u.id)
				where u.id = {$this->userId} and is_empty(p.title)
			");

			$this->assertCount(1, $rows);
		}

		/**
		 * The negation doesn't hold for the unmatched row.
		 * @return void
		 */
		public function testNotIsEmptyOnNullColumnDropsUnmatchedRow(): void {
			$rows = self::em()->getAll("
				range of u is App\\Entities\\UserEntity
				range of p is App\\Entities\\PostEntity via u.id = p.userId
				retrieve (u.id)
				where u.id = {$this->userId} and not is_empty(p.title)
			");

			$this->assertCount(0, $rows);
		}
	}
