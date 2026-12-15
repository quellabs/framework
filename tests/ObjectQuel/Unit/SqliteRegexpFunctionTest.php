<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use Cake\Database\Exception\DatabaseException;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\DatabaseAdapter\SqliteRegexpFunction;

	/**
	 * The REGEXP implementation registered on SQLite follows MySQL semantics.
	 */
	class SqliteRegexpFunctionTest extends TestCase {

		/**
		 * A match returns 1 and a miss returns 0.
		 * @return void
		 */
		public function testReturnsOneOrZero(): void {
			$this->assertSame(1, SqliteRegexpFunction::match('^ab', 'abc'));
			$this->assertSame(0, SqliteRegexpFunction::match('^bc', 'abc'));
		}

		/**
		 * Matching ignores case, as with MySQL's default collation.
		 * @return void
		 */
		public function testIsCaseInsensitive(): void {
			$this->assertSame(1, SqliteRegexpFunction::match('^ABC$', 'abc'));
		}

		/**
		 * A NULL value or pattern yields NULL.
		 * @return void
		 */
		public function testNullOperandYieldsNull(): void {
			$this->assertNull(SqliteRegexpFunction::match('a', null));
			$this->assertNull(SqliteRegexpFunction::match(null, 'a'));
		}

		/**
		 * Numbers are matched as their string form.
		 * @return void
		 */
		public function testNumberIsMatchedAsString(): void {
			$this->assertSame(1, SqliteRegexpFunction::match('^-?[0-9]+\.[0-9]+$', 12.5));
		}

		/**
		 * A slash needs no escaping, and multibyte text matches per character.
		 * @return void
		 */
		public function testSlashAndMultibyte(): void {
			$this->assertSame(1, SqliteRegexpFunction::match('^a/b$', 'a/b'));
			$this->assertSame(1, SqliteRegexpFunction::match('^É.$', 'éé'));
		}

		/**
		 * An invalid pattern raises an error, as MySQL does.
		 * @return void
		 */
		public function testInvalidPatternThrows(): void {
			$this->expectException(DatabaseException::class);
			SqliteRegexpFunction::match('(', 'abc');
		}
	}
