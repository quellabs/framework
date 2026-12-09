<?php
	
	namespace Quellabs\Payments;
	
	use Quellabs\Discover\Scanner\ComposerScanner;
	use Quellabs\Payments\Contracts\InitiateResult;
	use Quellabs\Payments\Contracts\MandateInfo;
	use Quellabs\Payments\Contracts\PaymentInterface;
	use Quellabs\Payments\Contracts\PaymentProviderInterface;
	use Quellabs\Payments\Contracts\PaymentRequest;
	use Quellabs\Payments\Contracts\PaymentState;
	use Quellabs\Payments\Contracts\RecurringChargeRequest;
	use Quellabs\Payments\Contracts\RefundRequest;
	use Quellabs\Discover\Discover;
	use Quellabs\Payments\Contracts\RefundResult;
	use Quellabs\Payments\Contracts\SettlementChargebackInfo;
	use Quellabs\Payments\Contracts\SettlementInfo;
	use Quellabs\Payments\Contracts\SettlementListResult;
	use Quellabs\Payments\Contracts\SettlementPaymentInfo;
	use Quellabs\Payments\Contracts\SettlementRefundInfo;
	
	/**
	 * Payment Router
	 * @phpstan-import-type IssuerOption from PaymentInterface
	 * @phpstan-import-type ProviderMetadata from PaymentProviderInterface
	 */
	class PaymentRouter implements PaymentInterface {
		
		/** @var array<string, class-string<PaymentProviderInterface>> */
		private array $moduleMap = [];
		
		/** @var array<string, class-string<PaymentProviderInterface>> */
		private array $driverMap = [];
		
		/** @var Discover Service discovery */
		private Discover $discover;
		
		/**
		 * PaymentRouter constructor.
		 * Discovers all payment providers via composer metadata and builds the module map.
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

				// Register the driver name if provided, allowing exchange() and getRefunds()
				// to be called with a stable driver name instead of a module name.
				if (!empty($metadata['driver']) && is_string($metadata['driver'])) {
					$this->driverMap[$metadata['driver']] = $class;
				}
			}
		}
		
		/**
		 * Initiate a payment using the provider registered for the request's payment module
		 * @param PaymentRequest $request
		 * @return InitiateResult
		 */
		public function initiate(PaymentRequest $request): InitiateResult {
			return $this->resolve($request->paymentModule)->initiate($request);
		}
		
		/**
		 * Refund a payment using the provider registered for the refund's payment module
		 * @param RefundRequest $request
		 * @return RefundResult
		 */
		public function refund(RefundRequest $request): RefundResult {
			return $this->resolve($request->paymentModule)->refund($request);
		}

		/**
		 * Charge an existing mandate using the provider registered for the request's payment module
		 * @param RecurringChargeRequest $request
		 * @return InitiateResult
		 */
		public function chargeRecurring(RecurringChargeRequest $request): InitiateResult {
			return $this->resolve($request->paymentModule)->chargeRecurring($request);
		}
		
		/**
		 * Returns payment options for the given module
		 * @param string $paymentModule
		 * @return array<int, IssuerOption>
		 */
		public function getPaymentOptions(string $paymentModule): array {
			return $this->resolve($paymentModule)->getPaymentOptions($paymentModule);
		}
		
		/**
		 * Returns all registered module names across all discovered providers
		 * @return string[]
		 */
		public function getRegisteredModules(): array {
			return array_keys($this->moduleMap);
		}
		
		/**
		 * Returns the metadata for the given payment provider class.
		 * @param class-string<PaymentProviderInterface> $class
		 * @return ProviderMetadata
		 */
		private function getMetadata(string $class): array {
			return $class::getMetadata();
		}
		
		/**
		 * Resolves a provider instance for the given module name.
		 * @param string $module
		 * @return PaymentProviderInterface
		 * @throws \RuntimeException
		 */
		private function resolve(string $module): PaymentProviderInterface {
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
			
			// Return module
			return $result;
		}

		/**
		 * Resolves a provider instance by driver name (e.g. 'rabosmartpay', 'paynl').
		 * @param string $driver
		 * @return PaymentProviderInterface
		 * @throws \RuntimeException
		 */
		private function resolveDriver(string $driver): PaymentProviderInterface {
			// If the driver does not exist, throw
			if (!isset($this->driverMap[$driver])) {
				throw new \RuntimeException("No payment provider registered for driver '{$driver}'");
			}
			
			// Resolve the driver
			$result = $this->discover->get($this->driverMap[$driver]);
			
			// If it does not implement PaymentProviderInterface, throw
			if (!$result instanceof PaymentProviderInterface) {
				throw new \RuntimeException("Invalid payment provider for driver '{$driver}'");
			}
			
			// Return driver
			return $result;
		}
		
		/**
		 * Fetch the current state of a payment for reconciliation of missed webhooks.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'rabosmartpay')
		 * @param string $transactionId Provider-assigned transaction ID from InitiateResult
		 * @param array<string, mixed> $extraData Optional additional data to pass to the provider
		 * @return PaymentState
		 */
		public function exchange(string $driver, string $transactionId, array $extraData = []): PaymentState {
			return $this->resolveDriver($driver)->exchange($transactionId, $extraData);
		}
		
		/**
		 * Returns all refunds issued for the given transaction.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'rabosmartpay')
		 * @param string $paymentReference
		 * @return array<int, RefundResult>
		 */
		public function getRefunds(string $driver, string $paymentReference): array {
			return $this->resolveDriver($driver)->getRefunds($paymentReference);
		}

		/**
		 * Returns all mandates registered for the given customer.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $customerReference
		 * @return array<int, MandateInfo>
		 */
		public function getMandates(string $driver, string $customerReference): array {
			return $this->resolveDriver($driver)->getMandates($customerReference);
		}

		/**
		 * Revokes a mandate, preventing any further recurring charges against it.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $customerReference
		 * @param string $mandateId
		 * @return void
		 */
		public function revokeMandate(string $driver, string $customerReference, string $mandateId): void {
			$this->resolveDriver($driver)->revokeMandate($customerReference, $mandateId);
		}

		/**
		 * Returns settlement/payout batch information.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return SettlementInfo
		 */
		public function getSettlement(string $driver, string $settlementId): SettlementInfo {
			return $this->resolveDriver($driver)->getSettlement($settlementId);
		}

		/**
		 * Returns the individual payments included in a settlement.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return array<int, SettlementPaymentInfo>
		 */
		public function getSettlementPayments(string $driver, string $settlementId): array {
			return $this->resolveDriver($driver)->getSettlementPayments($settlementId);
		}

		/**
		 * Returns the refunds deducted from a settlement.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return array<int, SettlementRefundInfo>
		 */
		public function getSettlementRefunds(string $driver, string $settlementId): array {
			return $this->resolveDriver($driver)->getSettlementRefunds($settlementId);
		}

		/**
		 * Returns the chargebacks deducted from a settlement.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return array<int, SettlementChargebackInfo>
		 */
		public function getSettlementChargebacks(string $driver, string $settlementId): array {
			return $this->resolveDriver($driver)->getSettlementChargebacks($settlementId);
		}

		/**
		 * Returns one page of the organization's settlements.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param ?string $cursor Opaque pagination cursor, or null for the first page.
		 * @param int $limit Maximum settlements to return in this page.
		 * @return SettlementListResult
		 */
		public function listSettlements(string $driver, ?string $cursor = null, int $limit = 50): SettlementListResult {
			return $this->resolveDriver($driver)->listSettlements($cursor, $limit);
		}

		/**
		 * Returns a new provider instance for one account: the driver's file config overlaid with $config.
		 * A new instance is needed because drivers build their gateway, and read its credentials, only once.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param array<string, mixed> $config Account settings (e.g. api_key); absent keys keep their file value
		 * @return PaymentProviderInterface
		 */
		public function createProvider(string $driver, array $config): PaymentProviderInterface {
			// The shared instance carries the driver's defaults merged with its config file
			$fileConfig = $this->resolveDriver($driver)->getConfig();

			$class = $this->driverMap[$driver];
			$provider = new $class();
			$provider->setConfig(array_replace_recursive($fileConfig, $config));

			return $provider;
		}
	}