<?php

	namespace Quellabs\CanvasSchedulerRedis\Tests;

	use PHPUnit\Framework\TestCase;
	use Predis\Client;
	use Predis\Connection\ConnectionException;
	use Predis\Connection\Resource\Exception\StreamInitException;
	use Quellabs\Canvas\Scheduler\Redis\JobEnvelope;
	use Quellabs\Canvas\Scheduler\Redis\RedisQueue;
	use Quellabs\Contracts\Scheduler\QueueableInterface;

	/**
	 * Runs the queue against a local Redis server, and is skipped without one.
	 */
	class RedisQueueTest extends TestCase {

		/** @var Client Connection to the local server */
		private Client $redis;

		/** @var RedisQueue The queue under test */
		private RedisQueue $queue;

		/** @var string Key prefix unique to the test, so no other data is touched */
		private string $prefix;

		/**
		 * Connects to the server.
		 * @return void
		 */
		protected function setUp(): void {
			$this->redis = new Client(['scheme' => 'tcp', 'host' => '127.0.0.1', 'port' => 6379, 'timeout' => 1]);
			$this->prefix = 'canvas-test-' . bin2hex(random_bytes(8));
			$this->queue = new RedisQueue($this->redis, 'default', $this->prefix);

			try {
				$this->redis->connect();
			} catch (ConnectionException|StreamInitException) {
				$this->markTestSkipped('Requires a Redis server on 127.0.0.1:6379.');
			}
		}

		/**
		 * Removes the test's keys.
		 * @return void
		 */
		protected function tearDown(): void {
			if (!$this->redis->isConnected()) {
				return;
			}

			$keys = $this->redis->keys("{$this->prefix}:*");

			if ($keys !== []) {
				$this->redis->del($keys);
			}

			$this->redis->disconnect();
		}

		/**
		 * Creates a job that may run twice.
		 * @param string $title
		 * @return QueueableInterface
		 */
		private function createJob(string $title): QueueableInterface {
			return new QueueTestJob($title);
		}

		/**
		 * Takes the next job off the queue.
		 * @return JobEnvelope
		 */
		private function popJob(): JobEnvelope {
			$envelope = $this->queue->pop(1);
			$this->assertNotNull($envelope);

			return $envelope;
		}

		/**
		 * Returns whether the job is marked as being executed.
		 * @param JobEnvelope $envelope
		 * @return bool
		 */
		private function isReserved(JobEnvelope $envelope): bool {
			return $this->redis->exists("{$this->prefix}:reserved:default:{$envelope->id}") === 1;
		}

		/**
		 * Waiting on an empty queue ends without a job.
		 * @return void
		 */
		public function testPopReturnsNullWhenTheQueueStaysEmpty(): void {
			$this->assertNull($this->queue->pop(1));
		}

		/**
		 * Jobs come back in order and unchanged, including line breaks.
		 * @return void
		 */
		public function testJobsComeBackInOrderAndUnchanged(): void {
			$this->queue->push($this->createJob("line\r\nbreak é"));
			$this->queue->push($this->createJob('second'));
			$this->assertSame(2, $this->queue->size());

			$this->assertSame(['title' => "line\r\nbreak é"], $this->popJob()->payload);
			$this->assertSame(['title' => 'second'], $this->popJob()->payload);
			$this->assertSame(0, $this->queue->size());
		}

		/**
		 * A job is reserved until it is acknowledged.
		 * @return void
		 */
		public function testAcknowledgeReleasesTheReservation(): void {
			$this->queue->push($this->createJob('job'));
			$envelope = $this->popJob();
			$this->assertTrue($this->isReserved($envelope));

			$this->queue->acknowledge($envelope);
			$this->assertFalse($this->isReserved($envelope));
		}

		/**
		 * A failing job is retried, and moves to the failed list after its last attempt.
		 * @return void
		 */
		public function testFailRetriesUntilTheAttemptsRunOut(): void {
			$this->queue->push($this->createJob('job'));
			$first = $this->popJob();
			$this->queue->fail($first);
			$this->assertFalse($this->isReserved($first));
			$this->assertSame(0, $this->queue->failedCount());

			$second = $this->popJob();
			$this->assertSame(1, $second->attempts);

			$this->queue->fail($second);
			$this->assertSame(1, $this->queue->failedCount());
			$this->assertSame(0, $this->queue->size());
		}

		/**
		 * A malformed message is dropped.
		 * @return void
		 */
		public function testPopDropsAMalformedMessage(): void {
			$this->redis->rpush("{$this->prefix}:queue:default", ['not json']);

			$this->assertNull($this->queue->pop(1));
			$this->assertSame(0, $this->queue->size());
		}
	}

	/**
	 * Job that may run twice.
	 */
	class QueueTestJob implements QueueableInterface {

		/** @var string Payload value */
		private string $title;

		/**
		 * QueueTestJob constructor
		 * @param string $title
		 */
		public function __construct(string $title) {
			$this->title = $title;
		}

		/**
		 * Does nothing.
		 * @return void
		 */
		public function handle(): void {
		}

		/**
		 * Returns the constructor arguments.
		 * @return array<string, mixed>
		 */
		public function getPayload(): array {
			return ['title' => $this->title];
		}

		/**
		 * Returns how many attempts the job gets.
		 * @return int
		 */
		public function getMaxRetries(): int {
			return 2;
		}

		/**
		 * Returns the time limit in seconds.
		 * @return int
		 */
		public function getTimeout(): int {
			return 5;
		}
	}
