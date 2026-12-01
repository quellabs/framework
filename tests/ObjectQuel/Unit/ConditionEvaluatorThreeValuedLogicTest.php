<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Execution\Helpers\ConditionEvaluator;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstBinaryOperator;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstBool;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstNot;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstNull;
	use Quellabs\ObjectQuel\ObjectQuel\AstInterface;

	/**
	 * AND, OR and NOT follow SQL's three-valued logic, with NULL as unknown.
	 */
	class ConditionEvaluatorThreeValuedLogicTest extends TestCase {

		/**
		 * Builds a boolean or NULL literal node.
		 * @param bool|null $value
		 * @return AstInterface
		 */
		private static function literal(?bool $value): AstInterface {
			if ($value === null) {
				return new AstNull();
			}

			return new AstBool($value);
		}

		/**
		 * Lists both operands of AND and OR with the expected results.
		 * @return array<string, array{bool|null, bool|null, bool|null, bool|null}>
		 */
		public static function binaryOperands(): array {
			return [
				'true, true'    => [true, true, true, true],
				'true, false'   => [true, false, false, true],
				'false, false'  => [false, false, false, false],
				'true, null'    => [true, null, null, true],
				'false, null'   => [false, null, false, null],
				'null, true'    => [null, true, null, true],
				'null, false'   => [null, false, false, null],
				'null, null'    => [null, null, null, null]
			];
		}

		/**
		 * AND returns false when either side is false, NULL when either side is NULL, and true otherwise.
		 * @param bool|null $left
		 * @param bool|null $right
		 * @param bool|null $expectedAnd
		 * @param bool|null $expectedOr
		 * @return void
		 */
		#[DataProvider('binaryOperands')]
		public function testAndFollowsThreeValuedLogic(?bool $left, ?bool $right, ?bool $expectedAnd, ?bool $expectedOr): void {
			$ast = new AstBinaryOperator(self::literal($left), self::literal($right), 'AND');

			$this->assertSame($expectedAnd, ConditionEvaluator::evaluate($ast, [], []));
		}

		/**
		 * OR returns true when either side is true, NULL when either side is NULL, and false otherwise.
		 * @param bool|null $left
		 * @param bool|null $right
		 * @param bool|null $expectedAnd
		 * @param bool|null $expectedOr
		 * @return void
		 */
		#[DataProvider('binaryOperands')]
		public function testOrFollowsThreeValuedLogic(?bool $left, ?bool $right, ?bool $expectedAnd, ?bool $expectedOr): void {
			$ast = new AstBinaryOperator(self::literal($left), self::literal($right), 'OR');

			$this->assertSame($expectedOr, ConditionEvaluator::evaluate($ast, [], []));
		}

		/**
		 * Lists NOT operands with the expected results.
		 * @return array<string, array{bool|null, bool|null}>
		 */
		public static function notOperands(): array {
			return [
				'true'  => [true, false],
				'false' => [false, true],
				'null'  => [null, null]
			];
		}

		/**
		 * NOT negates true and false and keeps NULL unknown.
		 * @param bool|null $operand
		 * @param bool|null $expected
		 * @return void
		 */
		#[DataProvider('notOperands')]
		public function testNotKeepsNullUnknown(?bool $operand, ?bool $expected): void {
			$ast = new AstNot(self::literal($operand));

			$this->assertSame($expected, ConditionEvaluator::evaluate($ast, [], []));
		}
	}
