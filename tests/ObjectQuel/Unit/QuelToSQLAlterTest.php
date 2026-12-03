<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstAlterTable;
	use Quellabs\ObjectQuel\ObjectQuel\Lexer;
	use Quellabs\ObjectQuel\ObjectQuel\Parser;
	use Quellabs\ObjectQuel\ObjectQuel\ParserException;
	use Quellabs\ObjectQuel\ObjectQuel\QuelToSQL\QuelToSQLAlter;
	use Quellabs\ObjectQuel\Tests\Support\FakePlatformCapabilities;

	/**
	 * Dialect-level coverage for `alter Name (op {, op})`'s column and
	 * primary-key sub-operations (see objectquel-alter-table-design.md).
	 * Index sub-operations (`add index`/`drop index`) are sugar over
	 * AstCreateIndex/AstDestroyIndex and are covered instead by
	 * AlterTableExecutorTest, which is where the assembly happens — see
	 * QuelToSQLAlter's class docblock.
	 */
	class QuelToSQLAlterTest extends TestCase {

		private function parse(string $query): AstAlterTable {
			$ast = (new Parser(new Lexer($query), $GLOBALS['test_em']->getEntityStore()))->parse();
			self::assertInstanceOf(AstAlterTable::class, $ast);
			return $ast;
		}

		private function compile(AstAlterTable $ast, string $dialect, array $existingPk = [], ?string $existingPkName = null): array {
			return (new QuelToSQLAlter(new FakePlatformCapabilities($dialect)))->convertToSQL($ast, $existingPk, $existingPkName);
		}

		public function testAddColumnAcrossDialects(): void {
			$ast = $this->parse('alter Posts (add view_count = integer)');

			self::assertSame(['ALTER TABLE `Posts` ADD COLUMN `view_count` INT NOT NULL'], $this->compile($ast, 'mysql'));
			self::assertSame(['ALTER TABLE "Posts" ADD COLUMN "view_count" INTEGER NOT NULL'], $this->compile($ast, 'pgsql'));
			self::assertSame(['ALTER TABLE `Posts` ADD COLUMN `view_count` INTEGER NOT NULL'], $this->compile($ast, 'sqlite'));
			self::assertSame(['ALTER TABLE [Posts] ADD [view_count] INT NOT NULL'], $this->compile($ast, 'sqlsrv'));
		}

		/**
		 * MySQL/MariaDB and PostgreSQL share identical
		 * ADD COLUMN...DEFAULT / ALTER COLUMN...DROP DEFAULT syntax.
		 */
		public function testAddColumnWithBackfillOnMysqlAndPostgres(): void {
			$ast = $this->parse("alter Posts (add status = string(20) backfill 'pending')");

			self::assertSame(
				[
					"ALTER TABLE `Posts` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'pending'",
					'ALTER TABLE `Posts` ALTER COLUMN `status` DROP DEFAULT',
				],
				$this->compile($ast, 'mysql')
			);
			self::assertSame(
				[
					"ALTER TABLE \"Posts\" ADD COLUMN \"status\" VARCHAR(20) NOT NULL DEFAULT 'pending'",
					'ALTER TABLE "Posts" ALTER COLUMN "status" DROP DEFAULT',
				],
				$this->compile($ast, 'pgsql')
			);
		}

		/**
		 * SQL Server's `ADD ... DEFAULT` creates a named default-constraint
		 * object, so the cleanup step drops it by its derived name instead
		 * of targeting the column directly.
		 */
		public function testAddColumnWithBackfillOnSqlServer(): void {
			$ast = $this->parse("alter Posts (add status = string(20) backfill 'pending')");

			self::assertSame(
				[
					"ALTER TABLE [Posts] ADD [status] VARCHAR(20) NOT NULL CONSTRAINT [df_Posts_status] DEFAULT 'pending'",
					'ALTER TABLE [Posts] DROP CONSTRAINT [df_Posts_status]',
				],
				$this->compile($ast, 'sqlsrv')
			);
		}

		/**
		 * SQLite carve-out: one statement, full stop — no ALTER COLUMN of
		 * any kind exists to drop the default afterward, so it's left in
		 * place (see objectquel-migrations-implementation-plan.md, 0.2).
		 */
		public function testAddColumnWithBackfillOnSqliteLeavesTheDefaultInPlace(): void {
			$ast = $this->parse("alter Posts (add status = string(20) backfill 'pending')");

			self::assertSame(
				["ALTER TABLE `Posts` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'pending'"],
				$this->compile($ast, 'sqlite')
			);
		}

		/**
		 * A single-quote inside the backfill literal round-trips through
		 * Quel's own string-literal escaping (parse) and back out through
		 * SQL string-literal escaping (render) intact.
		 */
		public function testBackfillValueContainingASingleQuoteIsEscapedOnRender(): void {
			$ast = $this->parse("alter Posts (add name = string(50) backfill 'O\\'Brien')");

			self::assertSame(
				[
					"ALTER TABLE `Posts` ADD COLUMN `name` VARCHAR(50) NOT NULL DEFAULT 'O''Brien'",
					'ALTER TABLE `Posts` ALTER COLUMN `name` DROP DEFAULT',
				],
				$this->compile($ast, 'mysql')
			);
		}

		public function testAddIdentityColumnOnSqliteIsRejected(): void {
			$ast = $this->parse('alter Posts (add id = integer identity)');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'sqlite');
		}

		public function testDropColumnAcrossDialects(): void {
			$ast = $this->parse('alter Posts (drop legacy_flag)');

			self::assertSame(['ALTER TABLE `Posts` DROP COLUMN `legacy_flag`'], $this->compile($ast, 'mysql'));
			self::assertSame(['ALTER TABLE "Posts" DROP COLUMN "legacy_flag"'], $this->compile($ast, 'pgsql'));
			self::assertSame(['ALTER TABLE `Posts` DROP COLUMN `legacy_flag`'], $this->compile($ast, 'sqlite'));
			self::assertSame(['ALTER TABLE [Posts] DROP COLUMN [legacy_flag]'], $this->compile($ast, 'sqlsrv'));
		}

		public function testRenameColumnAcrossDialects(): void {
			$ast = $this->parse('alter Posts (rename old_name to new_name)');

			self::assertSame(['ALTER TABLE `Posts` RENAME COLUMN `old_name` TO `new_name`'], $this->compile($ast, 'mysql'));
			self::assertSame(['ALTER TABLE "Posts" RENAME COLUMN "old_name" TO "new_name"'], $this->compile($ast, 'pgsql'));
			self::assertSame(['ALTER TABLE `Posts` RENAME COLUMN `old_name` TO `new_name`'], $this->compile($ast, 'sqlite'));
			self::assertSame(["EXEC sp_rename N'Posts.old_name', N'new_name', N'COLUMN'"], $this->compile($ast, 'sqlsrv'));
		}

		public function testRetypeColumnOnMysql(): void {
			$ast = $this->parse('alter Posts (retype price = decimal(10,2))');

			self::assertSame(
				['ALTER TABLE `Posts` MODIFY COLUMN `price` DECIMAL(10,2) NOT NULL'],
				$this->compile($ast, 'mysql')
			);
		}

		public function testRetypeColumnOnPostgres(): void {
			$ast = $this->parse('alter Posts (retype price = decimal(10,2))');

			self::assertSame(
				[
					'ALTER TABLE "Posts" ALTER COLUMN "price" TYPE DECIMAL(10,2) USING "price"::DECIMAL(10,2)',
					'ALTER TABLE "Posts" ALTER COLUMN "price" SET NOT NULL',
					'ALTER TABLE "Posts" ALTER COLUMN "price" DROP IDENTITY IF EXISTS',
				],
				$this->compile($ast, 'pgsql')
			);
		}

		public function testRetypeColumnToNullableOnPostgresDropsNotNull(): void {
			$ast = $this->parse('alter Posts (retype price = decimal(10,2) nullable)');

			$statements = $this->compile($ast, 'pgsql');
			self::assertSame('ALTER TABLE "Posts" ALTER COLUMN "price" DROP NOT NULL', $statements[1]);
		}

		public function testRetypeColumnOnSqlServer(): void {
			$ast = $this->parse('alter Posts (retype price = decimal(10,2))');

			self::assertSame(
				['ALTER TABLE [Posts] ALTER COLUMN [price] DECIMAL(10,2) NOT NULL'],
				$this->compile($ast, 'sqlsrv')
			);
		}

		public function testRetypeToIdentityOnSqlServerIsRejected(): void {
			$ast = $this->parse('alter Posts (retype id = integer identity)');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'sqlsrv');
		}

		public function testRetypeOnSqliteIsRejected(): void {
			$ast = $this->parse('alter Posts (retype price = decimal(10,2))');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'sqlite');
		}

		public function testSetPrimaryKeyWithNoExistingKeyJustAdds(): void {
			$ast = $this->parse('alter Posts (primary key (id))');

			self::assertSame(['ALTER TABLE `Posts` ADD PRIMARY KEY (`id`)'], $this->compile($ast, 'mysql'));
		}

		public function testSetPrimaryKeyReplacesAnExistingOneOnMysql(): void {
			$ast = $this->parse('alter Posts (primary key (id))');

			self::assertSame(
				['ALTER TABLE `Posts` DROP PRIMARY KEY, ADD PRIMARY KEY (`id`)'],
				$this->compile($ast, 'mysql', ['old_id'])
			);
		}

		/**
		 * MySQL rejects an AUTO_INCREMENT column that is not a key after any statement, so the
		 * identity column and the key it becomes are added in one ALTER TABLE.
		 * @return void
		 */
		public function testAddingAnIdentityColumnAsTheNewPrimaryKeyIsOneStatementOnMysql(): void {
			$ast = $this->parse('alter Posts (add id = integer identity, add owner_id = integer, primary key (id))');

			self::assertSame(
				['ALTER TABLE `Posts` ADD COLUMN `id` INT NOT NULL AUTO_INCREMENT, ADD COLUMN `owner_id` INT NOT NULL, DROP PRIMARY KEY, ADD PRIMARY KEY (`id`)'],
				$this->compile($ast, 'mysql', ['year'])
			);
		}

		/**
		 * Moving the key off an identity column happens in the statement that drops that column.
		 * @return void
		 */
		public function testMovingTheKeyOffADroppedIdentityColumnIsOneStatementOnMysql(): void {
			$ast = $this->parse('alter Posts (primary key (year), drop id, drop owner_id)');

			self::assertSame(
				['ALTER TABLE `Posts` DROP PRIMARY KEY, ADD PRIMARY KEY (`year`), DROP COLUMN `id`, DROP COLUMN `owner_id`'],
				$this->compile($ast, 'mysql', ['id'])
			);
		}

		/**
		 * Retyping a column to identity and making it the key is one statement.
		 * @return void
		 */
		public function testRetypingAColumnToIdentityAsTheNewPrimaryKeyIsOneStatementOnMysql(): void {
			$ast = $this->parse('alter Posts (retype id = integer identity, primary key (id))');

			self::assertSame(
				['ALTER TABLE `Posts` MODIFY COLUMN `id` INT NOT NULL AUTO_INCREMENT, DROP PRIMARY KEY, ADD PRIMARY KEY (`id`)'],
				$this->compile($ast, 'mysql', ['year'])
			);
		}

		/**
		 * Renames and backfilled additions join the combined statement; the key names the renamed
		 * column, and the backfill's default is dropped right after the statement.
		 * @return void
		 */
		public function testRenamesAndBackfillsJoinThePrimaryKeyStatementOnMysql(): void {
			$ast = $this->parse("alter Posts (rename old_id to id, add status = string(10) backfill 'open', primary key (id))");

			self::assertSame(
				[
					"ALTER TABLE `Posts` RENAME COLUMN `old_id` TO `id`, ADD COLUMN `status` VARCHAR(10) NOT NULL DEFAULT 'open', ADD PRIMARY KEY (`id`)",
					'ALTER TABLE `Posts` ALTER COLUMN `status` DROP DEFAULT'
				],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * A rename between an identity column and its key stays in their statement.
		 * @return void
		 */
		public function testRenameBetweenAnIdentityColumnAndItsKeyIsOneStatementOnMysql(): void {
			$ast = $this->parse('alter Posts (add id = integer identity, rename old_name to new_name, primary key (id))');

			self::assertSame(
				['ALTER TABLE `Posts` ADD COLUMN `id` INT NOT NULL AUTO_INCREMENT, RENAME COLUMN `old_name` TO `new_name`, DROP PRIMARY KEY, ADD PRIMARY KEY (`id`)'],
				$this->compile($ast, 'mysql', ['year'])
			);
		}

		/**
		 * A backfilled add between an identity column and its key stays in their statement.
		 * @return void
		 */
		public function testBackfillBetweenAnIdentityColumnAndItsKeyIsOneStatementOnMysql(): void {
			$ast = $this->parse("alter Posts (add id = integer identity, add status = string(10) backfill 'open', primary key (id))");

			self::assertSame(
				[
					"ALTER TABLE `Posts` ADD COLUMN `id` INT NOT NULL AUTO_INCREMENT, ADD COLUMN `status` VARCHAR(10) NOT NULL DEFAULT 'open', DROP PRIMARY KEY, ADD PRIMARY KEY (`id`)",
					'ALTER TABLE `Posts` ALTER COLUMN `status` DROP DEFAULT'
				],
				$this->compile($ast, 'mysql', ['year'])
			);
		}

		/**
		 * A retype written before a rename of the same column still runs first.
		 * @return void
		 */
		public function testRetypeBeforeARenameKeepsDeclarationOrderOnMysql(): void {
			$ast = $this->parse('alter Posts (retype old_id = integer, rename old_id to id, primary key (id))');

			self::assertSame(
				[
					'ALTER TABLE `Posts` MODIFY COLUMN `old_id` INT NOT NULL',
					'ALTER TABLE `Posts` RENAME COLUMN `old_id` TO `id`, ADD PRIMARY KEY (`id`)'
				],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * A key written before a rename of its column stays in an earlier statement: within one
		 * statement MySQL would resolve the key against the new name.
		 * @return void
		 */
		public function testPrimaryKeyBeforeARenameKeepsDeclarationOrderOnMysql(): void {
			$ast = $this->parse('alter Posts (primary key (old_id), rename old_id to id)');

			self::assertSame(
				[
					'ALTER TABLE `Posts` ADD PRIMARY KEY (`old_id`)',
					'ALTER TABLE `Posts` RENAME COLUMN `old_id` TO `id`'
				],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * Dropping a column and adding it back with a backfill stays two steps, in order.
		 * @return void
		 */
		public function testDropThenBackfilledAddOfTheSameColumnKeepsDeclarationOrderOnMysql(): void {
			$ast = $this->parse("alter Posts (drop status, add status = string(10) backfill 'open', primary key (id))");

			self::assertSame(
				[
					'ALTER TABLE `Posts` DROP COLUMN `status`',
					"ALTER TABLE `Posts` ADD COLUMN `status` VARCHAR(10) NOT NULL DEFAULT 'open', ADD PRIMARY KEY (`id`)",
					'ALTER TABLE `Posts` ALTER COLUMN `status` DROP DEFAULT'
				],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * A second operation on a column already in the statement starts a new statement.
		 * @return void
		 */
		public function testSecondOperationOnTheSameColumnStartsANewStatementOnMysql(): void {
			$ast = $this->parse('alter Posts (add x = integer, retype X = string(20), primary key (id))');

			self::assertSame(
				[
					'ALTER TABLE `Posts` ADD COLUMN `x` INT NOT NULL',
					'ALTER TABLE `Posts` MODIFY COLUMN `X` VARCHAR(20) NOT NULL, ADD PRIMARY KEY (`id`)'
				],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * A second primary-key change starts a new statement.
		 * @return void
		 */
		public function testSecondPrimaryKeyChangeStartsANewStatementOnMysql(): void {
			$ast = $this->parse('alter Posts (primary key (a), primary key (b))');

			self::assertSame(
				[
					'ALTER TABLE `Posts` DROP PRIMARY KEY, ADD PRIMARY KEY (`a`)',
					'ALTER TABLE `Posts` DROP PRIMARY KEY, ADD PRIMARY KEY (`b`)'
				],
				$this->compile($ast, 'mysql', ['id'])
			);
		}

		/**
		 * Dropping a primary key the table lacks is rejected on the combined path too.
		 * @return void
		 */
		public function testDroppingAMissingPrimaryKeyIsRejectedInTheCombinedFormOnMysql(): void {
			$ast = $this->parse('alter Posts (add a = integer, drop primary key)');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'mysql');
		}

		/**
		 * PostgreSQL keeps one statement per operation.
		 * @return void
		 */
		public function testPrimaryKeyChangesStaySeparateStatementsOnPostgres(): void {
			$ast = $this->parse('alter Posts (add id = integer identity, primary key (id))');

			self::assertSame(
				[
					'ALTER TABLE "Posts" ADD COLUMN "id" INTEGER GENERATED BY DEFAULT AS IDENTITY',
					'ALTER TABLE "Posts" DROP CONSTRAINT "posts_pkey"',
					'ALTER TABLE "Posts" ADD PRIMARY KEY ("id")'
				],
				$this->compile($ast, 'pgsql', ['year'], 'posts_pkey')
			);
		}

		public function testSetPrimaryKeyReplacesAnExistingOneOnPostgresUsingResolvedConstraintName(): void {
			$ast = $this->parse('alter Posts (primary key (id))');

			self::assertSame(
				['ALTER TABLE "Posts" DROP CONSTRAINT "posts_pkey"', 'ALTER TABLE "Posts" ADD PRIMARY KEY ("id")'],
				$this->compile($ast, 'pgsql', ['old_id'], 'posts_pkey')
			);
		}

		public function testSetPrimaryKeyOnSqliteIsRejected(): void {
			$ast = $this->parse('alter Posts (primary key (id))');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'sqlite');
		}

		public function testDropPrimaryKeyOnMysql(): void {
			$ast = $this->parse('alter Posts (drop primary key)');

			self::assertSame(['ALTER TABLE `Posts` DROP PRIMARY KEY'], $this->compile($ast, 'mysql', ['id']));
		}

		public function testDropPrimaryKeyWithNoExistingKeyIsRejected(): void {
			$ast = $this->parse('alter Posts (drop primary key)');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'mysql');
		}

		public function testDropPrimaryKeyOnSqlServerNeedsAResolvedConstraintName(): void {
			$ast = $this->parse('alter Posts (drop primary key)');

			$this->expectException(QuelException::class);
			// Existing PK columns resolved, but no constraint name — an
			// inconsistency this compiler refuses to guess through.
			$this->compile($ast, 'sqlsrv', ['id'], null);
		}

		public function testMultipleColumnSubOperationsCompileInDeclarationOrder(): void {
			$ast = $this->parse('alter Posts (add a = integer nullable, drop b, rename c to d, retype e = integer nullable)');

			self::assertSame(
				[
					'ALTER TABLE `Posts` ADD COLUMN `a` INT',
					'ALTER TABLE `Posts` DROP COLUMN `b`',
					'ALTER TABLE `Posts` RENAME COLUMN `c` TO `d`',
					'ALTER TABLE `Posts` MODIFY COLUMN `e` INT',
				],
				$this->compile($ast, 'mysql')
			);
		}

		public function testIndexSubOperationsCompileToNothingHere(): void {
			// Index sub-operations are compiled by AlterTableExecutor
			// instead (see class docblock) — this compiler skips them.
			$ast = $this->parse('alter Posts (add index idx_a (a))');

			self::assertSame([], $this->compile($ast, 'mysql'));
		}

		public function testAddForeignKeyWithDefaultActionsAcrossDialects(): void {
			$ast = $this->parse('alter Posts (add foreign key (author_id) references Users (id))');

			self::assertSame(
				['ALTER TABLE `Posts` ADD CONSTRAINT `fk_Posts_author_id` FOREIGN KEY (`author_id`) REFERENCES `Users` (`id`) ON DELETE RESTRICT ON UPDATE NO ACTION'],
				$this->compile($ast, 'mysql')
			);
			self::assertSame(
				['ALTER TABLE "Posts" ADD CONSTRAINT "fk_Posts_author_id" FOREIGN KEY ("author_id") REFERENCES "Users" ("id") ON DELETE RESTRICT ON UPDATE NO ACTION'],
				$this->compile($ast, 'pgsql')
			);
			self::assertSame(
				// SQL Server's FOREIGN KEY clause has no RESTRICT keyword —
				// NO ACTION is the behavioral equivalent (see
				// ForeignKeyActionNormalizer).
				['ALTER TABLE [Posts] ADD CONSTRAINT [fk_Posts_author_id] FOREIGN KEY ([author_id]) REFERENCES [Users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION'],
				$this->compile($ast, 'sqlsrv')
			);
		}

		public function testAddForeignKeyWithExplicitActions(): void {
			$ast = $this->parse('alter Posts (add foreign key (author_id) references Users (id) on delete cascade on update set null)');

			self::assertSame(
				['ALTER TABLE `Posts` ADD CONSTRAINT `fk_Posts_author_id` FOREIGN KEY (`author_id`) REFERENCES `Users` (`id`) ON DELETE CASCADE ON UPDATE SET NULL'],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * RESTRICT is valid MySQL/PostgreSQL/SQLite syntax but not T-SQL's
		 * FOREIGN KEY clause — an explicit RESTRICT normalizes to NO ACTION
		 * on sqlsrv, same as the implicit default (see
		 * testAddForeignKeyWithDefaultActionsAcrossDialects).
		 */
		public function testAddForeignKeyWithExplicitRestrictNormalizesToNoActionOnSqlServer(): void {
			$ast = $this->parse('alter Posts (add foreign key (author_id) references Users (id) on delete restrict on update cascade)');

			self::assertSame(
				['ALTER TABLE [Posts] ADD CONSTRAINT [fk_Posts_author_id] FOREIGN KEY ([author_id]) REFERENCES [Users] ([id]) ON DELETE NO ACTION ON UPDATE CASCADE'],
				$this->compile($ast, 'sqlsrv')
			);
		}

		/**
		 * A table+column pair long enough that the derived
		 * `fk_{table}_{column}` name exceeds every supported dialect's
		 * identifier length limit is rejected at compile time (see
		 * ForeignKeyConstraintNamer::nameOrThrow()) instead of failing with
		 * a confusing "identifier name is too long" error from the database.
		 */
		public function testAddForeignKeyWithADerivedConstraintNameThatIsTooLongIsRejected(): void {
			$longTableName = str_repeat('a', 40);
			$longColumnName = str_repeat('b', 40);
			$ast = $this->parse("alter {$longTableName} (add foreign key ({$longColumnName}) references Users (id))");

			$this->expectException(QuelException::class);
			$this->expectExceptionMessage('exceeding the 63-character identifier limit');

			$this->compile($ast, 'mysql');
		}

		public function testAddForeignKeyOnSqliteIsRejected(): void {
			$ast = $this->parse('alter Posts (add foreign key (author_id) references Users (id))');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'sqlite');
		}

		public function testDropForeignKeyUsesDropForeignKeyOnMysql(): void {
			$ast = $this->parse('alter Posts (drop foreign key (author_id))');

			self::assertSame(
				['ALTER TABLE `Posts` DROP FOREIGN KEY `fk_Posts_author_id`'],
				$this->compile($ast, 'mysql')
			);
		}

		public function testDropForeignKeyUsesDropConstraintOnPostgresAndSqlServer(): void {
			$ast = $this->parse('alter Posts (drop foreign key (author_id))');

			self::assertSame(
				['ALTER TABLE "Posts" DROP CONSTRAINT "fk_Posts_author_id"'],
				$this->compile($ast, 'pgsql')
			);
			self::assertSame(
				['ALTER TABLE [Posts] DROP CONSTRAINT [fk_Posts_author_id]'],
				$this->compile($ast, 'sqlsrv')
			);
		}

		public function testDropForeignKeyOnSqliteIsRejected(): void {
			$ast = $this->parse('alter Posts (drop foreign key (author_id))');

			$this->expectException(QuelException::class);
			$this->compile($ast, 'sqlite');
		}

		/**
		 * A composite local/referenced column list, positionally paired —
		 * the derived constraint name joins every local column in order.
		 */
		public function testAddCompositeForeignKey(): void {
			$ast = $this->parse('alter OrderLines (add foreign key (order_tenant_id, order_number) references Orders (tenant_id, number))');

			self::assertSame(
				['ALTER TABLE `OrderLines` ADD CONSTRAINT `fk_OrderLines_order_tenant_id_order_number` FOREIGN KEY (`order_tenant_id`, `order_number`) REFERENCES `Orders` (`tenant_id`, `number`) ON DELETE RESTRICT ON UPDATE NO ACTION'],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * A composite local column list whose referenced column list has a
		 * different length is rejected at parse time.
		 */
		public function testRejectsAnAddForeignKeyWhoseLocalAndReferencedColumnListsHaveDifferentLengths(): void {
			$this->expectException(ParserException::class);

			$this->parse('alter OrderLines (add foreign key (order_tenant_id, order_number) references Orders (tenant_id))');
		}

		public function testDropCompositeForeignKeyUsesDropForeignKeyOnMysql(): void {
			$ast = $this->parse('alter OrderLines (drop foreign key (order_tenant_id, order_number))');

			self::assertSame(
				['ALTER TABLE `OrderLines` DROP FOREIGN KEY `fk_OrderLines_order_tenant_id_order_number`'],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * `add foreign key` always compiles after column/PK sub-operations,
		 * regardless of declared order, so it can reference a column added
		 * earlier in the same statement without the ADD CONSTRAINT
		 * statement running before that column exists.
		 */
		public function testAddForeignKeyCompilesAfterAddColumnRegardlessOfDeclarationOrder(): void {
			$ast = $this->parse('alter Posts (add foreign key (author_id) references Users (id), add author_id = integer)');

			self::assertSame(
				[
					'ALTER TABLE `Posts` ADD COLUMN `author_id` INT NOT NULL',
					'ALTER TABLE `Posts` ADD CONSTRAINT `fk_Posts_author_id` FOREIGN KEY (`author_id`) REFERENCES `Users` (`id`) ON DELETE RESTRICT ON UPDATE NO ACTION',
				],
				$this->compile($ast, 'mysql')
			);
		}

		/**
		 * `drop foreign key` always compiles before column/PK
		 * sub-operations, regardless of declared order, so a column it
		 * constrains can be dropped afterward in the same statement without
		 * the database rejecting the drop while the constraint still
		 * references it.
		 */
		public function testDropForeignKeyCompilesBeforeDropColumnRegardlessOfDeclarationOrder(): void {
			$ast = $this->parse('alter Posts (drop author_id, drop foreign key (author_id))');

			self::assertSame(
				[
					'ALTER TABLE `Posts` DROP FOREIGN KEY `fk_Posts_author_id`',
					'ALTER TABLE `Posts` DROP COLUMN `author_id`',
				],
				$this->compile($ast, 'mysql')
			);
		}
	}
