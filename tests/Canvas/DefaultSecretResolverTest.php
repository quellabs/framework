<?php

	namespace Quellabs\Canvas\Tests\Security;

	use PHPUnit\Framework\TestCase;
	use Quellabs\Canvas\Security\DefaultSecretResolver;

	/**
	 * DefaultSecretResolver returns its secret for every key id, and refuses a
	 * secret too weak for HS256.
	 */
	class DefaultSecretResolverTest extends TestCase {

		/**
		 * The secret is returned whatever the key id, also without one.
		 * @return void
		 */
		public function testReturnsTheSecretForAnyKeyId(): void {
			$secret = str_repeat('s', 32);
			$resolver = new DefaultSecretResolver($secret);

			$this->assertSame($secret, $resolver->resolve(null));
			$this->assertSame($secret, $resolver->resolve('any-key'));
		}

		/**
		 * An empty secret is a configuration error.
		 * @return void
		 */
		public function testRejectsAnEmptySecret(): void {
			$this->expectException(\RuntimeException::class);
			new DefaultSecretResolver('');
		}

		/**
		 * A secret shorter than 32 bytes is a configuration error.
		 * @return void
		 */
		public function testRejectsASecretShorterThan32Bytes(): void {
			$this->expectException(\RuntimeException::class);
			new DefaultSecretResolver(str_repeat('s', 31));
		}
	}
