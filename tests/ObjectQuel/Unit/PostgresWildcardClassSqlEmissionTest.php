<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Tests\Support\FakePlatformCapabilities;
	use Quellabs\ObjectQuel\Tests\Support\RetrieveSqlCompiler;

	/**
	 * PostgreSQL emission for character class comparisons on binary columns.
	 */
	class PostgresWildcardClassSqlEmissionTest extends TestCase {

		/**
		 * Compiles a comparison on RelBinaryValueEntity for PostgreSQL.
		 * @param string $condition Quel where condition
		 * @return string
		 */
		private function compile(string $condition): string {
			$compiler = new RetrieveSqlCompiler($GLOBALS['test_em'], new FakePlatformCapabilities('pgsql'));

			return $compiler->compile("
				range of b is Quellabs\ObjectQuel\Tests\Fixtures\RelationshipEntities\RelBinaryValueEntity
				retrieve (b.id)
				where {$condition}
			");
		}

		/**
		 * Lists the binary and blob columns of the fixture entity.
		 * @return array<string, array{string}>
		 */
		public static function binaryColumns(): array {
			return [
				'binary' => ['code'],
				'blob'   => ['payload']
			];
		}

		/**
		 * PostgreSQL has no ~ operator for bytea, so a class pattern on a binary or blob column is rejected at compile time.
		 * @param string $column Column name
		 * @return void
		 */
		#[DataProvider('binaryColumns')]
		public function testClassOnBinaryOrBlobColumnIsRejected(string $column): void {
			$this->expectException(\RuntimeException::class);
			$this->expectExceptionMessage('not supported on PostgreSQL binary or blob columns');

			$this->compile("b.{$column} = 'A[0-9]*'");
		}

		/**
		 * Wildcards on binary columns and classes on string columns still compile.
		 * @return void
		 */
		public function testRejectionIsLimitedToClassPatternsOnBinaryColumns(): void {
			self::assertStringContainsString("LIKE 'A%'", $this->compile("b.code = 'A*'"));
			self::assertStringContainsString("~ '^A[0123456789].*$'", $this->compile("b.label = 'A[0-9]*'"));
		}
	}
