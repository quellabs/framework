<?php

	namespace Quellabs\ObjectQuel\Finder;

	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\Exception\EntityNotFoundException;
	use Quellabs\ObjectQuel\Exception\EntityResolutionException;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Execution\LoggingQueryExecutor;
	use Quellabs\ObjectQuel\Execution\QueryExecutor;
	use Quellabs\ObjectQuel\Execution\ResultProcessor;
	use Quellabs\ObjectQuel\OrmException;
	use Quellabs\ObjectQuel\ProxyGenerator\ProxyInterface;
	use Quellabs\ObjectQuel\UnitOfWork;

	/**
	 * Looks up entities by primary key or by property values, through the identity map
	 * where possible and otherwise with a logged `retrieve` query.
	 */
	class EntityFinder {

		/** @var LoggingQueryExecutor Executes the lookup queries, so lazy loads are logged like any other query */
		private LoggingQueryExecutor $queryExecutor;

		/** @var UnitOfWork Identity map consulted before querying */
		private UnitOfWork $unitOfWork;

		/** @var EntityStore Entity metadata */
		private EntityStore $entityStore;

		/** @var QueryBuilder Builds the lookup queries */
		private QueryBuilder $queryBuilder;

		/**
		 * EntityFinder constructor
		 * @param QueryExecutor $queryExecutor Runs the lookup queries
		 * @param UnitOfWork $unitOfWork
		 * @param EntityStore $entityStore
		 * @param Configuration $configuration Supplies the query logging settings
		 */
		public function __construct(QueryExecutor $queryExecutor, UnitOfWork $unitOfWork, EntityStore $entityStore, Configuration $configuration) {
			$this->queryExecutor = new LoggingQueryExecutor($queryExecutor, $configuration);
			$this->unitOfWork = $unitOfWork;
			$this->entityStore = $entityStore;
			$this->queryBuilder = new QueryBuilder($entityStore);
		}

		/**
		 * Finds an entity by primary key; a composite key takes an array keyed by property name.
		 * Soft-deleted rows are found too, since the caller asked for this entity by identity.
		 * @template T of object
		 * @param class-string<T> $entityType The fully qualified class name of the entity
		 * @param int|string|array<string, int|string> $primaryKey The primary key of the entity
		 * @return T|null The found entity or null if not found
		 * @throws EntityResolutionException If the entity cannot be instantiated or hydrated
		 * @throws \InvalidArgumentException If $primaryKey is incomplete, unknown, or malformed
		 * @throws QuelException If the underlying query fails
		 */
		public function find(string $entityType, int|string|array $primaryKey): ?object {
			// An unknown, missing or null component fails here rather than querying with a partial key
			$primaryKeys = $this->entityStore->getMetadata($entityType)->normalizeIdentifier($primaryKey);

			// An initialized entity in the identity map needs no query
			$existingEntity = $this->unitOfWork->findEntity($entityType, $primaryKeys);

			if (
				$existingEntity !== null &&
				!($existingEntity instanceof ProxyInterface && !$existingEntity->isInitialized())
			) {
				/** @var T $existingEntity */
				return $existingEntity;
			}

			/** @var array<int, T> $entities */
			$entities = $this->fetchByPrimaryKey($entityType, $primaryKeys);
			return $entities[0] ?? null;
		}

		/**
		 * Reloads a managed entity from the database, discarding its unflushed changes.
		 * Its relations are loaded again too: eager ones now, lazy ones on first access.
		 * @param object $entity
		 * @return void
		 * @throws EntityNotFoundException If the entity's row no longer exists
		 * @throws EntityResolutionException
		 * @throws OrmException If the entity is not managed, not yet inserted, or scheduled for removal
		 * @throws QuelException
		 */
		public function refresh(object $entity): void {
			// Mark the entity, so the hydrator overwrites it
			$entityType = $this->entityStore->normalizeEntityClass($entity);
			$primaryKeys = $this->unitOfWork->beginRefresh($entity);

			// Query its row. Like find(), this also matches a soft-deleted one
			try {
				$entities = $this->fetchByPrimaryKey($entityType, $primaryKeys);
			} finally {
				$this->unitOfWork->endRefresh();
			}

			// No result means the row was deleted
			if ($entities === []) {
				throw new EntityNotFoundException("Cannot refresh {$entityType}: its row no longer exists.");
			}
		}

		/**
		 * Finds the entities whose properties match the given values.
		 * @template T of object
		 * @param class-string<T> $entityType The fully qualified class name of the entity
		 * @param array<string, mixed> $searchData Property names and values to filter by
		 * @param array<string, string>|null $sortBy Property names and sort directions
		 * @param bool $ignoreSoftDelete When true, also matches soft-deleted rows
		 * @return T[] The found entities
		 * @throws QuelException
		 * @throws EntityResolutionException
		 */
		public function findBy(string $entityType, array $searchData, ?array $sortBy = null, bool $ignoreSoftDelete = false): array {
			$flags = $ignoreSoftDelete ? ['ignoreSoftDelete'] : [];
			$query = $this->queryBuilder->prepareQuery($entityType, $searchData, $sortBy, $flags);

			// Null-valued keys become "is_null(main.{key})" in $query, with no placeholder to bind
			$boundParameters = array_filter($searchData, static fn(mixed $value): bool => $value !== null);

			/** @var T[] $entities */
			$entities = $this->fetchMainEntities($query, $boundParameters);
			return $entities;
		}

		/**
		 * Finds the first entity whose properties match the given values.
		 * @template T of object
		 * @param class-string<T> $entityType The fully qualified class name of the entity
		 * @param array<string, mixed> $searchData Property names and values to filter by
		 * @param array<string, string>|null $sortBy Property names and sort directions
		 * @param bool $ignoreSoftDelete When true, also matches soft-deleted rows
		 * @return T|null The found entity or null if not found
		 * @throws QuelException
		 * @throws EntityResolutionException
		 */
		public function findOneBy(string $entityType, array $searchData, ?array $sortBy = null, bool $ignoreSoftDelete = false): ?object {
			$results = $this->findBy($entityType, $searchData, $sortBy, $ignoreSoftDelete);
			return $results[0] ?? null;
		}

		/**
		 * Queries an entity by its normalized primary key, bypassing the identity map.
		 * Soft-deleted rows are matched too.
		 * @param string $entityType Fully qualified entity class name
		 * @param array<string, mixed> $primaryKeys Normalized primary key values keyed by property name
		 * @return array<int, mixed>
		 * @throws QuelException
		 * @throws EntityResolutionException
		 */
		private function fetchByPrimaryKey(string $entityType, array $primaryKeys): array {
			$query = $this->queryBuilder->prepareQuery($entityType, $primaryKeys, null, ['ignoreSoftDelete']);
			return $this->fetchMainEntities($query, $primaryKeys);
		}

		/**
		 * Runs a lookup query and returns the distinct entities in its 'main' column.
		 * @param string $query
		 * @param array<string, mixed> $parameters
		 * @return array<int, mixed>
		 * @throws QuelException
		 */
		private function fetchMainEntities(string $query, array $parameters): array {
			$result = $this->queryExecutor->executeQuery($query, $parameters);

			if ($result === null) {
				return [];
			}

			$rows = [];

			while ($row = $result->fetchRow()) {
				$rows[] = $row;
			}

			return ResultProcessor::deDuplicateObjects(array_column($rows, 'main'));
		}
	}
