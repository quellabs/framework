<?php

	namespace Quellabs\ObjectQuel\Persistence;

	use Quellabs\ObjectQuel\Exception\EntityResolutionException;
	use Quellabs\ObjectQuel\Execution\LoggingQueryExecutor;
	use Quellabs\ObjectQuel\OrmException;
	use Quellabs\ObjectQuel\UnitOfWork;

	/**
	 * Writes single entities to the database, on behalf of UnitOfWork::commit().
	 */
	class EntityPersister {

		/** @var InsertPersister Inserts new entities */
		private InsertPersister $insertPersister;

		/** @var UpdatePersister Updates changed entities */
		private UpdatePersister $updatePersister;

		/** @var DeletePersister Deletes removed entities */
		private DeletePersister $deletePersister;

		/**
		 * EntityPersister constructor
		 * @param UnitOfWork $unitOfWork Supplies entity state, metadata and the connection
		 * @param LoggingQueryExecutor $queryExecutor Executes the generated write statements
		 */
		public function __construct(UnitOfWork $unitOfWork, LoggingQueryExecutor $queryExecutor) {
			$this->insertPersister = new InsertPersister($unitOfWork, $queryExecutor);
			$this->updatePersister = new UpdatePersister($unitOfWork, $queryExecutor);
			$this->deletePersister = new DeletePersister($unitOfWork, $queryExecutor);
		}

		/**
		 * Inserts a new entity.
		 * @param object $entity
		 * @return void
		 * @throws EntityResolutionException
		 * @throws OrmException
		 */
		public function insert(object $entity): void {
			$this->insertPersister->persist($entity);
		}

		/**
		 * Updates a changed entity.
		 * @param object $entity
		 * @return void
		 * @throws EntityResolutionException
		 * @throws OrmException
		 */
		public function update(object $entity): void {
			$this->updatePersister->persist($entity);
		}

		/**
		 * Deletes an entity.
		 * @param object $entity
		 * @param bool $hardDelete When true, forces a real DELETE even if the entity is soft-deletable
		 * @return void
		 * @throws EntityResolutionException
		 * @throws OrmException
		 */
		public function delete(object $entity, bool $hardDelete): void {
			$this->deletePersister->persist($entity, $hardDelete);
		}
	}
