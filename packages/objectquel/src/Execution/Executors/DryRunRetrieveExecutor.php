<?php
	
	namespace Quellabs\ObjectQuel\Execution\Executors;
	
	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilitiesInterface;
	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\Exception\EntityResolutionException;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Exception\TransformationException;
	use Quellabs\ObjectQuel\Execution\ExecutionContext;
	use Quellabs\ObjectQuel\Planner\ExecutionStageInterface;
	use Quellabs\ObjectQuel\Planner\QueryOptimizer;
	
	/**
	 * A dry-run executor that captures generated SQL without executing it.
	 * Used by the demo endpoint to show visitors what SQL ObjectQuel produces
	 * for a given query, including all stages of a decomposed execution plan.
	 */
	class DryRunRetrieveExecutor extends RetrieveExecutor {
		
		/** @var QueryOptimizer Optimizing code */
		private QueryOptimizer $queryOptimizer;
		
		/** @var list<string> SQL statements captured across all executed stages */
		private array $capturedSql = [];
		
		/**
		 * DryRunRetrieveExecutor
		 * @param DatabaseAdapter $connection
		 * @param EntityStore $entityStore
		 * @param Configuration $configuration
		 * @param PlatformCapabilitiesInterface $capabilities
		 */
		public function __construct(DatabaseAdapter $connection, EntityStore $entityStore, Configuration $configuration, PlatformCapabilitiesInterface $capabilities) {
			parent::__construct($connection, $entityStore, $configuration, $capabilities);
			$this->queryOptimizer = new QueryOptimizer($entityStore, $capabilities);
		}
		
		/**
		 * Optimizes and transforms the query, captures the generated SQL,
		 * and returns an empty result set without touching the database.
		 * @param ExecutionStageInterface $stage
		 * @param ExecutionContext $context
		 * @return list<array<string, mixed>> Always returns an empty array
		 * @throws EntityResolutionException
		 * @throws QuelException
		 * @throws TransformationException
		 */
		public function execute(ExecutionStageInterface $stage, ExecutionContext $context): array {
			$initialParams = $context->getParameters();
			$this->queryOptimizer->transform($stage->getQuery(), $initialParams);
			$this->queryTransformer->transform($stage->getQuery(), $initialParams);
			$this->capturedSql[] = $this->convertToSQL($stage->getQuery(), $initialParams);
			return [];
		}
		
		/**
		 * Returns all SQL statements captured during execution, one per decomposed stage.
		 * @return list<string>
		 */
		public function getCapturedSql(): array {
			return $this->capturedSql;
		}
	}