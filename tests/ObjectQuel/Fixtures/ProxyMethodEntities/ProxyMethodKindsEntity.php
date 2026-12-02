<?php

	namespace Quellabs\ObjectQuel\Tests\Fixtures\ProxyMethodEntities;

	use Quellabs\ObjectQuel\Annotations\Orm\Table;
	use Quellabs\ObjectQuel\Annotations\Orm\Column;
	use Quellabs\ObjectQuel\Annotations\Orm\PrimaryKeyStrategy;

	/**
	 * Entity with a public static and a public final method next to an
	 * ordinary one, for proxy generation coverage.
	 * @Orm\Table(name="proxy_method_kinds")
	 */
	#[Table(name: "proxy_method_kinds")]
	class ProxyMethodKindsEntity {
		/**
		 * @Orm\Column(name="id", type="integer", unsigned=true, primary_key=true)
		 * @Orm\PrimaryKeyStrategy(strategy="identity")
		 */
		#[Column(name: "id", type: "integer", unsigned: true, primary_key: true)]
		#[PrimaryKeyStrategy(strategy: "identity")]
		protected ?int $id = null;

		/**
		 * @Orm\Column(name="name", type="string", limit=50)
		 */
		#[Column(name: "name", type: "string", limit: 50)]
		protected string $name = '';

		public function getId(): ?int {
			return $this->id;
		}

		public function getName(): string {
			return $this->name;
		}

		public static function label(string $value): string {
			return 'label:' . $value;
		}

		final public function shout(): string {
			return strtoupper($this->name);
		}
	}
