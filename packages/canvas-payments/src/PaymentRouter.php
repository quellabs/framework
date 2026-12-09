<?php
	
	namespace Quellabs\Payments;
	
	use Quellabs\Payments\Contracts\InitiateResult;
	use Quellabs\Payments\Contracts\MandateInfo;
	use Quellabs\Payments\Contracts\PaymentInterface;
	use Quellabs\Payments\Contracts\PaymentRequest;
	use Quellabs\Payments\Contracts\PaymentState;
	use Quellabs\Payments\Contracts\RecurringChargeRequest;
	use Quellabs\Payments\Contracts\RefundRequest;
	use Quellabs\Payments\Contracts\RefundResult;
	use Quellabs\Payments\Contracts\SettlementChargebackInfo;
	use Quellabs\Payments\Contracts\SettlementInfo;
	use Quellabs\Payments\Contracts\SettlementListResult;
	use Quellabs\Payments\Contracts\SettlementPaymentInfo;
	use Quellabs\Payments\Contracts\SettlementRefundInfo;
	
	/**
	 * Payment Router
	 * @phpstan-import-type IssuerOption from PaymentInterface
	 */
	class PaymentRouter implements PaymentInterface {
		
		/** @var PaymentProviderRegistry Discovered providers and their shared instances */
		private PaymentProviderRegistry $registry;
		
		/**
		 * PaymentRouter constructor.
		 * @param PaymentProviderRegistry $registry
		 */
		public function __construct(PaymentProviderRegistry $registry) {
			$this->registry = $registry;
		}
		
		/**
		 * Initiate a payment using the provider registered for the request's payment module
		 * @param PaymentRequest $request
		 * @return InitiateResult
		 */
		public function initiate(PaymentRequest $request): InitiateResult {
			return $this->registry->getByModule($request->paymentModule)->initiate($request);
		}
		
		/**
		 * Refund a payment using the provider registered for the refund's payment module
		 * @param RefundRequest $request
		 * @return RefundResult
		 */
		public function refund(RefundRequest $request): RefundResult {
			return $this->registry->getByModule($request->paymentModule)->refund($request);
		}

		/**
		 * Charge an existing mandate using the provider registered for the request's payment module
		 * @param RecurringChargeRequest $request
		 * @return InitiateResult
		 */
		public function chargeRecurring(RecurringChargeRequest $request): InitiateResult {
			return $this->registry->getByModule($request->paymentModule)->chargeRecurring($request);
		}
		
		/**
		 * Returns payment options for the given module
		 * @param string $paymentModule
		 * @return array<int, IssuerOption>
		 */
		public function getPaymentOptions(string $paymentModule): array {
			return $this->registry->getByModule($paymentModule)->getPaymentOptions($paymentModule);
		}
		
		/**
		 * Returns all registered module names across all discovered providers
		 * @return string[]
		 */
		public function getRegisteredModules(): array {
			return $this->registry->getModules();
		}
		
		/**
		 * Fetch the current state of a payment for reconciliation of missed webhooks.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'rabosmartpay')
		 * @param string $transactionId Provider-assigned transaction ID from InitiateResult
		 * @param array<string, mixed> $extraData Optional additional data to pass to the provider
		 * @return PaymentState
		 */
		public function exchange(string $driver, string $transactionId, array $extraData = []): PaymentState {
			return $this->registry->getByDriver($driver)->exchange($transactionId, $extraData);
		}
		
		/**
		 * Returns all refunds issued for the given transaction.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'rabosmartpay')
		 * @param string $paymentReference
		 * @return array<int, RefundResult>
		 */
		public function getRefunds(string $driver, string $paymentReference): array {
			return $this->registry->getByDriver($driver)->getRefunds($paymentReference);
		}

		/**
		 * Returns all mandates registered for the given customer.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $customerReference
		 * @return array<int, MandateInfo>
		 */
		public function getMandates(string $driver, string $customerReference): array {
			return $this->registry->getByDriver($driver)->getMandates($customerReference);
		}

		/**
		 * Revokes a mandate, preventing any further recurring charges against it.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $customerReference
		 * @param string $mandateId
		 * @return void
		 */
		public function revokeMandate(string $driver, string $customerReference, string $mandateId): void {
			$this->registry->getByDriver($driver)->revokeMandate($customerReference, $mandateId);
		}

		/**
		 * Returns settlement/payout batch information.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return SettlementInfo
		 */
		public function getSettlement(string $driver, string $settlementId): SettlementInfo {
			return $this->registry->getByDriver($driver)->getSettlement($settlementId);
		}

		/**
		 * Returns the individual payments included in a settlement.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return array<int, SettlementPaymentInfo>
		 */
		public function getSettlementPayments(string $driver, string $settlementId): array {
			return $this->registry->getByDriver($driver)->getSettlementPayments($settlementId);
		}

		/**
		 * Returns the refunds deducted from a settlement.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return array<int, SettlementRefundInfo>
		 */
		public function getSettlementRefunds(string $driver, string $settlementId): array {
			return $this->registry->getByDriver($driver)->getSettlementRefunds($settlementId);
		}

		/**
		 * Returns the chargebacks deducted from a settlement.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param string $settlementId
		 * @return array<int, SettlementChargebackInfo>
		 */
		public function getSettlementChargebacks(string $driver, string $settlementId): array {
			return $this->registry->getByDriver($driver)->getSettlementChargebacks($settlementId);
		}

		/**
		 * Returns one page of the organization's settlements.
		 * @param string $driver Driver name as returned in PaymentState::$provider (e.g. 'mollie')
		 * @param ?string $cursor Opaque pagination cursor, or null for the first page.
		 * @param int $limit Maximum settlements to return in this page.
		 * @return SettlementListResult
		 */
		public function listSettlements(string $driver, ?string $cursor = null, int $limit = 50): SettlementListResult {
			return $this->registry->getByDriver($driver)->listSettlements($cursor, $limit);
		}
	}