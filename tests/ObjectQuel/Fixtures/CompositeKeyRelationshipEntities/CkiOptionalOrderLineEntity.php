<?php

	namespace Quellabs\ObjectQuel\Tests\Fixtures\CompositeKeyRelationshipEntities;

	use Quellabs\ObjectQuel\Annotations\Orm\Table;
	use Quellabs\ObjectQuel\Annotations\Orm\Column;
	use Quellabs\ObjectQuel\Annotations\Orm\PrimaryKeyStrategy;
	use Quellabs\ObjectQuel\Annotations\Orm\ManyToOne;

	/**
	 * Eager counterpart of CkiOptionalOrderLineLazyEntity: an optional composite
	 * ManyToOne whose number half may be null.
	 * @Orm\Table(name="cki_optional_order_lines")
	 */
	#[Table(name: "cki_optional_order_lines")]
	class CkiOptionalOrderLineEntity {
		/**
		 * @Orm\Column(name="id", type="integer", unsigned=true, primary_key=true)
		 * @Orm\PrimaryKeyStrategy(strategy="identity")
		 */
		#[Column(name: "id", type: "integer", unsigned: true, primary_key: true)]
		#[PrimaryKeyStrategy(strategy: "identity")]
		protected ?int $id = null;

		/**
		 * @Orm\ManyToOne(
		 *     targetEntity=CkiOrderEntity::class,
		 *     localColumns={"orderTenantId", "orderNumber"},
		 *     referencedColumns={"tenantId", "number"},
		 *     fetch="EAGER"
		 * )
		 */
		#[ManyToOne(targetEntity: CkiOrderEntity::class, localColumns: ["orderTenantId", "orderNumber"], referencedColumns: ["tenantId", "number"], fetch: "EAGER")]
		public ?CkiOrderEntity $order = null;

		/**
		 * @Orm\Column(name="order_tenant_id", type="integer")
		 */
		#[Column(name: "order_tenant_id", type: "integer")]
		protected ?int $orderTenantId = null;

		/**
		 * @Orm\Column(name="order_number", type="string", limit=20, nullable=true)
		 */
		#[Column(name: "order_number", type: "string", limit: 20, nullable: true)]
		protected ?string $orderNumber = null;

		/**
		 * Returns the primary key.
		 * @return int|null
		 */
		public function getId(): ?int {
			return $this->id;
		}

		/**
		 * Returns the order number half of the reference, null when there is no order.
		 * @return string|null
		 */
		public function getOrderNumber(): ?string {
			return $this->orderNumber;
		}
	}
