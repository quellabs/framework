<?php

	namespace Quellabs\Canvas\Tests;

	use PHPUnit\Framework\TestCase;
	use Quellabs\AnnotationReader\AnnotationReader;
	use Quellabs\Canvas\Annotations\Route;
	use Quellabs\Canvas\Cache\Drivers\FileCache;
	use Quellabs\Canvas\Routing\AnnotationResolver;
	use Quellabs\Canvas\Sculpt\RoutesCacheClearCommand;
	use Quellabs\Contracts\Cache\CacheInterface;
	use Quellabs\Contracts\Discovery\ProviderInterface;
	use Quellabs\Contracts\IO\ConsoleInput;
	use Quellabs\Contracts\IO\ConsoleOutput;
	use Quellabs\Sculpt\ConfigurationManager;

	/**
	 * Tests routes:clear-cache with its annotation reader and route cache
	 * replaced, so the suite never touches this repository's own caches.
	 */
	class RoutesCacheClearCommandTest extends TestCase {

		/**
		 * The command, using the given reader and route cache.
		 * @param ConsoleOutput $output
		 * @param AnnotationReader $reader
		 * @param CacheInterface $routeCache
		 * @return RoutesCacheClearCommand
		 */
		private function makeCommand(ConsoleOutput $output, AnnotationReader $reader, CacheInterface $routeCache): RoutesCacheClearCommand {
			return new class($this->createStub(ConsoleInput::class), $output, $this->createStub(ProviderInterface::class), $reader, $routeCache) extends RoutesCacheClearCommand {
				private AnnotationReader $testReader;
				private CacheInterface $testRouteCache;

				/**
				 * @param ConsoleInput $input
				 * @param ConsoleOutput $output
				 * @param ProviderInterface $provider
				 * @param AnnotationReader $reader
				 * @param CacheInterface $routeCache
				 */
				public function __construct(ConsoleInput $input, ConsoleOutput $output, ProviderInterface $provider, AnnotationReader $reader, CacheInterface $routeCache) {
					parent::__construct($input, $output, $provider);
					$this->testReader = $reader;
					$this->testRouteCache = $routeCache;
				}

				/**
				 * @return AnnotationReader
				 */
				protected function annotationReader(): AnnotationReader {
					return $this->testReader;
				}

				/**
				 * @return CacheInterface
				 */
				protected function routeCache(): CacheInterface {
					return $this->testRouteCache;
				}
			};
		}

		/**
		 * @return void
		 */
		public function testSignatureIsRoutesClearCache(): void {
			$command = $this->makeCommand($this->createStub(ConsoleOutput::class), $this->createStub(AnnotationReader::class), $this->createStub(CacheInterface::class));

			$this->assertSame('routes:clear-cache', $command->getSignature());
		}

		/**
		 * @return void
		 */
		public function testClearsTheRouteAnnotationsAndFlushesTheCompiledRoutes(): void {
			$reader = $this->createMock(AnnotationReader::class);
			$reader->expects($this->once())->method('clearCacheByAnnotationClass')->with(Route::class);

			$routeCache = $this->createMock(CacheInterface::class);
			$routeCache->expects($this->once())->method('flush')->willReturn(true);

			$output = $this->createMock(ConsoleOutput::class);
			$output->expects($this->once())->method('success')->with('Routes cache cleared');

			$this->assertSame(0, $this->makeCommand($output, $reader, $routeCache)->execute(new ConfigurationManager([])));
		}

		/**
		 * @return void
		 */
		public function testReportsAFailedFlush(): void {
			$routeCache = $this->createStub(CacheInterface::class);
			$routeCache->method('flush')->willReturn(false);

			$output = $this->createMock(ConsoleOutput::class);
			$output->expects($this->once())->method('error')->with('Could not clear the compiled routes');
			$output->expects($this->never())->method('success');

			$this->assertSame(1, $this->makeCommand($output, $this->createStub(AnnotationReader::class), $routeCache)->execute(new ConfigurationManager([])));
		}

		/**
		 * The command must flush the very cache AnnotationResolver writes the
		 * compiled routes to: a FileCache under the resolver's namespace.
		 * @return void
		 */
		public function testDefaultRouteCacheIsTheResolversCache(): void {
			$command = new class($this->createStub(ConsoleInput::class), $this->createStub(ConsoleOutput::class), $this->createStub(ProviderInterface::class)) extends RoutesCacheClearCommand {
				/**
				 * @return CacheInterface
				 */
				public function exposedRouteCache(): CacheInterface {
					return $this->routeCache();
				}
			};

			$routeCache = $command->exposedRouteCache();

			$this->assertInstanceOf(FileCache::class, $routeCache);
			$this->assertSame(AnnotationResolver::ROUTE_CACHE_NAMESPACE, $routeCache->getNamespace());
		}
	}
