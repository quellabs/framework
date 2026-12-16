<?php
	
	namespace Quellabs\ObjectQuel\PrimaryKeys\Generators;
	
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\PrimaryKeys\PrimaryKeyGeneratorInterface;
	use Quellabs\Support\Tools;

	/**
	 * Generates UUID v7 primary keys
	 */
	class UuidGenerator implements PrimaryKeyGeneratorInterface {

		/**
		 * Generate a UUID v7 primary key
		 * @param DatabaseAdapter $connection The connection (unused)
		 * @param EntityStore $entityStore Entity metadata (unused)
		 * @param object $entity The entity object (unused)
		 * @param string $property The primary key property being generated (unused — stateless)
		 * @return string A UUID v7 string (e.g., "018f6e3a-7b2c-7000-8000-5e1234567890")
		 * @throws \Exception
		 */
		public function generate(DatabaseAdapter $connection, EntityStore $entityStore, object $entity, string $property): string {
			return Tools::createUUIDv7();
		}
		
	}