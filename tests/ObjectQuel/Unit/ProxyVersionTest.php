<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\ProxyGenerator\Generator\ProxyCodeGenerator;
	use Quellabs\ObjectQuel\Tests\Fixtures\ProxyMethodEntities\ProxyMethodKindsEntity;

	/**
	 * Generated proxies carry the generator version, and cached proxies of another version are regenerated.
	 */
	class ProxyVersionTest extends TestCase {

		/** @var string Temporary proxy directory for this test */
		private string $proxyDir;

		/** @var string Proxy file the file generator writes for the fixture entity */
		private string $proxyFile;

		/**
		 * Creates an empty proxy directory.
		 * @return void
		 */
		protected function setUp(): void {
			require_once __DIR__ . '/../Fixtures/ProxyMethodEntities/ProxyMethodKindsEntity.php';

			$this->proxyDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oq_proxy_version_' . uniqid();
			$this->proxyFile = $this->proxyDir . DIRECTORY_SEPARATOR . 'ProxyMethodKindsEntity.php';

			mkdir($this->proxyDir);
		}

		/**
		 * Removes the proxy directory and its files.
		 * @return void
		 */
		protected function tearDown(): void {
			foreach (glob($this->proxyDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
				unlink($file);
			}

			rmdir($this->proxyDir);
		}

		/**
		 * Generated proxy source states the current generator version.
		 * @return void
		 */
		public function testGeneratedProxyCarriesCurrentVersion(): void {
			$code = (new ProxyCodeGenerator($this->createEntityStore(null)))->makeProxy(
				ProxyMethodKindsEntity::class,
				'Quellabs\ObjectQuel\Tests\Generated\ProxyVersionA'
			);

			self::assertSame(ProxyCodeGenerator::VERSION, ProxyCodeGenerator::readVersion($code));
		}

		/**
		 * Source without a version marker has no version.
		 * @return void
		 */
		public function testSourceWithoutMarkerHasNoVersion(): void {
			self::assertNull(ProxyCodeGenerator::readVersion("<?php\n\nnamespace Old;\n"));
		}

		/**
		 * A cached proxy newer than its entity is still regenerated when its version differs.
		 * @return void
		 */
		public function testProxyOfAnotherVersionIsRegenerated(): void {
			$this->writeProxy("<?php\n// ObjectQuel proxy version " . (ProxyCodeGenerator::VERSION - 1) . "\n\nnamespace Old;\n");

			// Building the entity store runs the file proxy generator
			$this->createEntityStore($this->proxyDir);

			self::assertSame(ProxyCodeGenerator::VERSION, ProxyCodeGenerator::readVersion($this->readProxy()));
		}

		/**
		 * A cached proxy without a version marker is regenerated.
		 * @return void
		 */
		public function testProxyWithoutVersionIsRegenerated(): void {
			$this->writeProxy("<?php\n\nnamespace Old;\n");

			$this->createEntityStore($this->proxyDir);

			self::assertSame(ProxyCodeGenerator::VERSION, ProxyCodeGenerator::readVersion($this->readProxy()));
		}

		/**
		 * A cached proxy of the current version that is newer than its entity is left alone.
		 * @return void
		 */
		public function testCurrentProxyIsKept(): void {
			$current = "<?php\n// ObjectQuel proxy version " . ProxyCodeGenerator::VERSION . "\n\nnamespace Current;\n";
			$this->writeProxy($current);

			$this->createEntityStore($this->proxyDir);

			self::assertSame($current, $this->readProxy());
		}

		/**
		 * Writes a cached proxy file dated after the entity file, so only its version can make it stale.
		 * @param string $contents
		 * @return void
		 */
		private function writeProxy(string $contents): void {
			file_put_contents($this->proxyFile, $contents);
			touch($this->proxyFile, time() + 3600);
		}

		/**
		 * Reads the cached proxy file.
		 * @return string
		 */
		private function readProxy(): string {
			clearstatcache();

			$contents = file_get_contents($this->proxyFile);
			self::assertIsString($contents);
			return $contents;
		}

		/**
		 * Creates an entity store for the fixture entities.
		 * @param string|null $proxyDir Proxy directory, or null for runtime proxies
		 * @return EntityStore
		 */
		private function createEntityStore(?string $proxyDir): EntityStore {
			$configuration = new Configuration();
			$configuration->setEntityPath(__DIR__ . '/../Fixtures/ProxyMethodEntities');
			$configuration->setEntityNameSpace('Quellabs\ObjectQuel\Tests\Fixtures\ProxyMethodEntities');
			$configuration->setUseMetadataCache(false);
			$configuration->setProxyDir($proxyDir);

			return new EntityStore($configuration);
		}
	}
