<?php

	namespace Quellabs\Canvas\Tests\Fixtures\Scheduler;

	use Quellabs\Contracts\Scheduler\JobInterface;

	/**
	 * Job whose behavior is chosen through the SCRIPTED_JOB environment
	 * variable, since the runner only passes the class name to its subprocess.
	 */
	class ScriptedJob implements JobInterface {

		/**
		 * Runs the selected behavior.
		 * @return void
		 */
		public function handle(): void {
			switch (getenv('SCRIPTED_JOB')) {
				case 'swallow':
					$this->loopSwallowingExceptions();
					break;

				case 'stuck-database':
					$this->connectToSilentDatabase();
					break;

				case 'ignore-sigterm':
					pcntl_signal(SIGTERM, SIG_IGN);
					sleep(20);
					break;

				case 'noisy':
					fwrite(STDERR, str_repeat(' ', 128 * 1024));
					break;

				case 'fail':
					throw new \RuntimeException('The job failed.');

				case 'die':
					exit(3);
			}
		}

		/**
		 * Returns the time limit in seconds.
		 * @return int
		 */
		public function getTimeout(): int {
			return 2;
		}

		/**
		 * Returns how often a failed job is retried.
		 * @return int
		 */
		public function getMaxRetries(): int {
			return 0;
		}

		/**
		 * Works for 20 seconds, catching everything, as a batch job does per item.
		 * @return void
		 */
		private function loopSwallowingExceptions(): void {
			for ($i = 0; $i < 20; $i++) {
				try {
					sleep(1);
				} catch (\Throwable) {
					continue;
				}
			}
		}

		/**
		 * Connects to a server that accepts the connection but never answers.
		 * @return void
		 */
		private function connectToSilentDatabase(): void {
			$server = stream_socket_server('tcp://127.0.0.1:0');
			$port = parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT);

			new \PDO("mysql:host=127.0.0.1;port={$port}", 'user', 'secret', [\PDO::ATTR_TIMEOUT => 20]);
		}
	}
