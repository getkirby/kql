<?php

namespace Kirby\Kql;

use Kirby\Cms\Page;
use Kirby\Exception\PermissionException;
use Kirby\Query\Query as BaseQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Query::class)]
class QueryTest extends TestCase
{
	public function setUp(): void
	{
		parent::setUp();

		// an option that queries must not reach
		$this->app->clone([
			'options' => [
				'secret' => 'secret'
			]
		]);
	}

	public function tearDown(): void
	{
		BaseQuery::$cache = [];

		parent::tearDown();
	}

	public function testCacheIsSeparateFromCore(): void
	{
		// a core query caches the query first
		$query = 'kirby.option("secret")';
		$this->assertSame('secret', (new BaseQuery($query))->resolve());

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::option()" is not allowed in the API context');

		Kql::run($query);
	}

	public function testCacheIsSeparateFromKql(): void
	{
		// a KQL query caches the query first
		$query = 'kirby.option("secret")';

		try {
			Kql::run($query);
			$this->fail('KQL must refuse the method');
		} catch (PermissionException) {
		}

		$this->assertSame('secret', (new BaseQuery($query))->resolve());
	}

	public function testIntercept(): void
	{
		// non-object
		$query = new Query('foo.bar');
		$result = $query->intercept('test');
		$this->assertSame('test', $result);

		// object with an interceptor: the query gets a proxy
		$result = $query->intercept(new Page(['slug' => 'test']));
		$this->assertInstanceOf(QueryProxy::class, $result);
		$this->assertSame('test', $result->slug());

		// object without an interceptor
		$object = new TestObject();
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "Kirby\Kql\TestObject" is not supported');
		$query->intercept($object);
	}

	public function testInterceptAllowedClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['classes' => ['allowed' => [TestObject::class]]]
			]
		]);

		// an allowed class has no interceptor,
		// so the query gets the object itself
		$object = new TestObject();
		$query  = new Query('test.more');

		$this->assertSame($object, $query->intercept($object));
		$this->assertSame('no', $query->resolve(['test' => $object]));
	}

	public static function nestedQueryProvider(): array
	{
		return [
			['null ?? kirby.option("secret")', 'option'],
			['false ?: kirby.option("secret")', 'option'],
			['true ? kirby.option("secret") : null', 'option'],
			['site.foo.or(kirby.option("secret"))', 'option'],
			['site.foo.or([kirby.option("secret")])', 'option'],
			['site.children.findBy("slug", kirby.option("secret"))', 'option'],
			['site.foo.or("kirby.option(\'secret\')").query', 'option'],
			['site.foo.or("{{ kirby.option(\'secret\') }}").replace', 'option'],
			['site.title.callback((field) => kirby.options)', 'options'],
		];
	}

	#[DataProvider('nestedQueryProvider')]
	public function testResolveNestedQuery(string $query, string $method): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::' . $method . '()" is not allowed in the API context');

		Kql::run($query);
	}

	public static function nestedQueryResultProvider(): array
	{
		return [
			['null ?? site.title', 'Test Site'],
			['false ?: site.title', 'Test Site'],
			['true ? site.title : "no"', 'Test Site'],
			['site.foo.or(site.title)', 'Test Site'],
			['site.foo.or("fallback")', 'fallback'],
			['site.children.findBy("slug", site.children.last.slug).slug', 'contact'],
			['site.foo.or("site.title").query', 'Test Site'],
			['site.foo.or("Hello {{ site.title }}").replace', 'Hello Test Site'],
			['site.title.callback((field) => field.upper)', 'TEST SITE'],
		];
	}

	#[DataProvider('nestedQueryResultProvider')]
	public function testResolveNestedQueryResult(string $query, string $expected): void
	{
		$this->assertSame($expected, Kql::run($query));
	}
}
