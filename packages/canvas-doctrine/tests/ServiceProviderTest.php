<?php

	namespace Quellabs\CanvasDoctrine\Tests;
	require_once __DIR__ . '/Fixtures/DoctrineTestEntity.php';

	use Doctrine\DBAL\Connection;
	use Doctrine\ORM\EntityManagerInterface;
	use Doctrine\ORM\Proxy\ProxyFactory;
	use PHPUnit\Framework\TestCase;
	use Quellabs\CanvasDoctrine\ServiceProvider;
	use Symfony\Component\Cache\Adapter\ArrayAdapter;
	use Symfony\Component\Cache\Adapter\FilesystemAdapter;

	/**
	 * Verifies the one connection and shared manager contract.
	 */
	class ServiceProviderTest extends TestCase {
		/**
		 * Resolves one manager and uses it to persist an entity.
		 * @return void
		 */
		public function testSingleManagerAndConnection(): void {
			$provider = new ServiceProvider();
			$provider->setConfig(['entity_paths' => [__DIR__], 'connection' => ['driver' => 'pdo_sqlite', 'memory' => true]]);
			$manager = $provider->createInstance(EntityManagerInterface::class, [], []);
			$this->assertSame($manager, $provider->createInstance(EntityManagerInterface::class, [], []));
			$this->assertSame($manager->getConnection(), $provider->createInstance(Connection::class, [], []));
			if (!$manager->getConfiguration()->isNativeLazyObjectsEnabled()) {
				$this->assertSame(
					\Quellabs\Support\ComposerUtils::getProjectRoot() . '/storage/doctrine/proxies',
					$manager->getConfiguration()->getProxyDir()
				);
				$this->assertSame(ProxyFactory::AUTOGENERATE_FILE_NOT_EXISTS, $manager->getConfiguration()->getAutoGenerateProxyClasses());
			}

			$manager->getConnection()->executeStatement('CREATE TABLE DoctrineTestEntity (id INTEGER PRIMARY KEY)');
			$entity = new DoctrineTestEntity(7);
			$manager->persist($entity);
			$manager->flush();
			$manager->clear();
			$this->assertInstanceOf(DoctrineTestEntity::class, $manager->find(DoctrineTestEntity::class, 7));
			$manager->clear();

			$this->assertInstanceOf(DoctrineTestEntity::class, $manager->getReference(DoctrineTestEntity::class, 7));
			if (!$manager->getConfiguration()->isNativeLazyObjectsEnabled()) {
				$this->assertFileExists($manager->getConfiguration()->getProxyDir() . '/__CG__QuellabsCanvasDoctrineTestsDoctrineTestEntity.php');
			}
		}

		/**
		 * Rejects multiple connection definitions.
		 * @return void
		 */
		public function testRejectsMultipleConnections(): void {
			$provider = new ServiceProvider();
			$provider->setConfig(['connections' => ['first' => [], 'second' => []]]);
			$this->expectException(\InvalidArgumentException::class);
			$provider->createInstance(EntityManagerInterface::class, [], []);
		}

		/**
		 * Rejects configuration values that would silently change behavior.
		 * @return void
		 */
		public function testRejectsStringDevelopmentMode(): void {
			$provider = new ServiceProvider();
			$provider->setConfig(['development_mode' => 'false']);
			$this->expectException(\InvalidArgumentException::class);
			$provider->createInstance(EntityManagerInterface::class, [], []);
		}

		/**
		 * Rejects a list of named connection definitions.
		 * @return void
		 */
		public function testRejectsConnectionList(): void {
			$provider = new ServiceProvider();
			$provider->setConfig(['connection' => [['driver' => 'pdo_sqlite'], ['driver' => 'pdo_mysql']]]);
			$this->expectException(\InvalidArgumentException::class);
			$provider->createInstance(EntityManagerInterface::class, [], []);
		}

		/**
		 * Outside development mode, caches go to the configured directory
		 * instead of whatever APCu/Memcached/Redis extension happens to be loaded.
		 * @return void
		 */
		public function testProductionModeUsesFilesystemCacheInConfiguredDirectory(): void {
			$cacheDir = sys_get_temp_dir() . '/canvas-doctrine-cache-' . bin2hex(random_bytes(4));
			$provider = new ServiceProvider();
			$provider->setConfig(['entity_paths' => [__DIR__], 'cache_dir' => $cacheDir, 'connection' => ['driver' => 'pdo_sqlite']]);
			$manager = $provider->createInstance(EntityManagerInterface::class, [], []);

			$configuration = $manager->getConfiguration();
			$this->assertInstanceOf(FilesystemAdapter::class, $configuration->getMetadataCache());
			$this->assertInstanceOf(FilesystemAdapter::class, $configuration->getQueryCache());
			$this->assertInstanceOf(FilesystemAdapter::class, $configuration->getResultCache());

			$manager->getClassMetadata(DoctrineTestEntity::class);
			$this->assertDirectoryExists($cacheDir . '/doctrine');
		}

		/**
		 * Development mode keeps caches in memory so mapping changes apply at once.
		 * @return void
		 */
		public function testDevelopmentModeUsesInMemoryCache(): void {
			$provider = new ServiceProvider();
			$provider->setConfig(['entity_paths' => [__DIR__], 'development_mode' => true, 'connection' => ['driver' => 'pdo_sqlite']]);
			$manager = $provider->createInstance(EntityManagerInterface::class, [], []);

			$this->assertInstanceOf(ArrayAdapter::class, $manager->getConfiguration()->getMetadataCache());
		}

		/**
		 * Rejects a cache directory that is not a non-empty string.
		 * @return void
		 */
		public function testRejectsEmptyCacheDir(): void {
			$provider = new ServiceProvider();
			$provider->setConfig(['cache_dir' => '']);
			$this->expectException(\InvalidArgumentException::class);
			$provider->createInstance(EntityManagerInterface::class, [], []);
		}
	}
