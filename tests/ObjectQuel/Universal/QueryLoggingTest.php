<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use App\Entities\UserEntity;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\Tests\ObjectQuelTestCase;
	use Quellabs\SignalHub\SignalHubLocator;
	use Quellabs\SignalHub\Slot;

	/**
	 * Tests the slow-query log and development-mode debug signal written by LoggingQueryExecutor.
	 */
	class QueryLoggingTest extends ObjectQuelTestCase {

		/**
		 * A retrieve in development mode emits exactly one debug signal, carrying its generated SQL.
		 * @return void
		 */
		public function testDevelopmentModeEmitsOneSignalWithSqlForRetrieve(): void {
			$configuration = $this->em->getConfiguration();
			$configuration->setDevelopmentMode(true);

			$signal = SignalHubLocator::getInstance()->getSignal('debug.database.query');
			$this->assertNotNull($signal);

			$captured = [];
			$slot = new Slot(function (array $payload) use (&$captured): void {
				$captured[] = $payload;
			});

			$signal->connect($slot);

			try {
				$this->em->getAll('range of u is App\Entities\UserEntity retrieve (u.username)');
			} finally {
				$signal->disconnect($slot);
				$configuration->setDevelopmentMode(false);
			}

			$this->assertCount(1, $captured);
			$this->assertNotSame([], $captured[0]['query_plan']->getSql());
		}

		/**
		 * Inserts, updates and deletes written by flush() are recorded in the slow-query log.
		 * @return void
		 */
		public function testFlushWritesAreRecordedInSlowQueryLog(): void {
			$logPath = tempnam(sys_get_temp_dir(), 'oq_slowlog_');
			$entityManager = $this->createLoggingEntityManager($logPath);

			try {
				$user = (new UserEntity())->setUsername('logged')->setPassword('pw');
				$entityManager->persist($user);
				$entityManager->flush();

				$user->setUsername('logged-renamed');
				$entityManager->flush();

				$entityManager->remove($user, true);
				$entityManager->flush();

				$log = file_get_contents($logPath);
			} finally {
				unlink($logPath);
			}

			$this->assertIsString($log);
			$this->assertStringContainsString('append to', $log);
			$this->assertStringContainsString('replace', $log);
			$this->assertStringContainsString('delete', $log);
		}

		/**
		 * Creates an EntityManager that logs every query to the given slow-query log.
		 * The shared configuration is restored afterwards, as the log writer is set up at construction.
		 * @param string $logPath
		 * @return EntityManager
		 */
		private function createLoggingEntityManager(string $logPath): EntityManager {
			$configuration = $this->em->getConfiguration();
			$previousLog = $configuration->getSlowQueryLog();
			$previousThreshold = $configuration->getSlowQueryThreshold();

			try {
				$configuration->setSlowQueryLog($logPath)->setSlowQueryThreshold(0.0);
				return new EntityManager($configuration, $GLOBALS['test_connection']);
			} finally {
				$configuration->setSlowQueryLog($previousLog)->setSlowQueryThreshold($previousThreshold);
			}
		}
	}
