<?php

	namespace Quellabs\ObjectQuel\Execution\Executors;

	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilitiesInterface;
	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\Exception\EntityResolutionException;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Exception\SemanticException;
	use Quellabs\ObjectQuel\Exception\TransformationException;
	use Quellabs\ObjectQuel\Execution\ExecutionContext;
	use Quellabs\ObjectQuel\Execution\Helpers\RoutineCallTyper;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstRoutineDefinition;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstStatement;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\RoutineCompiler;
	use Quellabs\ObjectQuel\UnitOfWork;

	/**
	 * Executes `define function ...`: compiles the routine for the connected engine and
	 * creates it on the server.
	 */
	class DefineRoutineExecutor implements DdlStatementExecutorInterface {

		private DatabaseAdapter $connection;
		private EntityStore $entityStore;
		private UnitOfWork $unitOfWork;
		private Configuration $configuration;
		private PlatformCapabilitiesInterface $platform;
		private ?RoutineCompiler $compiler = null;
		private DdlRunner $ddlRunner;

		/**
		 * DefineRoutineExecutor constructor
		 * @param DatabaseAdapter $connection Connected engine the routine is created on
		 * @param EntityStore $entityStore Entity metadata
		 * @param UnitOfWork $unitOfWork Used by the routine compiler
		 * @param Configuration $configuration Used by the routine compiler
		 * @param PlatformCapabilitiesInterface $platform Connected engine
		 */
		public function __construct(
			DatabaseAdapter $connection,
			EntityStore $entityStore,
			UnitOfWork $unitOfWork,
			Configuration $configuration,
			PlatformCapabilitiesInterface $platform
		) {
			$this->connection = $connection;
			$this->entityStore = $entityStore;
			$this->unitOfWork = $unitOfWork;
			$this->configuration = $configuration;
			$this->platform = $platform;
			$this->ddlRunner = new DdlRunner($connection);
		}

		/**
		 * Returns the routine compiler. Built on first use, so SQL Server reads the routine schema only when a statement needs compiling.
		 * @return RoutineCompiler
		 */
		private function compiler(): RoutineCompiler {
			return $this->compiler ??= new RoutineCompiler(
				$this->connection,
				$this->entityStore,
				$this->unitOfWork,
				$this->configuration,
				$this->platform,
				$this->connection->getRoutineSchema(),
				new RoutineCallTyper($this->connection)
			);
		}

		/**
		 * Rejects an existing routine before running CREATE, preserving its definition.
		 * @param AstStatement $statement
		 * @param ExecutionContext $context
		 * @return void
		 * @throws QuelException When compilation or a statement fails
		 * @throws SemanticException|EntityResolutionException|TransformationException When the routine doesn't compile
		 */
		public function execute(AstStatement $statement, ExecutionContext $context): void {
			assert($statement instanceof AstRoutineDefinition);
			$connection = $this->connection;
			$statements = $this->compiler()->compileRoutine($statement);

			try {
				$exists = $connection->routineExists($statement->getName());
			} catch (QuelException $exception) {
				throw new QuelException("Failed to define function '{$statement->getName()}': {$exception->getMessage()}", 'routine_definition_error', 0, $exception);
			}

			if ($exists) {
				throw new QuelException("Failed to define function '{$statement->getName()}': a function with that name already exists", 'routine_definition_error');
			}

			$this->ddlRunner->run(
				$statements,
				"Failed to define function '{$statement->getName()}'",
				'routine_definition_error'
			);
		}
	}
