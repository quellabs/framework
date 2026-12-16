<?php

declare(strict_types=1);

	namespace Quellabs\ObjectQuel\Tests\Unit\Annotations;

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use Quellabs\AnnotationReader\Annotation\AnnotationFactory;
	use Quellabs\ObjectQuel\Annotations\Orm\ManyToOne;
	use Quellabs\ObjectQuel\Annotations\Orm\OneToOne;

	/**
	 * The to-one relation annotations share a base class; the annotation cache
	 * rebuilds them from getParameters(), which must still see every parameter.
	 */
	class ToOneRelationParametersTest extends TestCase {

		/**
		 * Both concrete to-one relation annotation classes.
		 * @return array<string, array{class-string<ManyToOne|OneToOne>, string}>
		 */
		public static function relationClasses(): array {
			return [
				'ManyToOne' => [ManyToOne::class, 'ManyToOne'],
				'OneToOne'  => [OneToOne::class, 'OneToOne']
			];
		}

		/**
		 * getParameters() returns every constructor parameter and rebuilds an equal annotation.
		 * @param class-string<ManyToOne|OneToOne> $class
		 * @return void
		 */
		#[DataProvider('relationClasses')]
		public function testParametersRoundTripThroughFactory(string $class): void {
			$annotation = new $class('App\\Entities\\CustomerEntity', null, null, ['a', 'b'], ['c', 'd'], 'lazy');

			$parameters = $annotation->getParameters();
			$rebuilt = AnnotationFactory::create($class, $parameters);

			self::assertSame([
				'targetEntity'      => 'App\\Entities\\CustomerEntity',
				'referencedColumn'  => null,
				'localColumn'       => null,
				'localColumns'      => ['a', 'b'],
				'referencedColumns' => ['c', 'd'],
				'fetch'             => 'LAZY'
			], $parameters);
			self::assertInstanceOf($class, $rebuilt);
			self::assertSame($parameters, $rebuilt->getParameters());
		}

		/**
		 * Validation errors name the concrete annotation.
		 * @param class-string<ManyToOne|OneToOne> $class
		 * @param string $annotationName
		 * @return void
		 */
		#[DataProvider('relationClasses')]
		public function testValidationErrorNamesConcreteAnnotation(string $class, string $annotationName): void {
			$this->expectException(\InvalidArgumentException::class);
			$this->expectExceptionMessage("{$annotationName}:");

			new $class('App\\Entities\\CustomerEntity', 'id', null, ['a'], ['b']);
		}
	}
