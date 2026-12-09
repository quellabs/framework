<?php

	namespace Quellabs\Payments;

	use Quellabs\Discover\Discover;
	use Quellabs\Discover\Scanner\ComposerScanner;
	use Quellabs\Payments\Contracts\PaymentProviderInterface;

	/**
	 * Discovers the installed payment provider packages and maps their module and driver names
	 * to provider classes. Shared by PaymentRouter and PaymentProviderFactory.
	 * @phpstan-import-type ProviderMetadata from PaymentProviderInterface
	 */
	class PaymentProviderRegistry {

		/** @var array<string, class-string<PaymentProviderInterface>> Provider class per module name */
		private array $moduleMap = [];

		/** @var array<string, class-string<PaymentProviderInterface>> Provider class per driver name */
		private array $driverMap = [];

		/** @var Discover Service discovery, holding the shared file-configured provider instances */
		private Discover $discover;

		/**
		 * Discovers all payment providers via composer metadata and builds the module and driver maps.
		 */
		public function __construct() {
			// Run discovery to populate provider definitions and collected metadata
			$this->discover = new Discover();
			$this->discover->addScanner(new ComposerScanner("payments"));
			$this->discover->discover();

			// Iterate all discovered provider classes and build the module map
			foreach ($this->discover->getProviderClasses() as $class) {
				// Only allow PaymentProviderInterface classes
				if (!is_subclass_of($class, PaymentProviderInterface::class)) {
					continue;
				}

				// The metadata should include a list of modules
				$metadata = $this->getMetadata($class);

				// Skip providers that declare no modules — nothing to route to
				if (!is_array($metadata['modules'] ?? null)) {
					continue;
				}

				// Register each module name, guarding against duplicate registrations
				// across different provider packages
				foreach ($metadata['modules'] as $module) {
					if (!is_string($module)) {
						continue;
					}

					if (isset($this->moduleMap[$module])) {
						throw new \RuntimeException("Duplicate payment module '{$module}' registered by {$class} and {$this->moduleMap[$module]}");
					}

					$this->moduleMap[$module] = $class;
				}

				// Register the driver name if provided, allowing operations without a module name
				// (exchange, getRefunds, settlements) to select a provider by a stable driver name.
				if (!empty($metadata['driver']) && is_string($metadata['driver'])) {
					$this->driverMap[$metadata['driver']] = $class;
				}
			}
		}

		/**
		 * Returns all registered module names across all discovered providers.
		 * @return string[]
		 */
		public function getModules(): array {
			return array_keys($this->moduleMap);
		}

		/**
		 * Returns the shared, file-configured provider instance for a module name.
		 * @param string $module
		 * @return PaymentProviderInterface
		 * @throws \RuntimeException
		 */
		public function getByModule(string $module): PaymentProviderInterface {
			// If the module does not exist, throw
			if (!isset($this->moduleMap[$module])) {
				throw new \RuntimeException("No payment provider registered for module '{$module}'");
			}

			// Resolve the module
			$result = $this->discover->get($this->moduleMap[$module]);

			// If it does not implement PaymentProviderInterface, throw
			if (!$result instanceof PaymentProviderInterface) {
				throw new \RuntimeException("Invalid payment provider for module '{$module}'");
			}

			return $result;
		}

		/**
		 * Returns the shared, file-configured provider instance for a driver name.
		 * @param string $driver
		 * @return PaymentProviderInterface
		 * @throws \RuntimeException
		 */
		public function getByDriver(string $driver): PaymentProviderInterface {
			// Resolve the driver
			$result = $this->discover->get($this->getDriverClass($driver));

			// If it does not implement PaymentProviderInterface, throw
			if (!$result instanceof PaymentProviderInterface) {
				throw new \RuntimeException("Invalid payment provider for driver '{$driver}'");
			}

			return $result;
		}

		/**
		 * Returns the provider class registered for a driver name.
		 * @param string $driver
		 * @return class-string<PaymentProviderInterface>
		 * @throws \RuntimeException
		 */
		public function getDriverClass(string $driver): string {
			// If the driver does not exist, throw
			if (!isset($this->driverMap[$driver])) {
				throw new \RuntimeException("No payment provider registered for driver '{$driver}'");
			}

			return $this->driverMap[$driver];
		}

		/**
		 * Returns the metadata for the given payment provider class.
		 * @param class-string<PaymentProviderInterface> $class
		 * @return ProviderMetadata
		 */
		private function getMetadata(string $class): array {
			return $class::getMetadata();
		}
	}
