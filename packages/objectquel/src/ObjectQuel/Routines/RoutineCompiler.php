<?php

	namespace Quellabs\ObjectQuel\ObjectQuel\Routines;

	use Quellabs\ObjectQuel\Capabilities\PlatformCapabilitiesInterface;
	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\DatabaseAdapter\DatabaseAdapter;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\Exception\EntityResolutionException;
	use Quellabs\ObjectQuel\Exception\QuelException;
	use Quellabs\ObjectQuel\Exception\SemanticException;
	use Quellabs\ObjectQuel\Exception\TransformationException;
	use Quellabs\ObjectQuel\Execution\Helpers\RoutineCallTyper;
	use Quellabs\ObjectQuel\ObjectQuel\Ast\AstRoutineDefinition;
	use Quellabs\ObjectQuel\ObjectQuel\Lexer;
	use Quellabs\ObjectQuel\ObjectQuel\LexerException;
	use Quellabs\ObjectQuel\ObjectQuel\Parser;
	use Quellabs\ObjectQuel\ObjectQuel\ParserException;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\Lowering\MysqlRoutineLowering;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\Lowering\PostgresRoutineLowering;
	use Quellabs\ObjectQuel\ObjectQuel\Routines\Lowering\SqlServerRoutineLowering;
	use Quellabs\ObjectQuel\UnitOfWork;

	/**
	 * Compiles EQUEL routine source (`define function ...`) to the target
	 * engine's CREATE FUNCTION/PROCEDURE statement. The target need not be the
	 * connected engine; routines compile ahead of time.
	 */
	class RoutineCompiler {

		private DatabaseAdapter $connection;
		private EntityStore $entityStore;
		private UnitOfWork $unitOfWork;
		private Configuration $configuration;
		private PlatformCapabilitiesInterface $platform;

		/** @var string|null Schema that qualifies routine names, or null for none */
		private ?string $routineSchema;
		private ?RoutineCallTyper $routineCallTyper;

		/**
		 * Initializes the routine compiler for the target platform.
		 * @param DatabaseAdapter $connection Connected engine, used by the version value handler
		 * @param EntityStore $entityStore Entity metadata
		 * @param UnitOfWork $unitOfWork Used by the version value handler
		 * @param Configuration $configuration Supplies the collation and default retrieve window size
		 * @param PlatformCapabilitiesInterface $platform Target engine
		 * @param string|null $routineSchema Schema that qualifies routine names, or null for none
		 * @param RoutineCallTyper|null $routineCallTyper Catalog lookup for live compilation; null for offline compilation
		 */
		public function __construct(
			DatabaseAdapter $connection,
			EntityStore $entityStore,
			UnitOfWork $unitOfWork,
			Configuration $configuration,
			PlatformCapabilitiesInterface $platform,
			?string $routineSchema,
			?RoutineCallTyper $routineCallTyper = null
		) {
			$this->connection = $connection;
			$this->entityStore = $entityStore;
			$this->unitOfWork = $unitOfWork;
			$this->configuration = $configuration;
			$this->platform = $platform;
			$this->routineSchema = $routineSchema;
			$this->routineCallTyper = $routineCallTyper;
		}

		/**
		 * Parses, analyzes and lowers one routine.
		 * @param string $source Routine source containing one `define function`
		 * @return list<string> Statements to run in order; the first creates the routine, any later ones attach its metadata
		 * @throws LexerException|ParserException|\ReflectionException
		 * @throws SemanticException|EntityResolutionException|TransformationException|QuelException
		 */
		public function compile(string $source): array {
			$ast = (new Parser(new Lexer($source), $this->entityStore))->parse();

			if (!$ast instanceof AstRoutineDefinition) {
				throw new ParserException("A routine source must contain exactly one 'define function'.");
			}

			return $this->compileRoutine($ast);
		}

		/**
		 * Analyzes and lowers an already parsed routine.
		 * @param AstRoutineDefinition $routine Routine parsed from a `define function` source
		 * @return list<string> Statements to run in order; the first creates the routine, any later ones attach its metadata
		 * @throws SemanticException|EntityResolutionException|TransformationException|QuelException
		 */
		public function compileRoutine(AstRoutineDefinition $routine): array {
			(new RoutineAnalyzer($this->entityStore))->analyze($routine);

			return $this->lower($routine);
		}

		/**
		 * Compiles an analyzed routine into ordered database statements.
		 * @param AstRoutineDefinition $routine Routine that passed RoutineAnalyzer
		 * @return list<string> Statements to run in order; the first creates the routine, any later ones attach its metadata
		 * @throws SemanticException|EntityResolutionException|TransformationException|QuelException
		 */
		public function lower(AstRoutineDefinition $routine): array {
			$this->routineCallTyper?->typeCalls($routine, true);
			$statements = new RoutineStatementCompiler(
				$this->connection,
				$this->entityStore,
				$this->unitOfWork,
				$this->configuration,
				$this->platform,
				$this->routineSchema,
				(bool)$routine->getDirective('ignoreSoftDelete')
			);

			$lowering = match ($this->platform->getDatabaseType()) {
				'pgsql' => new PostgresRoutineLowering($this->entityStore, $statements),
				'sqlsrv' => new SqlServerRoutineLowering($this->entityStore, $statements),
				'mysql', 'mariadb' => new MysqlRoutineLowering($this->entityStore, $statements, $this->configuration->getCollation()),
				default => throw new QuelException("Routines can't be compiled for '{$this->platform->getDatabaseType()}'."),
			};

			return $lowering->lower($routine);
		}
	}
