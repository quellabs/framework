<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Configuration;
	use Quellabs\ObjectQuel\EntityStore;
	use Quellabs\ObjectQuel\ProxyGenerator\Generator\ProxyCodeGenerator;
	use Quellabs\ObjectQuel\Tests\Fixtures\ProxyMethodEntities\ProxyMethodKindsEntity;

	/**
	 * Proxy generation for an entity with static and final methods. Overriding
	 * either in the proxy is a PHP fatal error when the proxy class loads, so
	 * the generator must leave them to the entity.
	 */
	class ProxyCodeGeneratorMethodKindsTest extends TestCase {

		/**
		 * Generates the proxy source for the fixture entity.
		 * @param string $namespace
		 * @return string
		 */
		private function generate(string $namespace): string {
			require_once __DIR__ . '/../Fixtures/ProxyMethodEntities/ProxyMethodKindsEntity.php';

			$configuration = new Configuration();
			$configuration->setEntityPath(__DIR__ . '/../Fixtures/ProxyMethodEntities');
			$configuration->setEntityNameSpace('Quellabs\ObjectQuel\Tests\Fixtures\ProxyMethodEntities');
			$configuration->setUseMetadataCache(false);

			return (new ProxyCodeGenerator(new EntityStore($configuration)))->makeProxy(ProxyMethodKindsEntity::class, $namespace);
		}

		public function testStaticAndFinalMethodsAreNotOverridden(): void {
			$code = $this->generate('Quellabs\ObjectQuel\Tests\Generated\ProxyMethodKindsA');

			self::assertStringContainsString('function getName(', $code);
			self::assertStringNotContainsString('function label(', $code);
			self::assertStringNotContainsString('function shout(', $code);
		}

		public function testGeneratedProxyLoadsAndKeepsInheritedStaticAndFinalMethods(): void {
			$namespace = 'Quellabs\ObjectQuel\Tests\Generated\ProxyMethodKindsB';
			$code = $this->generate($namespace);

			eval(preg_replace('/^<\?php\s*/', '', $code));

			$proxyClass = $namespace . '\ProxyMethodKindsEntity';
			self::assertTrue(class_exists($proxyClass, false));
			self::assertSame('label:x', $proxyClass::label('x'));
			self::assertTrue((new \ReflectionMethod($proxyClass, 'shout'))->isFinal());
		}
	}
