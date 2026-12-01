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
		 * MySQL's regex functions reject binary strings, so a class pattern on a binary or blob column is rejected at compile time.
		 * @return void
		 */
		public function testClassOnBinaryOrBlobColumnIsRejected(): void {
			foreach (['code', 'payload'] as $column) {
				try {
					$this->compile("
						range of b is Quellabs\\ObjectQuel\\Tests\\Fixtures\\RelationshipEntities\\RelBinaryValueEntity
						retrieve (b.id)
						where b.{$column} = 'A[0-9]*'
					", true);

					self::fail("Expected a class pattern on binary column '{$column}' to be rejected");
				} catch (\RuntimeException $e) {
					self::assertStringContainsString('not supported on MySQL binary or blob columns', $e->getMessage());
				}
			}
		}

		/**
		 * Binary columns keep LIKE for wildcard-only patterns, and string columns of the same entity keep REGEXP_LIKE for classes.
		 * @return void
		 */
		public function testBinaryRejectionIsLimitedToClassPatternsOnBinaryColumns(): void {
			$wildcardSql = $this->compile("
				range of b is Quellabs\\ObjectQuel\\Tests\\Fixtures\\RelationshipEntities\\RelBinaryValueEntity
				retrieve (b.id)
				where b.code = 'A*'
			", true);

			$classSql = $this->compile("
				range of b is Quellabs\\ObjectQuel\\Tests\\Fixtures\\RelationshipEntities\\RelBinaryValueEntity
				retrieve (b.id)
				where b.label = 'A[0-9]*'
			", true);

			self::assertStringContainsString("LIKE 'A%'", $wildcardSql);
			self::assertStringContainsString('REGEXP_LIKE(`b`.`label`', $classSql);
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
