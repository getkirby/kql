<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Cms\Field as FieldObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Field::class)]
class FieldTest extends TestCase
{
	protected array $methods;

	public function setUp(): void
	{
		parent::setUp();
		$this->methods = FieldObject::$methods;
	}

	public function tearDown(): void
	{
		FieldObject::$methods = $this->methods;
	}

	/**
	 * Allows the core methods in the config,
	 * which must not skip the interceptor either
	 */
	protected function allowQueryMethods(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['allowed' => [
					FieldObject::class . '::query',
					FieldObject::class . '::replace'
				]]],
				'secret' => 'secret'
			]
		]);
	}

	/**
	 * Calls the method like a query does, as `replace()`
	 * is a static method of the interceptor in PHP
	 */
	protected function call(
		FieldObject $object,
		string $method,
		array $args = []
	): mixed {
		return (new Field($object))->__call($method, $args);
	}

	public static function blockedConfigMethodProvider(): array
	{
		return [
			['toPages'],
			['TOPAGES'],
			['shout'],
		];
	}

	#[DataProvider('blockedConfigMethodProvider')]
	public function testBlockedMethodWithBlockedConfig(string $method): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'fieldMethods' => [
				'shout' => fn (FieldObject $field) => $field
			],
			'options' => [
				'kql' => ['methods' => ['blocked' => [
					$object::class . '::toPages',
					$object::class . '::shout'
				]]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		(new Field($object))->$method();
	}

	public function testBlockedMethodWithBlockedConfigForAlias(): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => [$object::class . '::kirbytext']]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::kt()" is not allowed in the API context');

		(new Field($object))->kt();
	}

	public function testCustomMethodWithAliasName(): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'fieldMethods' => [
				'kt' => fn (FieldObject $field) => 'custom'
			],
			'options' => [
				'kql' => ['methods' => ['blocked' => [$object::class . '::kirbytext']]]
			]
		]);

		$this->assertSame('custom', (new Field($object))->kt());
	}

	public function testQuery(): void
	{
		$object = new FieldObject($this->app->site(), 'test', 'site.title');
		$this->assertSame('Test Site', (string)$this->call(object: $object, method: 'query'));

		$object = new FieldObject($this->app->site(), 'test', 'model.children.first.slug');
		$this->assertSame('projects', (string)$this->call(object: $object, method: 'query'));
	}

	public static function queryMethodProvider(): array
	{
		return [
			['query', 'kirby.option("secret")'],
			['QUERY', 'kirby.option("secret")'],
			['replace', 'Hi {{ kirby.option("secret") }}'],
			['REPLACE', 'Hi {{ kirby.option("secret") }}'],
		];
	}

	#[DataProvider('queryMethodProvider')]
	public function testQueryMethodRefusesBlockedMethod(string $method, string $value): void
	{
		$this->allowQueryMethods();

		$object = new FieldObject($this->app->site(), 'test', $value);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::option()" is not allowed in the API context');

		$this->call(object: $object, method: $method);
	}

	#[DataProvider('queryMethodProvider')]
	public function testQueryMethodWithBlockedConfig(string $method, string $value): void
	{
		$object = new FieldObject($this->app->site(), 'test', $value);

		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => [
					$object::class . '::query',
					$object::class . '::replace'
				]]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		$this->call(object: $object, method: $method);
	}

	public function testQueryWithExpect(): void
	{
		$object = new FieldObject($this->app->site(), 'test', 'site.children');

		$this->assertInstanceOf('Kirby\Cms\Pages', $this->call(object: $object, method: 'query', args: ['Kirby\Cms\Pages']));
		$this->assertNull($this->call(object: $object, method: 'query', args: ['Kirby\Cms\Site']));
	}

	public function testQueryWithInvalidQuery(): void
	{
		// the core field method returns `null` for any error
		$object = new FieldObject($this->app->site(), 'test', 'page("missing").title');
		$this->assertNull($this->call(object: $object, method: 'query'));
	}

	public function testQueryWithoutParent(): void
	{
		$object = new FieldObject(null, 'test', 'site.title');
		$this->assertSame('Test Site', (string)$this->call(object: $object, method: 'query'));
	}

	public function testQueryWithoutValue(): void
	{
		$object = new FieldObject($this->app->site(), 'test', '');
		$this->assertNull($this->call(object: $object, method: 'query'));
	}

	public static function blockedMethodProvider(): array
	{
		return [
			['isValid'],
			['ISVALID'],
			['v'],
		];
	}

	#[DataProvider('blockedMethodProvider')]
	public function testRefusesBlockedFieldMethod(string $method): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		(new Field($object))->$method();
	}

	public function testReplace(): void
	{
		$object = new FieldObject($this->app->site(), 'test', 'Hi {{ name }} on {{ site.title }} with {{ model.children.count }} pages');
		$result = $this->call(object: $object, method: 'replace', args: [['name' => 'Homer']]);

		$this->assertSame($object, $result);
		$this->assertSame('Hi Homer on Test Site with 3 pages', $result->value());
	}

	public function testReplaceWithFallback(): void
	{
		$replace = fn (array $args) => $this->call(
			object: new FieldObject($this->app->site(), 'test', 'Hi {{ nobody }}'),
			method: 'replace',
			args: $args
		)->value();

		$this->assertSame('Hi ', $replace([]));
		$this->assertSame('Hi you', $replace([[], 'you']));

		// without a fallback, the placeholder stays
		$this->assertSame('Hi {{ nobody }}', $replace([[], null]));
	}

	public function testReplaceWithoutParent(): void
	{
		$object = new FieldObject(null, 'test', 'Hi {{ site.title }}');
		$this->assertSame('Hi Test Site', $this->call(object: $object, method: 'replace')->value());
	}

	public function testRunsCustomMethodNamedAfterBlockedAliasV(): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'fieldMethods' => [
				'v' => fn (FieldObject $field) => 'custom'
			]
		]);

		$this->assertSame('custom', (new Field($object))->v());
	}
}
