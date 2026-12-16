<?php
	
	namespace Quellabs\ObjectQuel\PrimaryKeys\Generators;
	
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\PrimaryKeys\PrimaryKeyGeneratorInterface;

	/**
	 * IdentityGenerator class for handling auto-incrementing primary keys
	 */
	class IdentityGenerator implements PrimaryKeyGeneratorInterface {

		/**
		 * Generate a new primary key for the given entity
		 * @param DatabaseAdapter $connection The connection (unused)
		 * @param EntityStore $entityStore Entity metadata (unused)
		 * @param object $entity The entity object for which to generate a primary key
		 * @param string $property The primary key property being generated (unused — the database assigns it)
		 * @return null Always returns null for auto-incrementing keys
		 */
		public function generate(DatabaseAdapter $connection, EntityStore $entityStore, object $entity, string $property): null {
			// For auto-incrementing primary keys, we return null
			// This allows the database to automatically assign the next available ID
			return null;
		}
	}