<?php

	namespace Quellabs\Payments;

	use Quellabs\Contracts\Context\MethodContextInterface;
	use Quellabs\DependencyInjection\Provider\ServiceProvider as BaseServiceProvider;
	use Quellabs\Payments\Contracts\PaymentInterface;

	/**
	 * Registers singleton PaymentRouter and PaymentProviderFactory instances with the dependency
	 * injection container. Both share one PaymentProviderRegistry, so discovery runs once.
	 */
	class ServiceProvider extends BaseServiceProvider {

		/** @var PaymentProviderRegistry|null Registry shared by the router and the factory */
		private static ?PaymentProviderRegistry $registry = null;

		/** @var PaymentRouter|null Singleton router */
		private static ?PaymentRouter $router = null;

		/** @var PaymentProviderFactory|null Singleton factory */
		private static ?PaymentProviderFactory $factory = null;

		/**
		 * Returns true if this provider can satisfy the requested class.
		 * Handles PaymentInterface and PaymentRouter (the router) and PaymentProviderFactory.
		 * @param string $className The fully qualified class name to check
		 * @param array<string, mixed> $metadata Metadata for filtering
		 * @return bool
		 */
		public function supports(string $className, array $metadata): bool {
			return
				$className === PaymentInterface::class ||
				$className === PaymentRouter::class ||
				$className === PaymentProviderFactory::class;
		}

		/**
		 * Returns the singleton factory or router for the requested class, creating it on first call.
		 * @param string $className The class name requested by the container
		 * @param array<string, mixed> $dependencies Additional autowired dependencies (currently unused)
		 * @param array<string, mixed> $metadata Metadata as passed by Discover
		 * @param MethodContextInterface|null $methodContext Optional method context
		 * @return object
		 */
		public function createInstance(string $className, array $dependencies, array $metadata, ?MethodContextInterface $methodContext = null): object {
			if ($className === PaymentProviderFactory::class) {
				return self::$factory ??= new PaymentProviderFactory($this->getRegistry());
			}

			return self::$router ??= new PaymentRouter($this->getRegistry());
		}

		/**
		 * Returns the shared registry, running discovery on first call.
		 * @return PaymentProviderRegistry
		 */
		private function getRegistry(): PaymentProviderRegistry {
			return self::$registry ??= new PaymentProviderRegistry();
		}
	}
