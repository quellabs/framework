<?php

	namespace Quellabs\Payments\Tests;

	use PHPUnit\Framework\TestCase;
	use Quellabs\Payments\Mollie\Driver as MollieDriver;
	use Quellabs\Payments\PaymentProviderFactory;
	use Quellabs\Payments\PaymentProviderRegistry;

	/**
	 * Covers PaymentProviderFactory::create(): one configured provider instance per account,
	 * built on the driver's file config, without touching the shared instance.
	 */
	class PaymentProviderFactoryTest extends TestCase {

		/** @var PaymentProviderRegistry Registry discovering the payment packages installed in this repository */
		private PaymentProviderRegistry $registry;

		/** @var PaymentProviderFactory Factory under test */
		private PaymentProviderFactory $factory;

		/**
		 * Builds the registry and the factory.
		 * @return void
		 */
		protected function setUp(): void {
			$this->registry = new PaymentProviderRegistry();
			$this->factory = new PaymentProviderFactory($this->registry);
		}

		/**
		 * The given settings win; every other key keeps the driver's file config.
		 * @return void
		 */
		public function testGivenSettingsOverlayTheFileConfig(): void {
			$fileConfig = $this->registry->getByDriver('mollie')->getConfig();

			$provider = $this->factory->create('mollie', [
				'api_key'   => 'test_account_one',
				'test_mode' => true
			]);

			$this->assertInstanceOf(MollieDriver::class, $provider);

			$config = $provider->getConfig();
			$this->assertSame('test_account_one', $config['api_key']);
			$this->assertTrue($config['test_mode']);

			unset($config['api_key'], $config['test_mode'], $fileConfig['api_key'], $fileConfig['test_mode']);
			$this->assertSame($fileConfig, $config);
		}

		/**
		 * Each call returns its own instance, so two accounts never share credentials.
		 * @return void
		 */
		public function testEachCallReturnsASeparateInstance(): void {
			$first = $this->factory->create('mollie', ['api_key' => 'test_account_one']);
			$second = $this->factory->create('mollie', ['api_key' => 'test_account_two']);

			$this->assertNotSame($first, $second);
			$this->assertSame('test_account_one', $first->getConfig()['api_key']);
			$this->assertSame('test_account_two', $second->getConfig()['api_key']);
		}

		/**
		 * Creating an account instance leaves the shared, file-configured instance as it was.
		 * @return void
		 */
		public function testTheSharedInstanceKeepsItsFileConfig(): void {
			$shared = $this->registry->getByDriver('mollie');
			$before = $shared->getConfig();

			$provider = $this->factory->create('mollie', ['api_key' => 'test_account_one']);

			$this->assertNotSame($shared, $provider);
			$this->assertSame($before, $this->registry->getByDriver('mollie')->getConfig());
		}

		/**
		 * An unregistered driver name is rejected.
		 * @return void
		 */
		public function testUnknownDriverThrows(): void {
			$this->expectException(\RuntimeException::class);
			$this->expectExceptionMessage("No payment provider registered for driver 'nonexistent'");

			$this->factory->create('nonexistent', []);
		}
	}
