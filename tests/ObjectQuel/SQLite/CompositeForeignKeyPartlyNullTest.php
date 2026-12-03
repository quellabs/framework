<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\EntityManager;
	use Quellabs\ObjectQuel\ProxyGenerator\ProxyInterface;
	use Quellabs\ObjectQuel\Tests\Fixtures\CompositeKeyRelationshipEntities\CkiOptionalOrderLineEntity;
	use Quellabs\ObjectQuel\Tests\Fixtures\CompositeKeyRelationshipEntities\CkiOptionalOrderLineLazyEntity;
	use Quellabs\ObjectQuel\Tests\Support\SqliteTestEnvironment;

	/**
	 * An optional composite ManyToOne whose first column is always set (a
	 * tenant id) and whose second is null references nothing, like a database
	 * composite foreign key: hydrating such a row leaves the relation null
	 * instead of failing, both lazily and eagerly, while a fully set key still
	 * resolves to its order.
	 */
	class CompositeForeignKeyPartlyNullTest extends TestCase {

		/**
		 * Returns the shared SQLite test EntityManager.
		 * @return EntityManager
		 */
		private static function em(): EntityManager {
			return SqliteTestEnvironment::entityManager();
		}

		/**
		 * Creates one order, and per fixture table a line referencing it and a line with only the tenant half set.
		 * @return void
		 */
		protected function setUp(): void {
			$adapter = self::em()->getConnection();
			$adapter->execute('DELETE FROM cki_orders');
			$adapter->execute("INSERT INTO cki_orders (tenant_id, number, amount) VALUES (1, 'A-1', 100)");

			foreach (['cki_optional_order_lines', 'cki_optional_order_lines_lazy'] as $table) {
				$adapter->execute("DELETE FROM {$table}");
				$adapter->execute("INSERT INTO {$table} (order_tenant_id, order_number) VALUES (1, 'A-1')");
				$adapter->execute("INSERT INTO {$table} (order_tenant_id, order_number) VALUES (1, NULL)");
			}

			self::em()->getUnitOfWork()->clear();
		}

		/**
		 * A lazy relation with a partly null key is null; a fully set key still gets a proxy.
		 * @return void
		 */
		public function testLazyRelationWithAPartlyNullKeyIsNull(): void {
			$lines = self::em()->findBy(CkiOptionalOrderLineLazyEntity::class, [], ['id' => 'asc']);

			self::assertCount(2, $lines);
			self::assertInstanceOf(ProxyInterface::class, $lines[0]->order);
			self::assertSame(100, $lines[0]->order->getAmount());
			self::assertNull($lines[1]->getOrderNumber());
			self::assertNull($lines[1]->order);
		}

		/**
		 * An eager relation with a partly null key is null; a fully set key still loads its order.
		 * @return void
		 */
		public function testEagerRelationWithAPartlyNullKeyIsNull(): void {
			$lines = self::em()->findBy(CkiOptionalOrderLineEntity::class, [], ['id' => 'asc']);

			self::assertCount(2, $lines);
			self::assertNotNull($lines[0]->order);
			self::assertSame('A-1', $lines[0]->order->getNumber());
			self::assertNull($lines[1]->order);
		}
	}
