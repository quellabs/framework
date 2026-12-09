<?php

	namespace Quellabs\Payments\Tests;

	use PHPUnit\Framework\TestCase;
	use Quellabs\Payments\Contracts\PaymentInterface;
	use Quellabs\Payments\Contracts\PaymentRequest;
	use Quellabs\Payments\PaymentProviderFactory;
	use Quellabs\Payments\PaymentProviderRegistry;
	use Quellabs\Payments\PaymentRouter;
	use Quellabs\Payments\ServiceProvider;

	/**
	 * Covers routing through the shared PaymentProviderRegistry and the service provider
	 * that hands out the router and the factory.
	 */
	class PaymentRouterTest extends TestCase {

		/**
		 * The router lists the modules the registry discovered.
		 * @return void
		 */
		public function testRegisteredModulesComeFromTheRegistry(): void {
			$registry = new PaymentProviderRegistry();
			$router = new PaymentRouter($registry);

			$this->assertSame($registry->getModules(), $router->getRegisteredModules());
			$this->assertContains('mollie_ideal', $router->getRegisteredModules());
		}

		/**
		 * A request for an unregistered module is rejected.
		 * @return void
		 */
		public function testUnknownModuleThrows(): void {
			$router = new PaymentRouter(new PaymentProviderRegistry());

			$this->expectException(\RuntimeException::class);
			$this->expectExceptionMessage("No payment provider registered for module 'nonexistent'");

			$router->getPaymentOptions('nonexistent');
		}

		/**
		 * A driver-based call for an unregistered driver is rejected.
		 * @return void
		 */
		public function testUnknownDriverThrows(): void {
			$router = new PaymentRouter(new PaymentProviderRegistry());

			$this->expectException(\RuntimeException::class);
			$this->expectExceptionMessage("No payment provider registered for driver 'nonexistent'");

			$router->listSettlements('nonexistent');
		}

		/**
		 * The service provider serves the router for both router types and the factory for its own type.
		 * @return void
		 */
		public function testServiceProviderServesRouterAndFactory(): void {
			$provider = new ServiceProvider();

			$this->assertTrue($provider->supports(PaymentInterface::class, []));
			$this->assertTrue($provider->supports(PaymentRouter::class, []));
			$this->assertTrue($provider->supports(PaymentProviderFactory::class, []));
			$this->assertFalse($provider->supports(PaymentRequest::class, []));

			$router = $provider->createInstance(PaymentInterface::class, [], []);
			$this->assertInstanceOf(PaymentRouter::class, $router);
			$this->assertSame($router, $provider->createInstance(PaymentRouter::class, [], []));

			$factory = $provider->createInstance(PaymentProviderFactory::class, [], []);
			$this->assertInstanceOf(PaymentProviderFactory::class, $factory);
			$this->assertSame($factory, $provider->createInstance(PaymentProviderFactory::class, [], []));
		}
	}
