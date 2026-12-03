<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\Tests\ObjectQuelTestCase;
	use Quellabs\ObjectQuel\Tests\Support\SqliteTestEnvironment;

	/**
	 * ObjectQuelTestCase that always runs against the shared SQLite test database,
	 * whichever PHPUnit configuration is active.
	 */
	abstract class SqliteObjectQuelTestCase extends ObjectQuelTestCase {

		/**
		 * Returns the shared SQLite test EntityManager.
		 * @return EntityManager
		 */
		protected function entityManager(): EntityManager {
			return SqliteTestEnvironment::entityManager();
		}
	}
