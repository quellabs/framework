<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Execution\Helpers\ConditionEvaluator;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstExpression;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstFactor;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstIn;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstNot;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstNull;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstNumber;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstParameter;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstRegExp;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstString;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstTerm;

	/**
	 * Comparisons, IN and arithmetic return NULL for a NULL operand, as in SQL.
	 */
	class ConditionEvaluatorNullComparisonTest extends TestCase {

		/**
		 * Lists every comparison operator.
		 * @return array<string, array{string}>
		 */
		public static function comparisonOperators(): array {
			return [
				'='  => ['='],
				'<>' => ['<>'],
				'!=' => ['!='],
				'<'  => ['<'],
				'>'  => ['>'],
				'<=' => ['<='],
				'>=' => ['>=']
			];
		}

		/**
		 * A comparison with NULL on the left, the right or both sides is NULL.
		 * @param string $operator
		 * @return void
		 */
		#[DataProvider('comparisonOperators')]
		public function testComparisonWithNullOperandIsNull(string $operator): void {
			$params = ['x' => null];

			$nullLeft = new AstExpression(new AstParameter('x'), new AstNumber('1'), $operator);
			$nullRight = new AstExpression(new AstNumber('1'), new AstParameter('x'), $operator);
			$nullBoth = new AstExpression(new AstNull(), new AstNull(), $operator);

			$this->assertNull(ConditionEvaluator::evaluate($nullLeft, [], [], $params));
			$this->assertNull(ConditionEvaluator::evaluate($nullRight, [], [], $params));
			$this->assertNull(ConditionEvaluator::evaluate($nullBoth, [], [], $params));
		}

		/**
		 * Lists left and right operands, operator and expected result for non-NULL comparisons.
		 * @return array<string, array{int, int, string, bool}>
		 */
		public static function nonNullComparisons(): array {
			return [
				'1 = 1'   => [1, 1, '=', true],
				'1 = 2'   => [1, 2, '=', false],
				'1 <> 2'  => [1, 2, '<>', true],
				'1 != 1'  => [1, 1, '!=', false],
				'1 < 2'   => [1, 2, '<', true],
				'2 > 1'   => [2, 1, '>', true],
				'2 <= 1'  => [2, 1, '<=', false],
				'1 >= 1'  => [1, 1, '>=', true]
			];
		}

		/**
		 * Comparisons without NULL operands keep their two-valued result.
		 * @param int $left
		 * @param int $right
		 * @param string $operator
		 * @param bool $expected
		 * @return void
		 */
		#[DataProvider('nonNullComparisons')]
		public function testComparisonWithoutNullIsUnchanged(int $left, int $right, string $operator, bool $expected): void {
			$ast = new AstExpression(new AstNumber((string)$left), new AstNumber((string)$right), $operator);

			$this->assertSame($expected, ConditionEvaluator::evaluate($ast, [], []));
		}

		/**
		 * A wildcard comparison with a NULL left side is NULL, including a bare * that matches everything else.
		 * @return void
		 */
		public function testWildcardComparisonWithNullIsNull(): void {
			$params = ['x' => null];

			$matchAll = new AstExpression(new AstParameter('x'), new AstString('*', "'", [0]), '=');
			$notPrefix = new AstExpression(new AstParameter('x'), new AstString('a*', "'", [1]), '<>');

			$this->assertNull(ConditionEvaluator::evaluate($matchAll, [], [], $params));
			$this->assertNull(ConditionEvaluator::evaluate($notPrefix, [], [], $params));
		}

		/**
		 * A plain string literal comparison with a NULL left side is NULL.
		 * @return void
		 */
		public function testStringLiteralComparisonWithNullIsNull(): void {
			$ast = new AstExpression(new AstParameter('x'), new AstString('', "'"), '=');

			$this->assertNull(ConditionEvaluator::evaluate($ast, [], [], ['x' => null]));
		}

		/**
		 * A regexp comparison with a NULL left side is NULL; a non-NULL value still matches.
		 * @return void
		 */
		public function testRegexpComparisonWithNullIsNull(): void {
			$equals = new AstExpression(new AstParameter('x'), new AstRegExp('^$'), '=');
			$notEquals = new AstExpression(new AstParameter('x'), new AstRegExp('^a'), '<>');

			$this->assertNull(ConditionEvaluator::evaluate($equals, [], [], ['x' => null]));
			$this->assertNull(ConditionEvaluator::evaluate($notEquals, [], [], ['x' => null]));
			$this->assertTrue(ConditionEvaluator::evaluate($notEquals, [], [], ['x' => 'b']));
		}

		/**
		 * NOT of a comparison with a NULL operand stays NULL.
		 * @return void
		 */
		public function testNotOfNullComparisonIsNull(): void {
			$ast = new AstNot(new AstExpression(new AstParameter('x'), new AstNumber('1'), '='));

			$this->assertNull(ConditionEvaluator::evaluate($ast, [], [], ['x' => null]));
		}

		/**
		 * Lists the needle, the candidates and the expected IN result.
		 * @return array<string, array{int|string|null, list<int|string|null>, bool|null}>
		 */
		public static function inOperands(): array {
			return [
				'match'                    => [1, [1, 2], true],
				'no match'                 => [3, [1, 2], false],
				'null needle'              => [null, [1, 2], null],
				'null needle and zero'     => [null, [0], null],
				'null needle and empty'    => [null, [''], null],
				'null candidate, match'    => [1, [1, null], true],
				'null candidate, no match' => [2, [1, null], null]
			];
		}

		/**
		 * IN is true on a match, otherwise NULL when the needle or a candidate is NULL, else false.
		 * @param int|string|null $needle
		 * @param list<int|string|null> $candidates
		 * @param bool|null $expected
		 * @return void
		 */
		#[DataProvider('inOperands')]
		public function testInFollowsSqlNullSemantics(int|string|null $needle, array $candidates, ?bool $expected): void {
			$params = ['needle' => $needle];
			$parameterList = [];

			foreach ($candidates as $index => $candidate) {
				$params["c{$index}"] = $candidate;
				$parameterList[] = new AstParameter("c{$index}");
			}

			$ast = new AstIn(new AstParameter('needle'), $parameterList);

			$this->assertSame($expected, ConditionEvaluator::evaluate($ast, [], [], $params));
		}

		/**
		 * Lists every arithmetic operator.
		 * @return array<string, array{string}>
		 */
		public static function arithmeticOperators(): array {
			return [
				'+' => ['+'],
				'-' => ['-'],
				'*' => ['*'],
				'/' => ['/']
			];
		}

		/**
		 * Arithmetic with a NULL operand is NULL instead of treating NULL as zero.
		 * @param string $operator
		 * @return void
		 */
		#[DataProvider('arithmeticOperators')]
		public function testArithmeticWithNullOperandIsNull(string $operator): void {
			$params = ['x' => null];
			$nodeClass = in_array($operator, ['+', '-'], true) ? AstTerm::class : AstFactor::class;

			$nullLeft = new $nodeClass(new AstParameter('x'), new AstNumber('2'), $operator);
			$nullRight = new $nodeClass(new AstNumber('2'), new AstParameter('x'), $operator);

			$this->assertNull(ConditionEvaluator::evaluate($nullLeft, [], [], $params));
			$this->assertNull(ConditionEvaluator::evaluate($nullRight, [], [], $params));
		}

		/**
		 * Arithmetic without NULL operands is unchanged.
		 * @return void
		 */
		public function testArithmeticWithoutNullIsUnchanged(): void {
			$sum = new AstTerm(new AstNumber('2'), new AstNumber('3'), '+');
			$quotient = new AstFactor(new AstNumber('6'), new AstNumber('3'), '/');

			$this->assertSame(5, ConditionEvaluator::evaluate($sum, [], []));
			$this->assertEquals(2, ConditionEvaluator::evaluate($quotient, [], []));
		}
	}
