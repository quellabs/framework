<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Annotations\Orm\Cascade;
	use Quellabs\ObjectQuel\Persistence\CascadeHandler;

	/**
	 * Cascade is purely PHP-side behavior, fully independent of any database
	 * foreign key constraint (see @Orm\ForeignKey/@Orm\ForeignKeyAction for
	 * that). Verifies CascadeHandler::shouldCascadeRemove()'s decision is exactly
	 * what Cascade::getOperations() says and nothing more: true when "remove"
	 * is present, false otherwise.
	 *
	 * shouldCascadeRemove() is private, so it's exercised via reflection rather
	 * than through a full cascade-delete integration test — see
	 * RelationshipCascadeForeignKeyTest for that end-to-end coverage.
	 *
	 * The CascadeHandler uses the suite's shared $GLOBALS['test_em'].
	 */
	class CascadeStrategyTest extends TestCase {

		private static function cascadeHandler(): CascadeHandler {
			return new CascadeHandler($GLOBALS['test_em']);
		}

		private function invokeShouldCascadeRemove(Cascade $cascade): bool {
			$reflection = new \ReflectionMethod(CascadeHandler::class, 'shouldCascadeRemove');
			$reflection->setAccessible(true);

			return $reflection->invoke(self::cascadeHandler(), $cascade);
		}

		public function testRemoveOperationPresentCascadesInPhp(): void {
			self::assertTrue($this->invokeShouldCascadeRemove(new Cascade(operations: ['remove'])));
		}

		public function testRemoveOperationAbsentDoesNotCascadeInPhp(): void {
			self::assertFalse($this->invokeShouldCascadeRemove(new Cascade(operations: ['persist'])));
		}

		public function testNoOperationsAtAllDoesNotCascadeInPhp(): void {
			self::assertFalse($this->invokeShouldCascadeRemove(new Cascade()));
		}
	}
