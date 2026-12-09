<?php

	namespace Quellabs\Payments;

	use Quellabs\Payments\Contracts\PaymentProviderInterface;

	/**
	 * Creates provider instances for individual accounts, for applications that hold several
	 * accounts with the same payment provider. PaymentRouter keeps using the shared,
	 * file-configured instances.
	 */
	class PaymentProviderFactory {

		/** @var PaymentProviderRegistry Discovered providers and their shared instances */
		private PaymentProviderRegistry $registry;

		/**
		 * PaymentProviderFactory constructor.
		 * @param PaymentProviderRegistry $registry
		 */
		public function __construct(PaymentProviderRegistry $registry) {
			$this->registry = $registry;
		}

		/**
		 * Returns a new provider instance for one account: the driver's file config overlaid with $config.
		 * A new instance is needed because drivers build their gateway, and read its credentials, only once.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param array<string, mixed> $config Account settings (e.g. api_key); absent keys keep their file value
		 * @return PaymentProviderInterface
		 * @throws \RuntimeException When no provider is registered for the driver
		 */
		public function create(string $driver, array $config): PaymentProviderInterface {
			// The shared instance carries the driver's defaults merged with its config file
			$fileConfig = $this->registry->getByDriver($driver)->getConfig();

			$class = $this->registry->getDriverClass($driver);
			$provider = new $class();
			$provider->setConfig(array_replace_recursive($fileConfig, $config));

			return $provider;
		}
	}
