<?php

	namespace Quellabs\ObjectQuel\Execution\Executors;

	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilitiesInterface;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Execution\ExecutionContext;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstDestroyEventBinding;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstStatement;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\EventBindingCompiler;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\EventBindingNaming;

	/**
	 * Executes `destroy trigger <range> <alias> [if exists]`: removes only this one
	 * binding, never the routine itself (see "Binding identity and removal" in
	 * objectquel-equel-triggers-design.md).
	 */
	class DestroyTriggerExecutor implements DdlStatementExecutorInterface {

		private EntityStore $entityStore;
		private DatabaseAdapter $connection;
		private PlatformCapabilitiesInterface $platform;
		private DdlRunner $ddlRunner;

		/**
		 * DestroyTriggerExecutor constructor
		 * @param DatabaseAdapter $connection Connected engine the binding is dropped from
		 * @param EntityStore $entityStore Entity metadata
		 * @param PlatformCapabilitiesInterface $platform Connected engine
		 */
		public function __construct(DatabaseAdapter $connection, EntityStore $entityStore, PlatformCapabilitiesInterface $platform) {
			$this->entityStore = $entityStore;
			$this->connection = $connection;
			$this->platform = $platform;
			$this->ddlRunner = new DdlRunner($this->connection);
		}
		
		/**
		 * Drops the binding; a missing one is an error unless `if exists` is given.
		 * @param AstStatement $statement
		 * @param ExecutionContext $context
		 * @return void
		 * @throws QuelException When the binding is missing (without `if exists`) or the DROP fails
		 * @throws \Throwable
		 */
		public function execute(AstStatement $statement, ExecutionContext $context): void {
			assert($statement instanceof AstDestroyEventBinding);

			$alias = $statement->getAlias();
			$table = $this->entityStore->getMetadata($statement->getRange()->getEntityName())->tableName;
			$triggerName = EventBindingNaming::triggerName($table, $alias);

			if (!$this->connection->triggerExists($table, $triggerName)) {
				if ($statement->isIfExists()) {
					return;
				}

				throw new QuelException("Failed to destroy the binding '{$alias}' on '{$table}': it doesn't exist", 'routine_destruction_error');
			}

			$compiler = new EventBindingCompiler($this->entityStore, $this->platform, $this->connection->getRoutineSchema(), $this->connection);
			$ddl = $compiler->compileDestroy($statement);

			$this->ddlRunner->runTransactionally($ddl, $this->platform, "Failed to destroy the binding '{$alias}' on '{$table}'", 'routine_destruction_error');
		}
	}
