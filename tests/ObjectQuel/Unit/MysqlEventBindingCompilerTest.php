<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\EventBindingCompiler;
	use Quellabs\ObjectQuel\Tests\Support\FakePlatformCapabilities;

	/**
	 * MySQL/MariaDB lowering of bindings (objectquel-equel-triggers-design.md, "Event
	 * lowering"). The expected SQL is not run against MySQL or MariaDB here.
	 */
	class MysqlEventBindingCompilerTest extends TestCase {

		/**
		 * @param string $entityClass Fully qualified entity class the row parameters are typed with
		 * @param int $parameterCount Number of entity-row parameters, each typed $entityClass
		 * @return array<string, mixed> Decoded metadata
		 */
		private static function triggerMetadata(string $entityClass, int $parameterCount): array {
			return [
				'objectQuel' => 1,
				'isTrigger'  => true,
				'returnType' => 'void',
				'atomic'     => false,
				'parameters' => array_fill(0, $parameterCount, ['kind' => 'entity', 'type' => $entityClass]),
				'safety'     => ['calls' => [], 'reads' => [], 'writes' => []],
			];
		}

		/**
		 * @param string $source Binding source
		 * @param array<string, array<string, mixed>> $metadataByRoutine Decoded metadata, by routine name
		 * @return list<string> Generated statements
		 */
		private function compile(string $source, array $metadataByRoutine): array {
			$adapter = $this->createMock(DatabaseAdapter::class);
			$adapter->method('getRoutineMetadata')->willReturnCallback(fn(string $name) => $metadataByRoutine[$name]);

			return (new EventBindingCompiler($GLOBALS['test_em']->getEntityStore(), new FakePlatformCapabilities('mysql'), null, $adapter))->compile($source);
		}

		/**
		 * @return void
		 */
		public function testReplaceBindingCallsRoutineWithOldAndNew(): void {
			$entityClass = $GLOBALS['test_em']->getEntityStore()->getMetadata('UserEntity')->className;
			$statements = $this->compile('
				range of u is UserEntity
				after replace u call audit_user as audit_trigger
			', ['audit_user' => self::triggerMetadata($entityClass, 2)]);

			self::assertCount(1, $statements);
			self::assertSame(
				"CREATE TRIGGER `eq_7dfb4cf67742_audit_trigger`\n"
				. "AFTER UPDATE ON `users`\n"
				. "FOR EACH ROW\n"
				. "CALL `audit_user`(OLD.`id`, OLD.`username`, OLD.`password`, OLD.`banned`, NEW.`id`, NEW.`username`, NEW.`password`, NEW.`banned`);",
				$statements[0]
			);
		}

		/**
		 * @return void
		 */
		public function testAppendBindingOnlyBindsNew(): void {
			$entityClass = $GLOBALS['test_em']->getEntityStore()->getMetadata('UserEntity')->className;
			$statements = $this->compile('
				range of u is UserEntity
				after append to u call on_created as on_created_trigger
			', ['on_created' => self::triggerMetadata($entityClass, 1)]);

			self::assertSame(
				"CREATE TRIGGER `eq_7dfb4cf67742_on_created_trigger`\n"
				. "AFTER INSERT ON `users`\n"
				. "FOR EACH ROW\n"
				. "CALL `on_created`(NEW.`id`, NEW.`username`, NEW.`password`, NEW.`banned`);",
				$statements[0]
			);
		}

		/**
		 * @return void
		 */
		public function testDeleteBindingOnlyBindsOld(): void {
			$entityClass = $GLOBALS['test_em']->getEntityStore()->getMetadata('UserEntity')->className;
			$statements = $this->compile('
				range of u is UserEntity
				after delete u call on_removed as on_removed_trigger
			', ['on_removed' => self::triggerMetadata($entityClass, 1)]);

			self::assertSame(
				"CREATE TRIGGER `eq_7dfb4cf67742_on_removed_trigger`\n"
				. "AFTER DELETE ON `users`\n"
				. "FOR EACH ROW\n"
				. "CALL `on_removed`(OLD.`id`, OLD.`username`, OLD.`password`, OLD.`banned`);",
				$statements[0]
			);
		}

		/**
		 * A `replace` routine declaring only one entity-row parameter binds the leading row
		 * (old) by position, and the call carries only that row's columns — never `new`.
		 * @return void
		 */
		public function testReplaceBindingWithOneParameterBindsOldOnly(): void {
			$entityClass = $GLOBALS['test_em']->getEntityStore()->getMetadata('UserEntity')->className;
			$statements = $this->compile('
				range of u is UserEntity
				after replace u call audit_old_only as audit_trigger
			', ['audit_old_only' => self::triggerMetadata($entityClass, 1)]);

			self::assertSame(
				"CREATE TRIGGER `eq_7dfb4cf67742_audit_trigger`\n"
				. "AFTER UPDATE ON `users`\n"
				. "FOR EACH ROW\n"
				. "CALL `audit_old_only`(OLD.`id`, OLD.`username`, OLD.`password`, OLD.`banned`);",
				$statements[0]
			);
		}

		/**
		 * Omitting `as <alias>` still compiles: the mocked connection reports no existing
		 * trigger, so the generated alias is accepted on the first attempt. The exact alias is
		 * opaque and random, so only the surrounding DDL shape is asserted here.
		 * @return void
		 */
		public function testOmittedAliasStillCompiles(): void {
			$entityClass = $GLOBALS['test_em']->getEntityStore()->getMetadata('UserEntity')->className;
			$statements = $this->compile('
				range of u is UserEntity
				after replace u call audit_user
			', ['audit_user' => self::triggerMetadata($entityClass, 2)]);

			self::assertCount(1, $statements);
			self::assertMatchesRegularExpression('/^CREATE TRIGGER `eq_7dfb4cf67742_[0-9a-f]+`\n/', $statements[0]);
		}

		/**
		 * An explicit alias that cannot fit is rejected before DDL is emitted.
		 * @return void
		 */
		public function testOverlongAliasIsRejected(): void {
			$entityClass = $GLOBALS['test_em']->getEntityStore()->getMetadata('UserEntity')->className;
			$alias = str_repeat('a', 45);

			$this->expectException(QuelException::class);
			$this->expectExceptionMessage('44-character limit');
			$this->compile("range of u is UserEntity after replace u call audit_user as {$alias}", [
				'audit_user' => self::triggerMetadata($entityClass, 2),
			]);
		}
	}
