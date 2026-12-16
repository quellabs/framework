<?php

	namespace Quellabs\ObjectQuel\Tests\Support;

	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilitiesInterface;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\RoutineCompiler;

	/**
	 * Builds an offline RoutineCompiler from a test EntityManager's collaborators.
	 */
	class RoutineCompilerFactory {

		/**
		 * Creates a routine compiler for the given target platform.
		 * @param EntityManager $entityManager Supplies the connection, metadata, unit of work and configuration
		 * @param PlatformCapabilitiesInterface $platform Target engine
		 * @param string|null $routineSchema Schema that qualifies routine names, or null for none
		 * @return RoutineCompiler
		 */
		public static function create(EntityManager $entityManager, PlatformCapabilitiesInterface $platform, ?string $routineSchema): RoutineCompiler {
			return new RoutineCompiler(
				$entityManager->getConnection(),
				$entityManager->getEntityStore(),
				$entityManager->getUnitOfWork(),
				$entityManager->getConfiguration(),
				$platform,
				$routineSchema
			);
		}
	}
