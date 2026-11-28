<?php

	namespace Quellabs\ObjectQuel\Tests\Unit;

	use PHPUnit\Framework\TestCase;
	use Quellabs\ObjectQuel\Serialization\Normalizer\DateNormalizer;

	/**
	 * A hydrated date column carries no time of day.
	 */
	class DateNormalizerTest extends TestCase {

		/**
		 * A "Y-m-d" database value hydrates to that date at midnight, not at the current time.
		 * @return void
		 */
		public function testDateStringHydratesAtMidnight(): void {
			$date = (new DateNormalizer([]))->normalize('2026-11-28');

			$this->assertInstanceOf(\DateTime::class, $date);
			$this->assertSame('2026-11-28 00:00:00.000000', $date->format('Y-m-d H:i:s.u'));
		}

		/**
		 * Two hydrations of the same date compare equal regardless of when they ran.
		 * @return void
		 */
		public function testSameDateHydratesEqual(): void {
			$normalizer = new DateNormalizer([]);
			$first = $normalizer->normalize('2026-11-28');
			usleep(1000);
			$second = $normalizer->normalize('2026-11-28');

			$this->assertEquals($first, $second);
		}

		/**
		 * The zero date and malformed input still hydrate to null.
		 * @return void
		 */
		public function testZeroAndMalformedDatesHydrateToNull(): void {
			$normalizer = new DateNormalizer([]);

			$this->assertNull($normalizer->normalize('0000-00-00'));
			$this->assertNull($normalizer->normalize('not-a-date'));
			$this->assertNull($normalizer->normalize(null));
		}
	}
