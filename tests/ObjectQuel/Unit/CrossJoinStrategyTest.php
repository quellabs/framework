<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Execution\Joins\CrossJoinStrategy;

	/**
	 * Cartesian product of two in-memory result sets.
	 */
	class CrossJoinStrategyTest extends TestCase {

		/**
		 * An empty left side yields no rows.
		 * @return void
		 */
		public function testEmptyLeftSideYieldsNoRows(): void {
			$joined = (new CrossJoinStrategy())->join([], [['j.tag' => 'a']]);

			$this->assertSame([], $joined);
		}

		/**
		 * An empty right side yields no rows.
		 * @return void
		 */
		public function testEmptyRightSideYieldsNoRows(): void {
			$joined = (new CrossJoinStrategy())->join([['u.id' => 1]], []);

			$this->assertSame([], $joined);
		}

		/**
		 * Every left row is combined with every right row.
		 * @return void
		 */
		public function testCombinesEveryPair(): void {
			$joined = (new CrossJoinStrategy())->join(
				[['u.id' => 1], ['u.id' => 2]],
				[['j.tag' => 'a'], ['j.tag' => 'b']]
			);

			$this->assertSame([
				['u.id' => 1, 'j.tag' => 'a'],
				['u.id' => 1, 'j.tag' => 'b'],
				['u.id' => 2, 'j.tag' => 'a'],
				['u.id' => 2, 'j.tag' => 'b']
			], $joined);
		}
	}
