<?php

	namespace Quellabs\ObjectQuel\Execution;

	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\Digest\SlowQueryLogWriter;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\ObjectQuel\QuelResult;
	use Quellabs\ObjectQuel\Planner\QueryPlan\QueryPlan;
	use Quellabs\SignalHub\Signal;
	use Quellabs\SignalHub\SignalHubLocator;
	use Quellabs\Support\Tools;

	/**
	 * Executes queries through a QueryExecutor, writing the slow-query log and,
	 * in development mode, emitting the 'debug.database.query' signal for each one.
	 */
	class LoggingQueryExecutor {

		/** @var QueryExecutor Executes the queries */
		private QueryExecutor $queryExecutor;

		/** @var Configuration Supplies the development-mode flag */
		private Configuration $configuration;

		/** @var SlowQueryLogWriter|null Writes slow query log entries; null when slow query logging is disabled */
		private ?SlowQueryLogWriter $slowQueryLogWriter;

		/** @var Signal Debug signal emitted per query in development mode, shared by all EntityManagers */
		private Signal $debugQuerySignal;

		/**
		 * LoggingQueryExecutor constructor
		 * @param QueryExecutor $queryExecutor
		 * @param Configuration $configuration
		 */
		public function __construct(QueryExecutor $queryExecutor, Configuration $configuration) {
			$this->queryExecutor = $queryExecutor;
			$this->configuration = $configuration;

			// Instantiate the slow query log writer if a log path is configured
			$slowQueryLog = $configuration->getSlowQueryLog();

			if ($slowQueryLog !== null) {
				$this->slowQueryLogWriter = new SlowQueryLogWriter($slowQueryLog, $configuration->getSlowQueryThreshold());
			} else {
				$this->slowQueryLogWriter = null;
			}

			$this->debugQuerySignal = $this->resolveDebugQuerySignal();
		}

		/**
		 * Executes a query, then writes the slow-query log and, in development mode, emits the debug signal.
		 * @param string $query The ObjectQuel query string
		 * @param array<int|string, mixed> $parameters Query parameters
		 * @return QuelResult|null Null for statements with no rows to return (e.g. `create`)
		 * @throws QuelException
		 */
		public function executeQuery(string $query, array $parameters = []): ?QuelResult {
			// Queries started while this one runs, such as lazy loads during hydration, record their own SQL
			$connection = $this->queryExecutor->getConnection();
			$connection->beginSqlRecording();
			$start = microtime(true);

			try {
				$result = $this->queryExecutor->executeQuery($query, $parameters);
			} finally {
				$executedSql = $connection->endSqlRecording();
			}

			$duration = microtime(true) - $start;

			$this->slowQueryLogWriter?->write(
				$query,
				$executedSql,
				$duration,
				$result?->recordCount() ?? 0,
			);

			if ($this->configuration->getDevelopmentMode()) {
				$this->emitDebugSignal($query, $parameters, $duration);
			}

			return $result;
		}

		/**
		 * Emits the debug signal with the query plan and timing of an executed query.
		 * @param string $query The ObjectQuel query string
		 * @param array<int|string, mixed> $parameters Query parameters
		 * @param float $duration Execution time in seconds
		 * @return void
		 * @throws QuelException
		 */
		private function emitDebugSignal(string $query, array $parameters, float $duration): void {
			// The explain still runs pagination's key query; recording it apart keeps it out of any enclosing query's entry
			$connection = $this->queryExecutor->getConnection();
			$connection->beginSqlRecording();

			// DDL and write verbs can't be explained without running them again, so they get an empty plan
			try {
				$plan = $this->queryExecutor->explainQuery($query, $parameters);
			} catch (QuelException $e) {
				if ($e->type !== 'not_plannable') {
					throw $e;
				}

				$plan = new QueryPlan([], []);
			} finally {
				$connection->endSqlRecording();
			}

			$this->debugQuerySignal->emit([
				'driver'            => 'objectquel',
				'query'             => Tools::dedent($query),
				'query_plan'        => $plan,
				'bound_parameters'  => $parameters,
				'execution_time_ms' => round($duration * 1000, 0, PHP_ROUND_HALF_UP),
				'timestamp'         => date('Y-m-d H:i:s'),
				'memory_usage_kb'   => memory_get_usage(true) / 1024,
				'peak_memory_kb'    => memory_get_peak_usage(true) / 1024
			]);
		}

		/**
		 * Returns the global 'debug.database.query' signal, registering it on first use.
		 * It is shared by all EntityManagers, so it is never unregistered.
		 * @return Signal
		 */
		private function resolveDebugQuerySignal(): Signal {
			$globalHub = SignalHubLocator::getInstance();
			$signal = $globalHub->getSignal('debug.database.query');

			if ($signal !== null) {
				return $signal;
			}

			$signal = new Signal('debug.database.query');
			$globalHub->registerSignal($signal);
			return $signal;
		}
	}
