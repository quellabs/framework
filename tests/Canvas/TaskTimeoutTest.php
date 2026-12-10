<?php

	namespace Quellabs\Canvas\Tests;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Psr\Log\NullLogger;
	use Quellabs\Canvas\Scheduler\Runner\StrategyTimeout;
	use Quellabs\Canvas\Tests\Fixtures\Scheduler\ScriptedJob;
	use Quellabs\Contracts\Scheduler\TaskException;
	use Quellabs\Contracts\Scheduler\TaskTimeoutException;

	/**
	 * A task's timeout must stop the task, whatever it is doing.
	 */
	class TaskTimeoutTest extends TestCase {

		/**
		 * Clears the selected behavior.
		 * @return void
		 */
		protected function tearDown(): void {
			putenv('SCRIPTED_JOB');
		}

		/**
		 * Runs the job with the given behavior and time limit, without showing its output.
		 * @param string $behavior
		 * @param int $timeout
		 * @return void
		 */
		private function runJob(string $behavior, int $timeout): void {
			putenv("SCRIPTED_JOB={$behavior}");
			
			$runner = new class($timeout, new NullLogger()) extends StrategyTimeout {
				
				/**
				 * Keeps the job's output off the console.
				 * @param string $outputFile
				 * @param string $errorFile
				 * @return void
				 */
				protected function forwardOutput(string $outputFile, string $errorFile): void {
				}
			};
			
			$runner->run(new ScriptedJob());
		}

		/**
		 * Jobs that would run for about 20 seconds.
		 * @return array<string, array{string}>
		 */
		public static function longRunningJobs(): array {
			return [
				'catches every exception' => ['swallow'],
				'stuck database'          => ['stuck-database'],
				'ignores SIGTERM'         => ['ignore-sigterm'],
			];
		}

		/**
		 * A job past its time limit is stopped.
		 * @param string $behavior
		 * @return void
		 */
		#[DataProvider('longRunningJobs')]
		public function testStopsAJobPastItsTimeLimit(string $behavior): void {
			if ($behavior === 'ignore-sigterm' && !function_exists('pcntl_signal')) {
				$this->markTestSkipped('Requires pcntl.');
			}

			if ($behavior === 'stuck-database' && !extension_loaded('pdo_mysql')) {
				$this->markTestSkipped('Requires pdo_mysql.');
			}

			$start = microtime(true);

			try {
				$this->runJob($behavior, 2);
				$this->fail('The job was not stopped.');
			} catch (TaskTimeoutException) {
				$this->assertLessThan(10, microtime(true) - $start);
			}
		}

		/**
		 * A job within its time limit is not disturbed.
		 * @return void
		 */
		public function testLetsAJobFinishWithinItsTimeLimit(): void {
			$this->expectNotToPerformAssertions();
			$this->runJob('finish', 10);
		}

		/**
		 * Output larger than a pipe buffer does not stall the job.
		 * @return void
		 */
		public function testLargeOutputDoesNotStallTheJob(): void {
			$this->expectNotToPerformAssertions();
			$this->runJob('noisy', 10);
		}

		/**
		 * A failing job's message reaches the caller.
		 * @return void
		 */
		public function testReportsWhyAJobFailed(): void {
			$this->expectException(TaskException::class);
			$this->expectExceptionMessage('The job failed.');
			$this->runJob('fail', 10);
		}

		/**
		 * A job that dies without an exception still counts as failed.
		 * @return void
		 */
		public function testReportsAJobThatDies(): void {
			$this->expectException(TaskException::class);
			$this->expectExceptionMessage('Job exited with code 3');
			$this->runJob('die', 10);
		}
	}
