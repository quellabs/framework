<?php

	namespace Quellabs\ObjectQuel\Tests\Universal;

	use App\Entities\PostEntity;
	use App\Entities\UserEntity;
	use App\Entities\VersionedEntity;
	use App\Enums\TestEnum;
	use Quellabs\ObjectQuel\Exception\EntityNotFoundException;
	use Quellabs\ObjectQuel\OrmException;
	use Quellabs\ObjectQuel\ProxyGenerator\ProxyInterface;
	use Quellabs\ObjectQuel\Tests\Fixtures\RelationshipEntities\RelDivOrderEntity;
	use Quellabs\ObjectQuel\Tests\ObjectQuelTestCase;

	/**
	 * EntityManager::refresh() and clear().
	 */
	class EntityManagerRefreshTest extends ObjectQuelTestCase {

		/** @var string[] Tables emptied before each test */
		protected array $truncateTables = ['posts', 'users', 'versioned_entities', 'rel_div_order_items', 'rel_div_orders'];

		/**
		 * Two users, with one post by the first.
		 * @return void
		 */
		protected function seedFixtures(): void {
			$this->exec("INSERT INTO users (id, username, password, banned) VALUES (1, 'alice', 'x', FALSE), (2, 'bob', 'x', FALSE)");
			$this->exec("INSERT INTO posts (id, title, content, published, created_at, test_enum, test_json, user_id) VALUES (1, 'Old', '', FALSE, '2025-06-01 12:00:00', 'pending', '{}', 1)");
			$this->exec("INSERT INTO versioned_entities (id, label, version) VALUES (1, 'Old', 1)");
		}

		/**
		 * A query write is invisible to find(), and visible after refresh() on the same object, for every column type.
		 * @return void
		 */
		public function testRefreshReadsEveryColumnAgain(): void {
			$post = $this->em->find(PostEntity::class, 1);

			$this->em->executeQuery('
				range of p is App\Entities\PostEntity
				replace p (title = :title, published = true, createdAt = :date, TestEnum = :enum, testJSON = :json, deletedAt = :date)
				where p.id = 1
			', ['title' => 'New', 'date' => new \DateTime('2026-01-02 03:04:05'), 'enum' => TestEnum::SHIPPED, 'json' => ['a' => 1]]);

			$this->assertSame('Old', $this->em->find(PostEntity::class, 1)->getTitle());

			$this->em->refresh($post);

			$handler = $this->em->getPropertyHandler();
			$this->assertSame($post, $this->em->find(PostEntity::class, 1));
			$this->assertSame('New', $post->getTitle());
			$this->assertTrue($handler->get($post, 'published'));
			$this->assertSame('2026-01-02 03:04:05', $handler->get($post, 'createdAt')->format('Y-m-d H:i:s'));
			$this->assertSame(TestEnum::SHIPPED, $handler->get($post, 'TestEnum'));
			$this->assertSame(['a' => 1], $handler->get($post, 'testJSON'));
			$this->assertNotNull($post->getDeletedAt());

			$this->em->executeQuery('range of p is App\Entities\PostEntity replace p (deletedAt = null) where p.id = 1');
			$this->em->refresh($post);
			$this->assertNull($post->getDeletedAt());
		}

		/**
		 * Unflushed changes, also to the primary key, are gone and nothing is left to flush.
		 * @return void
		 */
		public function testRefreshDiscardsUnflushedChanges(): void {
			$user = $this->em->find(UserEntity::class, 1);
			$user->setUsername('changed');
			$this->em->getPropertyHandler()->set($user, 'id', 2);

			$this->em->refresh($user);
			$this->assertSame(1, $user->getId());
			$this->assertSame('alice', $user->getUsername());

			$this->exec("UPDATE users SET username = 'later' WHERE id = 1");
			$this->em->flush();
			$this->em->refresh($user);
			$this->assertSame('later', $user->getUsername());
		}

		/**
		 * Changes made after a refresh are flushed, with the refreshed version as the lock.
		 * @return void
		 */
		public function testARefreshedEntityCanBeFlushed(): void {
			$entity = $this->em->find(VersionedEntity::class, 1);
			$this->exec("UPDATE versioned_entities SET version = 5 WHERE id = 1");

			$this->em->refresh($entity);
			$entity->setLabel('New');
			$this->em->flush();

			$this->assertSame(6, $entity->getVersion());
			$this->em->refresh($entity);
			$this->assertSame('New', $entity->getLabel());
		}

		/**
		 * A changed foreign key is followed, and not undone by the next flush.
		 * @return void
		 */
		public function testRefreshFollowsAChangedRelation(): void {
			$post = $this->em->find(PostEntity::class, 1);
			$this->assertSame('alice', $post->user->getUsername());
			$this->exec('UPDATE posts SET user_id = 2 WHERE id = 1');

			$this->em->refresh($post);
			$this->assertSame('bob', $post->user->getUsername());

			$post->setTitle('New');
			$this->em->flush();
			$this->em->clear();
			$this->assertSame('bob', $this->em->find(PostEntity::class, 1)->user->getUsername());
		}

		/**
		 * A loaded eager collection is read again at once.
		 * @return void
		 */
		public function testRefreshReloadsACollection(): void {
			$user = $this->em->find(UserEntity::class, 1);
			$this->assertCount(1, $user->posts);
			$this->exec("INSERT INTO posts (id, title, content, published, created_at, test_enum, test_json, user_id) VALUES (2, 'Second', '', FALSE, '2025-06-01 12:00:00', 'pending', '{}', 1)");

			$this->em->refresh($user);
			$this->assertNotNull($this->em->getUnitOfWork()->findEntity(PostEntity::class, ['id' => 2]));
			$this->assertCount(2, $user->posts);

			$this->exec('DELETE FROM posts WHERE id = 1');
			$this->em->refresh($user);
			$this->assertCount(1, $user->posts);

			$this->exec('DELETE FROM posts');
			$this->em->refresh($user);
			$this->assertCount(0, $user->posts);
		}

		/**
		 * A loaded lazy collection is read again when it is used.
		 * @return void
		 */
		public function testRefreshResetsALazyCollection(): void {
			$this->exec('INSERT INTO rel_div_orders (id, customer_id) VALUES (1, NULL)');
			$this->exec('INSERT INTO rel_div_order_items (id, order_id) VALUES (1, 1)');
			$order = $this->em->find(RelDivOrderEntity::class, 1);
			$this->assertCount(1, $order->items);
			$this->exec('INSERT INTO rel_div_order_items (id, order_id) VALUES (2, 1)');

			$this->em->refresh($order);
			$this->assertFalse($order->items->isInitialized());
			$this->assertCount(2, $order->items);
		}

		/**
		 * Refreshing an unloaded proxy loads it.
		 * @return void
		 */
		public function testRefreshLoadsAnUnloadedProxy(): void {
			$post = $this->em->findBy(PostEntity::class, ['title' => 'Old'])[0];
			$proxy = $post->user;
			$this->assertInstanceOf(ProxyInterface::class, $proxy);
			$this->assertFalse($proxy->isInitialized());

			$this->em->refresh($proxy);
			$this->assertTrue($proxy->isInitialized());
			$this->assertSame('alice', $proxy->getUsername());

			$this->exec("UPDATE users SET username = 'renamed' WHERE id = 1");
			$this->em->refresh($proxy);
			$this->assertSame('renamed', $proxy->getUsername());
		}

		/**
		 * A deleted row is reported and leaves the entity as it was.
		 * @return void
		 */
		public function testRefreshOfADeletedRowFails(): void {
			$user = $this->em->find(UserEntity::class, 2);
			$this->exec('DELETE FROM users WHERE id = 2');

			try {
				$this->em->refresh($user);
				$this->fail('The missing row should have been reported.');
			} catch (EntityNotFoundException) {
				$this->assertSame('bob', $user->getUsername());
			}
		}

		/**
		 * Detached, new and removed entities cannot be refreshed.
		 * @return void
		 */
		public function testRefreshRequiresAManagedEntity(): void {
			$detached = $this->em->find(UserEntity::class, 1);
			$this->em->detach($detached);

			$new = (new UserEntity())->setUsername('new')->setPassword('x');
			$this->em->persist($new);

			$removed = $this->em->find(UserEntity::class, 2);
			$this->em->remove($removed);

			foreach ([$detached, $new, $removed] as $entity) {
				try {
					$this->em->refresh($entity);
					$this->fail('The entity should have been refused.');
				} catch (OrmException $e) {
					$this->assertStringContainsString('Cannot refresh', $e->getMessage());
				}
			}

			$this->em->clear();
		}

		/**
		 * After clear() every read gives a new object, and earlier changes are not flushed.
		 * @return void
		 */
		public function testClearDetachesEverything(): void {
			$user = $this->em->find(UserEntity::class, 1);
			$user->setUsername('changed');
			$this->em->persist((new UserEntity())->setUsername('new')->setPassword('x'));
			$this->em->remove($this->em->find(UserEntity::class, 2));

			$this->em->clear();
			$this->em->flush();

			$reloaded = $this->em->find(UserEntity::class, 1);
			$this->assertNotSame($user, $reloaded);
			$this->assertSame('alice', $reloaded->getUsername());
			$this->assertCount(2, $this->em->findBy(UserEntity::class, []));
		}

		/**
		 * An entity loaded before clear() can still load its relations.
		 * @return void
		 */
		public function testALazyRelationStillLoadsAfterClear(): void {
			$post = $this->em->findBy(PostEntity::class, ['title' => 'Old'])[0];
			$this->assertFalse($post->user->isInitialized());
			$user = $this->em->find(UserEntity::class, 2);

			$this->em->clear();

			$this->assertSame('alice', $post->user->getUsername());
			$this->assertSame('alice', $post->user->getUsername());
			$this->assertCount(0, $user->posts);
		}
	}
