<?php

	namespace Quellabs\ObjectQuel\Tests\SQLite;

	use App\Entities\AccountEntity;
	use Quellabs\ObjectQuel\ProxyGenerator\ProxyInterface;
	use Quellabs\ObjectQuel\Tests\Fixtures\RelationshipEntities\RelPlainChildOfSoftParentEntity;
	use Quellabs\ObjectQuel\Tests\Fixtures\RelationshipEntities\RelSoftParentEntity;

	/**
	 * Copying an entity's values to another object, as lazy proxies do, includes
	 * columns whose name differs from their property.
	 */
	class LazyProxyColumnNameTest extends SqliteObjectQuelTestCase {

		/** @var string[] Tables emptied before each test */
		protected array $truncateTables = ['rel_plain_child_of_soft_parent', 'rel_soft_parents', 'credentials', 'accounts'];

		/**
		 * A soft-deleted parent with a child, and an account with credentials.
		 * @return void
		 */
		protected function seedFixtures(): void {
			$this->exec("INSERT INTO rel_soft_parents (id, deleted_at) VALUES (1, '2026-01-02 03:04:05')");
			$this->exec('INSERT INTO rel_plain_child_of_soft_parent (id, parent_id) VALUES (1, 1)');
			$this->exec("INSERT INTO accounts (id, label) VALUES (1, 'Account')");
			$this->exec("INSERT INTO credentials (id, secret, account_id) VALUES (3, 'Secret', 1)");
		}

		/**
		 * deserialize() accepts what serialize() returns, and leaves absent columns alone.
		 * @return void
		 */
		public function testSerializedValuesCanBeDeserialized(): void {
			$serializer = $this->em->getUnitOfWork()->getSerializer();
			$source = (new RelSoftParentEntity())->setDeletedAt(new \DateTime('2026-01-02 03:04:05'));
			$target = new RelSoftParentEntity();

			$serializer->deserialize($target, $serializer->serialize($source));
			$this->assertSame('2026-01-02 03:04:05', $target->getDeletedAt()?->format('Y-m-d H:i:s'));

			$serializer->deserialize($target, ['id' => 7]);
			$this->assertSame(7, $target->getId());
			$this->assertNotNull($target->getDeletedAt());
		}

		/**
		 * The proxy of a one-to-one's non-owning side.
		 * @return void
		 */
		public function testInverseScalarProxy(): void {
			$account = $this->em->getCol('range of a is App\Entities\AccountEntity retrieve (a) where a.id = 1')[0];
			$this->assertInstanceOf(AccountEntity::class, $account);
			$proxy = $account->credential;
			$this->assertInstanceOf(ProxyInterface::class, $proxy);

			$this->assertSame('Secret', $proxy->getSecret());
			$this->assertSame(1, $this->em->getPropertyHandler()->get($proxy, 'accountId'));
		}

		/**
		 * A proxy that EntityManager::clear() detached before it was loaded.
		 * @return void
		 */
		public function testDetachedProxy(): void {
			$child = $this->em->getCol('range of c is ' . RelPlainChildOfSoftParentEntity::class . ' retrieve (c) where c.id = 1')[0];
			$this->assertInstanceOf(RelPlainChildOfSoftParentEntity::class, $child);
			$this->assertInstanceOf(ProxyInterface::class, $child->parent);
			$this->assertFalse($child->parent->isInitialized());

			$this->em->clear();

			$this->assertSame('2026-01-02 03:04:05', $child->parent->getDeletedAt()?->format('Y-m-d H:i:s'));
		}
	}
