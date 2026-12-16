<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use Quellabs\ObjectQuel\Tests\ObjectQuelTestCase;

	/**
	 * Tests the nested SQL recordings kept by DatabaseAdapter::execute().
	 */
	class DatabaseAdapterSqlRecordingTest extends ObjectQuelTestCase {

		/**
		 * SQL executed while a nested recording is open goes to that recording only.
		 * @return void
		 */
		public function testSqlGoesToTheInnermostRecording(): void {
			$connection = $this->em->getConnection();

			$connection->beginSqlRecording();
			$connection->execute('SELECT 1');

			$connection->beginSqlRecording();
			$connection->execute('SELECT 2');
			$innerSql = $connection->endSqlRecording();

			$connection->execute('SELECT 3');
			$outerSql = $connection->endSqlRecording();

			$this->assertSame(['SELECT 2'], $innerSql);
			$this->assertSame(['SELECT 1', 'SELECT 3'], $outerSql);
		}

		/**
		 * SQL executed with no recording open is not kept.
		 * @return void
		 */
		public function testSqlOutsideARecordingIsNotKept(): void {
			$connection = $this->em->getConnection();
			$connection->execute('SELECT 1');

			$connection->beginSqlRecording();
			$sql = $connection->endSqlRecording();

			$this->assertSame([], $sql);
		}

		/**
		 * Ending a recording that was never started is a programming error.
		 * @return void
		 */
		public function testEndingWithoutAnOpenRecordingThrows(): void {
			$this->expectException(\LogicException::class);

			$this->em->getConnection()->endSqlRecording();
		}
	}
