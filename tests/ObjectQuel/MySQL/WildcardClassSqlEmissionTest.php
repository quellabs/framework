<?php

	namespace Quellabs\ObjectQuel\Tests\MySQL;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Tests\Support\FakePlatformCapabilities;
	use Quellabs\ObjectQuel\Tests\Support\RetrieveSqlCompiler;

	/**
	 * MySQL emission for character class comparisons, which need REGEXP_LIKE (MySQL 8.0+).
	 */
	class WildcardClassSqlEmissionTest extends TestCase {

		/** Character class comparison used by every test */
		private const string CLASS_QUERY = "
			range of u is App\\Entities\\UserEntity
			retrieve (u.id)
			where u.username = 'x[0-2/]'
		";

		/**
		 * Compiles a retrieve query against a MySQL platform with or without REGEXP_LIKE.
		 * @param string $query ObjectQuel query
		 * @param bool $regexpLike Whether the platform reports REGEXP_LIKE support
		 * @return string
		 */
		private function compile(string $query, bool $regexpLike): string {
			$platform = new class('mysql', $regexpLike) extends FakePlatformCapabilities {

				/** Whether REGEXP_LIKE is reported as supported */
				private bool $regexpLike;

				/**
				 * Stores the database type and REGEXP_LIKE support.
				 * @param string $databaseType Database type
				 * @param bool $regexpLike Whether REGEXP_LIKE is supported
				 */
				public function __construct(string $databaseType, bool $regexpLike) {
					parent::__construct($databaseType);
					$this->regexpLike = $regexpLike;
				}

				/**
				 * Reports the configured REGEXP_LIKE support.
				 * @return bool
				 */
				public function supportsRegexpLike(): bool {
					return $this->regexpLike;
				}
			};

			return (new RetrieveSqlCompiler($GLOBALS['test_em'], $platform))->compile($query);
		}

		/**
		 * MySQL 8.0+ matches a class with an anchored REGEXP_LIKE.
		 * @return void
		 */
		public function testClassUsesRegexpLike(): void {
			$sql = $this->compile(self::CLASS_QUERY, true);

			self::assertStringContainsString("REGEXP_LIKE(`u`.`username`, '(?s)^x[012\\\\/]\\\\z')", $sql);
		}

		/**
		 * MySQL before 8.0 has no REGEXP_LIKE, and its REGEXP cannot express the pattern, so the query is rejected.
		 * @return void
		 */
		public function testClassIsRejectedWithoutRegexpLike(): void {
			$this->expectException(\RuntimeException::class);
			$this->expectExceptionMessage('Character classes in string patterns require MySQL 8.0 or later');

			$this->compile(self::CLASS_QUERY, false);
		}

		/**
		 * Wildcard-only patterns still compile to LIKE before MySQL 8.0.
		 * @return void
		 */
		public function testWildcardsStillUseLikeWithoutRegexpLike(): void {
			$sql = $this->compile("
				range of u is App\\Entities\\UserEntity
				retrieve (u.id)
				where u.username = 'x*'
			", false);

			self::assertStringContainsString("LIKE 'x%'", $sql);
		}
	}
