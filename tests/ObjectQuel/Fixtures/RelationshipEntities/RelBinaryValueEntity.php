<?php

	namespace Quellabs\ObjectQuel\Tests\Fixtures\RelationshipEntities;

	use Quellabs\ObjectQuel\Annotations\Orm\Table;
	use Quellabs\ObjectQuel\Annotations\Orm\Column;
	use Quellabs\ObjectQuel\Annotations\Orm\PrimaryKeyStrategy;

	/**
	 * Entity with binary and blob columns, for SQL emission tests that depend on a column's binary type.
	 * @Orm\Table(name="rel_binary_values")
	 */
	#[Table(name: "rel_binary_values")]
	class RelBinaryValueEntity {
		/**
		 * @Orm\Column(name="id", type="integer", unsigned=true, primary_key=true)
		 * @Orm\PrimaryKeyStrategy(strategy="identity")
		 */
		#[Column(name: "id", type: "integer", unsigned: true, primary_key: true)]
		#[PrimaryKeyStrategy(strategy: "identity")]
		protected ?int $id = null;

		/**
		 * @Orm\Column(name="code", type="binary", limit=32)
		 */
		#[Column(name: "code", type: "binary", limit: 32)]
		protected ?string $code = null;

		/**
		 * @Orm\Column(name="payload", type="blob", nullable=true)
		 */
		#[Column(name: "payload", type: "blob", nullable: true)]
		protected ?string $payload = null;

		/**
		 * @Orm\Column(name="label", type="string", limit=32)
		 */
		#[Column(name: "label", type: "string", limit: 32)]
		protected ?string $label = null;

		/**
		 * Returns the primary key.
		 * @return int|null
		 */
		public function getId(): ?int {
			return $this->id;
		}
	}
