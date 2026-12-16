<?php
	
	namespace Quellabs\ObjectQuel\PrimaryKeys;
	
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;

	/**
	 * Interface for primary key generation strategies
	 */
	interface PrimaryKeyGeneratorInterface {

		/**
		 * Generate a primary key for the given entity
		 * @param DatabaseAdapter $connection The connection the entity is written to
		 * @param EntityStore $entityStore Entity metadata
		 * @param object $entity The entity object for which to generate a primary key
		 * @param string $property The primary key property being generated — matters for a composite key, where each component is generated independently
		 * @return mixed The generated primary key value, or null if the database should handle key generation
		 */
		public function generate(DatabaseAdapter $connection, EntityStore $entityStore, object $entity, string $property): mixed;
	}