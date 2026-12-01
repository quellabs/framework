<?php

	namespace Quellabs\Canvas\Tests;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\Canvas\Cache\Drivers\FileCache;
	use Quellabs\Support\ComposerUtils;

	/**
	 * FileCache uses its namespace as a plain directory name under
	 * storage/cache, and refuses a namespace that is not one.
	 */
	class FileCacheNamespaceTest extends TestCase {
		private string $cacheDir;

		protected function setUp(): void {
			$this->cacheDir = ComposerUtils::getProjectRoot() . '/storage/cache';
		}

		public function testNamespaceIsThePlainDirectoryName(): void {
			$namespace = 'test-namespace_' . bin2hex(random_bytes(8));
			$cache = new FileCache($namespace);
			$cache->set('key', 'value');

			$this->assertDirectoryExists($this->cacheDir . '/' . $namespace);
			$this->assertSame('value', $cache->get('key'));

			$this->assertTrue($cache->flush());
			$this->assertDirectoryDoesNotExist($this->cacheDir . '/' . $namespace);
		}

		/**
		 * @return array<string, array{string}>
		 */
		public static function invalidNamespaces(): array {
			return [
				'empty'            => [''],
				'path traversal'   => ['../../etc'],
				'slash'            => ['routes/compiled'],
				'backslash'        => ['App\\Entities'],
				'dot'              => ['routes.v2'],
				'space'            => ['my routes'],
				'trailing newline' => ["routes\n"]
			];
		}

		#[DataProvider('invalidNamespaces')]
		public function testANamespaceThatIsNotAPlainDirectoryNameIsRefused(string $namespace): void {
			$this->expectException(\InvalidArgumentException::class);

			new FileCache($namespace);
		}
	}
