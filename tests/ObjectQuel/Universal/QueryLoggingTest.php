<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use App\Entities\UserEntity;
	use Quellabs\ObjectQuel\Collections\EntityCollection;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Execution\LoggingQueryExecutor;
	use Quellabs\ObjectQuel\Execution\QueryExecutor;
	use Quellabs\ObjectQuel\Planner\QueryPlan\QueryPlan;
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
			$captured = $this->captureDebugSignals(function (): void {
				$this->em->getAll('range of u is App\Entities\UserEntity retrieve (u.username)');
			});

			$this->assertCount(1, $captured);
			$this->assertNotSame([], $captured[0]['query_plan']->getSql());
		}

		/**
		 * Loading a lazy collection on first access emits the debug signal for its query.
		 * @return void
		 */
		public function testLazyCollectionLoadIsLogged(): void {
			$user = (new UserEntity())->setUsername('lazy')->setPassword('pw');
			$this->em->persist($user);
			$this->em->flush();

			$userId = $user->getId();
			$this->em->clear();

			// A plain retrieve leaves the posts collection lazy, which find() does not
			$rows = $this->em->getAll('range of u is App\Entities\UserEntity retrieve (u) where u.id = :id', ['id' => $userId]);
			$loaded = $rows[0]['u'];
			$this->assertInstanceOf(UserEntity::class, $loaded);
			$this->assertInstanceOf(EntityCollection::class, $loaded->posts);
			$this->assertFalse($loaded->posts->isInitialized());

			$captured = $this->captureDebugSignals(function () use ($loaded): void {
				$loaded->posts->count();
			});

			$this->assertCount(1, $captured);
			$this->assertStringContainsString('PostEntity', $captured[0]['query']);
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

			// Each write's entry carries the SQL it ran, not only the QUEL statement
			$this->assertMatchesRegularExpression('/^INSERT INTO /mi', $log);
			$this->assertMatchesRegularExpression('/^UPDATE /mi', $log);
			$this->assertMatchesRegularExpression('/^DELETE FROM /mi', $log);
			$this->assertStringNotContainsString('Sql_count: 0', $log);
		}

		/**
		 * A logged query run inside another SQL recording records its SQL in its own recording only.
		 * @return void
		 */
		public function testNestedLoggedQueryKeepsItsSqlOutOfTheEnclosingRecording(): void {
			$connection = $this->em->getConnection();
			$connection->beginSqlRecording();

			try {
				$this->em->getAll('range of u is App\Entities\UserEntity retrieve (u.username)');
			} finally {
				$enclosingSql = $connection->endSqlRecording();
			}

			$this->assertSame([], $enclosingSql);
		}

		/**
		 * In development mode, SQL run to explain a nested logged query stays out of the enclosing recording.
		 * @return void
		 */
		public function testNestedQueryExplainKeepsItsSqlOutOfTheEnclosingRecording(): void {
			$connection = $this->em->getConnection();
			$connection->beginSqlRecording();

			// A window makes the explain's dry run execute pagination's key query
			try {
				$this->captureDebugSignals(function (): void {
					$this->em->getAll('range of u is App\Entities\UserEntity retrieve (u) sort by u.id window 0, 10');
				});
			} finally {
				$enclosingSql = $connection->endSqlRecording();
			}

			$this->assertSame([], $enclosingSql);
		}

		/**
		 * SQL run by a public explainQuery() call stays out of an enclosing recording.
		 * @return void
		 */
		public function testExplainQueryKeepsItsSqlOutOfTheEnclosingRecording(): void {
			$connection = $this->em->getConnection();
			$connection->beginSqlRecording();

			// A window makes the dry run execute pagination's key query
			try {
				$this->em->explainQuery('range of u is App\Entities\UserEntity retrieve (u) sort by u.id window 0, 10');
			} finally {
				$enclosingSql = $connection->endSqlRecording();
			}

			$this->assertSame([], $enclosingSql);
		}

		/**
		 * In development mode, a query whose explain fails still returns its result and emits an empty plan.
		 * @return void
		 */
		public function testFailingExplainDoesNotFailTheExecutedQuery(): void {
			$queryExecutor = new class(
				$this->em->getConnection(),
				$this->em->getEntityStore(),
				$this->em->getUnitOfWork(),
				$this->em->getConfiguration(),
				$this->em
			) extends QueryExecutor {
				/**
				 * Fails the way a planner error during the explain would.
				 * @param string $query
				 * @param array<int|string, mixed> $parameters
				 * @return QueryPlan
				 * @throws QuelException
				 */
				public function explainQuery(string $query, array $parameters = []): QueryPlan {
					throw new QuelException('Planner failure', 'planner_error');
				}
			};

			$loggingExecutor = new LoggingQueryExecutor($queryExecutor, $this->em->getConfiguration());
			$result = null;

			$captured = $this->captureDebugSignals(function () use ($loggingExecutor, &$result): void {
				$result = $loggingExecutor->executeQuery('range of u is App\Entities\UserEntity retrieve (u.username)');
			});

			$this->assertNotNull($result);
			$this->assertCount(1, $captured);
			$this->assertSame([], $captured[0]['query_plan']->getSql());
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

		/**
		 * Runs an action in development mode and returns the debug signal payloads it emitted.
		 * @param callable(): void $action
		 * @return list<array<string, mixed>>
		 */
		private function captureDebugSignals(callable $action): array {
			$configuration = $this->em->getConfiguration();
			$previousDevelopmentMode = $configuration->getDevelopmentMode();
			$configuration->setDevelopmentMode(true);

			$signal = SignalHubLocator::getInstance()->getSignal('debug.database.query');
			$this->assertNotNull($signal);

			$captured = [];
			$slot = new Slot(function (array $payload) use (&$captured): void {
				$captured[] = $payload;
			});

			$signal->connect($slot);

			try {
				$action();
			} finally {
				$signal->disconnect($slot);
				$configuration->setDevelopmentMode($previousDevelopmentMode);
			}

			return $captured;
		}
	}
