<?php
	
	namespace Quellabs\ObjectQuel\ProxyGenerator\Generator;
	
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\Exception\EntityResolutionException;
	
	/**
	 * Generates and maintains proxy files on disk.
	 * Scans entity paths, detects stale proxies, and writes refreshed files
	 * with per-entity locking to handle concurrent PHP-FPM workers safely.
	 */
	class FileProxyGenerator implements ProxyGeneratorInterface {

		/** @var string File in the proxy directory recording the generator version all its proxies were checked against */
		private const string VERSION_STAMP_FILE = '.proxy-version';

		/** The entity store, used to check entity registration and normalize names. */
		private EntityStore $entityStore;
		
		/** Shared code generator for building proxy source. */
		private ProxyCodeGenerator $codeGenerator;
		
		/**
		 * List of filesystem paths to scan for entity source files.
		 * @var string[]
		 */
		private array $servicesPaths;
		
		/** Absolute path to the directory where proxy files are written. */
		private string $proxyPath;
		
		/** Namespace to use for generated proxy classes. */
		private string $proxyNamespace;

		/** @var int|null Modification time of a current version stamp, or null when the stamp is missing or of another version */
		private ?int $versionStampTime;

		/** @var bool True once this boot has checked or rewritten a proxy not covered by the stamp */
		private bool $stampNeedsRefresh = false;

		/**
		 * Brings every entity's proxy file up to date, then records the generator version checked against.
		 * @param EntityStore $entityStore
		 * @param ProxyCodeGenerator $codeGenerator
		 * @param string[] $servicesPaths
		 * @param string $proxyPath
		 * @param string $proxyNamespace
		 * @throws EntityResolutionException
		 * @throws \RuntimeException When a proxy of another generator version cannot be regenerated
		 */
		public function __construct(
			EntityStore        $entityStore,
			ProxyCodeGenerator $codeGenerator,
			array              $servicesPaths,
			string             $proxyPath,
			string             $proxyNamespace
		) {
			$this->entityStore = $entityStore;
			$this->codeGenerator = $codeGenerator;
			$this->servicesPaths = $servicesPaths;
			$this->proxyPath = $proxyPath;
			$this->proxyNamespace = $proxyNamespace;
			
			$this->createProxyPathIfNotPresent();
			$this->versionStampTime = $this->readCurrentVersionStampTime();
			$this->initializeProxies();

			// Re-stamp so later boots skip the proxies checked now. A read-only directory is checked on every boot instead
			if (($this->versionStampTime === null || $this->stampNeedsRefresh) && is_writable($this->proxyPath)) {
				$this->writeVersionStamp();
			}
		}
		
		/**
		 * Returns the filesystem path of the proxy file for the given entity.
		 * @param string $targetEntity Fully-qualified entity class name
		 * @return string Absolute path to the proxy file
		 * @throws EntityResolutionException
		 */
		public function getProxyFilePath(string $targetEntity): string {
			$normalizedEntity = $this->entityStore->normalizeEntityClass($targetEntity);
			$shortClassName = $this->codeGenerator->getClassNameWithoutNamespace($normalizedEntity);
			return $this->proxyPath . DIRECTORY_SEPARATOR . $shortClassName . '.php';
		}
		
		/**
		 * Returns the fully-qualified proxy class name for the given entity.
		 * @param string $entityClass Fully-qualified entity class name
		 * @return string Fully-qualified proxy class name
		 */
		public function getProxyClass(string $entityClass): string {
			return $this->proxyNamespace . '\\' . $this->codeGenerator->getClassNameWithoutNamespace($entityClass);
		}
		
		/**
		 * Create the proxy directory if it is missing.
		 * Throws a RuntimeException if the directory cannot be created.
		 * @return void
		 */
		private function createProxyPathIfNotPresent(): void {
			if (is_dir($this->proxyPath)) {
				return;
			}
			
			if (!mkdir($this->proxyPath, 0755, true) && !is_dir($this->proxyPath)) {
				throw new \RuntimeException("Cannot create proxy directory: {$this->proxyPath}");
			}
		}
		
		/**
		 * Scans all entity paths, generates or refreshes proxy files for any entity
		 * whose proxy is missing, older than the source file, or of another generator version.
		 * @return void
		 * @throws EntityResolutionException
		 * @throws \RuntimeException When a proxy of another generator version cannot be regenerated
		 */
		private function initializeProxies(): void {
			foreach ($this->servicesPaths as $servicesPath) {
				// Skip paths that don't exist — the configuration may list directories
				// that are valid in production but absent in other environments.
				if (!is_dir($servicesPath)) {
					continue;
				}
				
				$entityFiles = scandir($servicesPath);
				
				foreach ($entityFiles as $fileName) {
					// Ignore directories, dot-files, and anything that isn't a PHP source file.
					if (!$this->isPHPFile($fileName)) {
						continue;
					}
					
					// Derive the FQCN from the file's namespace and class declarations.
					$entityFilePath = $servicesPath . DIRECTORY_SEPARATOR . $fileName;
					
					// Use the filepath to construct an entity namespace
					$entityName = $this->constructEntityName($entityFilePath);
					
					// resolveEntityClass throws an exception when the entity does not lead to an actual object
					$entityName = $this->entityStore->normalizeEntityClass($entityName);
					
					// Only generate proxies for classes the entity store actually knows about.
					// Plain PHP files in the entity directory that aren't mapped entities are skipped.
					if (!$this->entityStore->exists($entityName)) {
						continue;
					}
					
					// Skip files whose proxy is already up to date, avoiding unnecessary I/O.
					if (!$this->isOutdated($entityFilePath)) {
						continue;
					}

					$this->regenerateProxy($entityName, $entityFilePath, $fileName);
					$this->assertNotOfAnotherVersion($fileName);
				}
			}
		}

		/**
		 * Writes a fresh proxy file for an entity, under a per-entity lock. A failure to lock or write
		 * is logged, since a stale proxy of the current version still works.
		 * @param class-string $entityName Fully-qualified entity class name
		 * @param string $entityFilePath Full path to the entity source file
		 * @param string $fileName File name shared by the entity and its proxy
		 * @return void
		 */
		private function regenerateProxy(string $entityName, string $entityFilePath, string $fileName): void {
			// Use a per-entity lock file to serialise proxy generation across
			// concurrent processes (e.g. multiple PHP-FPM workers on first boot).
			$lockFile = $this->proxyPath . DIRECTORY_SEPARATOR . $fileName . '.lock';
			$lockHandle = fopen($lockFile, 'c+');

			if ($lockHandle === false) {
				error_log("FileProxyGenerator: Could not create lock file for entity: {$fileName}");
				return;
			}

			try {
				if (flock($lockHandle, LOCK_EX)) {
					// Double-check after acquiring the lock — another process may have
					// already regenerated the proxy while we were waiting.
					if ($this->isOutdated($entityFilePath)) {
						$this->writeProxy($entityName, $fileName);
					}

					flock($lockHandle, LOCK_UN);
				} else {
					error_log("FileProxyGenerator: Could not acquire exclusive lock for entity: {$fileName}");
				}
			} finally {
				// Always release the file handle and remove the lock file,
				// even if an exception is thrown during proxy generation.
				fclose($lockHandle);
				@unlink($lockFile);
			}
		}

		/**
		 * Writes the proxy source for an entity and drops any compiled copy from OPcache,
		 * which would otherwise keep serving the old class when timestamp validation is off.
		 * @param class-string $entityName Fully-qualified entity class name
		 * @param string $fileName File name shared by the entity and its proxy
		 * @return void
		 */
		private function writeProxy(string $entityName, string $fileName): void {
			$proxyFilePath = $this->proxyPath . DIRECTORY_SEPARATOR . $fileName;
			$proxyContents = $this->codeGenerator->makeProxy($entityName, $this->proxyNamespace);

			if (file_put_contents($proxyFilePath, $proxyContents) === false) {
				error_log("FileProxyGenerator: Failed to write proxy file: {$proxyFilePath}");
				return;
			}

			$this->stampNeedsRefresh = true;

			if (function_exists('opcache_invalidate')) {
				opcache_invalidate($proxyFilePath, true);
			}
		}

		/**
		 * Throws when an entity's proxy file is still of another generator version, as its
		 * constructor no longer matches and the first lazy load would fail with a TypeError.
		 * @param string $fileName File name shared by the entity and its proxy
		 * @return void
		 * @throws \RuntimeException
		 */
		private function assertNotOfAnotherVersion(string $fileName): void {
			$proxyFilePath = $this->proxyPath . DIRECTORY_SEPARATOR . $fileName;

			if (!file_exists($proxyFilePath) || $this->hasCurrentVersion($proxyFilePath)) {
				return;
			}

			throw new \RuntimeException(
				"Proxy file {$proxyFilePath} was generated by another ObjectQuel version and could not be " .
				"regenerated. Make {$this->proxyPath} writable, or clear it so the proxies are regenerated."
			);
		}
		
		/**
		 * Returns true if $fileName has a .php extension.
		 * @param string $fileName
		 * @return bool
		 */
		private function isPHPFile(string $fileName): bool {
			return pathinfo($fileName, PATHINFO_EXTENSION) === 'php';
		}
		
		/**
		 * Returns true if the proxy file for the given entity source file is missing, older
		 * than the source file, or written by a different version of the proxy generator.
		 * A proxy that predates a current version stamp was already checked, so only newer ones are read.
		 * @param string $entityFilePath Full path to the entity source file
		 * @return bool
		 */
		private function isOutdated(string $entityFilePath): bool {
			$proxyFilePath = $this->proxyPath . DIRECTORY_SEPARATOR . basename($entityFilePath);

			if (!file_exists($proxyFilePath)) {
				return true;
			}

			$proxyTime = filemtime($proxyFilePath);

			if (filemtime($entityFilePath) > $proxyTime) {
				return true;
			}

			if ($this->versionStampTime !== null && $proxyTime <= $this->versionStampTime) {
				return false;
			}

			$this->stampNeedsRefresh = true;

			return !$this->hasCurrentVersion($proxyFilePath);
		}

		/**
		 * Returns true if the proxy file was written by the current proxy generator version.
		 * @param string $proxyFilePath Full path to the proxy file
		 * @return bool
		 */
		private function hasCurrentVersion(string $proxyFilePath): bool {
			// The version marker sits on the line after the opening tag
			$header = file_get_contents($proxyFilePath, false, null, 0, 256);
			return $header !== false && ProxyCodeGenerator::readVersion($header) === ProxyCodeGenerator::VERSION;
		}

		/**
		 * Returns the modification time of the proxy directory's version stamp when it records
		 * the current generator version, or null otherwise.
		 * @return int|null
		 */
		private function readCurrentVersionStampTime(): ?int {
			$stampFile = $this->proxyPath . DIRECTORY_SEPARATOR . self::VERSION_STAMP_FILE;

			if (!is_file($stampFile)) {
				return null;
			}

			$contents = file_get_contents($stampFile);
			$stampTime = filemtime($stampFile);

			if ($contents === false || $stampTime === false || trim($contents) !== (string)ProxyCodeGenerator::VERSION) {
				return null;
			}

			return $stampTime;
		}

		/**
		 * Records that every proxy in the directory has been checked against the current generator version.
		 * A failed write only costs a fresh check on the next boot.
		 * @return void
		 */
		private function writeVersionStamp(): void {
			$stampFile = $this->proxyPath . DIRECTORY_SEPARATOR . self::VERSION_STAMP_FILE;

			if (file_put_contents($stampFile, (string)ProxyCodeGenerator::VERSION) === false) {
				error_log("FileProxyGenerator: Failed to write proxy version stamp: {$stampFile}");
			}
		}
		
		/**
		 * Derives the fully-qualified class name from a PHP source file by reading its
		 * namespace and class declarations. Falls back to the bare filename on failure.
		 * @param string $entityFilePath Full path to the entity source file
		 * @return string
		 */
		private function constructEntityName(string $entityFilePath): string {
			$fileContents = file_get_contents($entityFilePath);
			
			if ($fileContents === false) {
				return basename($entityFilePath, '.php');
			}
			
			$namespace = $this->extractNamespaceFromFile($fileContents);
			$className = $this->extractClassNameFromFile($fileContents);
			
			if ($namespace !== null && $className !== null) {
				return $namespace . '\\' . $className;
			}
			
			return basename($entityFilePath, '.php');
		}
		
		/**
		 * Extracts the namespace declaration from PHP file contents.
		 * @param string $fileContent
		 * @return string|null
		 */
		private function extractNamespaceFromFile(string $fileContent): ?string {
			if (preg_match('/namespace\s+([^;]+);/', $fileContent, $matches)) {
				return trim($matches[1]);
			}
			
			return null;
		}
		
		/**
		 * Extracts the first class name declared in the PHP file contents.
		 * @param string $fileContent
		 * @return string|null
		 */
		private function extractClassNameFromFile(string $fileContent): ?string {
			if (preg_match('/class\s+([a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*)\s*(?:extends|implements|\{)/', $fileContent, $matches)) {
				return trim($matches[1]);
			}
			
			return null;
		}
	}