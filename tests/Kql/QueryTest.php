<?php

namespace Kirby\Kql;

use Kirby\Cms\Page;
use Kirby\Exception\PermissionException;
use Kirby\Query\Query as BaseQuery;
use Kirby\Query\Runners\DefaultRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A runner that neither intercepts the query
 * nor keeps a cache separate from core queries
 */
class TestRunner extends DefaultRunner
{
	public static function for(BaseQuery $query): static
	{
		return new static(
			global: $query::$entries,
			cache:  BaseQuery::$cache
		);
	}
}

#[CoversClass(\Kirby\Kql\Query::class)]
class QueryTest extends TestCase
{
	public function tearDown(): void
	{
		BaseQuery::$cache = [];
		Query::$cache     = [];

		parent::tearDown();
	}

	/**
	 * Sets the query runner and an option
	 * that queries must not reach
	 */
	protected function runner(string $runner): void
	{
		$this->app->clone([
			'options' => [
				'query'  => ['runner' => $runner === 'ast' ? DefaultRunner::class : 'legacy'],
				'secret' => 'secret'
			]
		]);
	}

	public function testCacheIsSeparateFromCore(): void
	{
		$this->runner('ast');

		// a core query caches its resolver first
		$query = 'kirby.option("secret")';
		$this->assertSame('secret', (new BaseQuery($query))->resolve());

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::option()" is not allowed in the API context');

		Kql::run($query);
	}

	public function testCacheIsSeparateFromKql(): void
	{
		$this->runner('ast');

		// a KQL query caches its resolver first
		$query = 'kirby.option("secret")';

		try {
			Kql::run($query);
			$this->fail('KQL must refuse the method');
		} catch (PermissionException) {
		}

		$this->assertSame('secret', (new BaseQuery($query))->resolve());
	}

	public function testConstructWithCustomRunner(): void
	{
		$this->app->clone([
			'options' => [
				'query' => ['runner' => TestRunner::class]
			]
		]);

		// the core query keeps the custom runner
		$this->assertInstanceOf(TestRunner::class, (new BaseQuery('site'))->runner);
		$this->assertNotInstanceOf(TestRunner::class, (new Query('site'))->runner);
		$this->assertInstanceOf(DefaultRunner::class, (new Query('site'))->runner);
	}

	public function testConstructWithLegacyRunner(): void
	{
		$this->runner('legacy');

		// the core query keeps the legacy runner
		$this->assertSame('legacy', (new BaseQuery('site'))->runner);
		$this->assertInstanceOf(DefaultRunner::class, (new Query('site'))->runner);
	}

	public function testCustomRunnerIsIntercepted(): void
	{
		$this->app->clone([
			'options' => [
				'query'  => ['runner' => TestRunner::class],
				'secret' => 'secret'
			]
		]);

		// a core query with the custom runner caches its resolver first
		$query = 'kirby.option("secret")';
		$this->assertSame('secret', (new BaseQuery($query))->resolve());

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::option()" is not allowed in the API context');

		Kql::run($query);
	}

	public function testFunctionFromPlugin(): void
	{
		BaseQuery::$entries['secret'] = fn (string $key) => 'secret:' . $key;

		try {
			$this->assertSame('secret:key', Kql::run('secret("key")'));
		} finally {
			unset(BaseQuery::$entries['secret']);
		}
	}

	public function testFunctionFromPluginWithBlockedQueryMethod(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => ['Kirby\Query\Query::secret']]]
			]
		]);

		BaseQuery::$entries['secret'] = fn (string $key) => 'secret:' . $key;

		try {
			$this->expectException(PermissionException::class);
			$this->expectExceptionMessage('The method "Kirby\Query\Query::secret()" is not allowed in the API context');

			Kql::run('secret("key")');
		} finally {
			unset(BaseQuery::$entries['secret']);
		}
	}

	public function testFunctions(): void
	{
		$this->assertSame('about', Kql::run('page("about").slug'));
		$this->assertSame(0, Kql::run('users.count'));
		$this->assertSame('Save', Kql::run('t("save")'));

		// the root model takes precedence over the function
		$this->assertSame('about', Kql::run('page.slug', $this->app->page('about')));
		$this->assertSame('Test Site', Kql::run('site.title', $this->app->page('about')));
	}

	public static function functionProvider(): array
	{
		return [
			['collection("test")', 'collection'],
			['file("about/test.jpg")', 'file'],
			['page("about")', 'page'],
			['page("about").title', 'page'],
			['user("test@getkirby.com")', 'user'],
			['users', 'users'],
			['users.count', 'users'],
		];
	}

	/**
	 * The global functions of the core query stand for
	 * the methods of the app, so the block list applies
	 */
	#[DataProvider('functionProvider')]
	public function testFunctionWithBlockedMethod(
		string $query,
		string $method
	): void {
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => ['Kirby\Cms\App::' . $method]]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::' . $method . '()" is not allowed in the API context');

		Kql::run($query);
	}

	public static function functionWithBlockedQueryMethodProvider(): array
	{
		return [
			['kirby.site', 'kirby'],
			['page("about")', 'page'],
			['t("save")', 't'],
			['users', 'users'],
		];
	}

	/**
	 * Every global function can be blocked with its own
	 * entry, also those that stand for a method of the app
	 */
	#[DataProvider('functionWithBlockedQueryMethodProvider')]
	public function testFunctionWithBlockedQueryMethod(
		string $query,
		string $function
	): void {
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => ['Kirby\Query\Query::' . $function]]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Query\Query::' . $function . '()" is not allowed in the API context');

		Kql::run($query);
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
		$queries = [
			'null ?? kirby.option("secret")',
			'false ?: kirby.option("secret")',
			'true ? kirby.option("secret") : null',
			'site.foo.or(kirby.option("secret"))',
			'site.foo.or([kirby.option("secret")])',
			'site.children.findBy("slug", kirby.option("secret"))',
			'site.foo.or("kirby.option(\'secret\')").query',
			'site.foo.or("{{ kirby.option(\'secret\') }}").replace',
			'site.title.callback((field) => kirby.options)',
		];

		$cases = [];

		foreach (['legacy', 'ast'] as $runner) {
			foreach ($queries as $query) {
				$method = str_contains($query, 'options') ? 'options' : 'option';
				$cases[$runner . ': ' . $query] = [$runner, $query, 'Kirby\Cms\App::' . $method . '()'];
			}
		}

		return $cases;
	}

	#[DataProvider('nestedQueryProvider')]
	public function testResolveNestedQuery(
		string $runner,
		string $query,
		string $method
	): void {
		$this->runner($runner);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $method . '" is not allowed in the API context');

		Kql::run($query);
	}

	public static function nestedQueryResultProvider(): array
	{
		$queries = [
			'null ?? site.title'                                         => 'Test Site',
			'false ?: site.title'                                        => 'Test Site',
			'true ? site.title : "no"'                                   => 'Test Site',
			'site.foo.or(site.title)'                                    => 'Test Site',
			'site.foo.or("fallback")'                                    => 'fallback',
			'site.children.findBy("slug", site.children.last.slug).slug' => 'contact',
			'site.foo.or("site.title").query'                            => 'Test Site',
			'site.foo.or("Hello {{ site.title }}").replace'              => 'Hello Test Site',
			'site.title.callback((field) => field.upper)'                => 'TEST SITE',
		];

		$cases = [];

		foreach (['legacy', 'ast'] as $runner) {
			foreach ($queries as $query => $expected) {
				$cases[$runner . ': ' . $query] = [$runner, $query, $expected];
			}
		}

		return $cases;
	}

	#[DataProvider('nestedQueryResultProvider')]
	public function testResolveNestedQueryResult(
		string $runner,
		string $query,
		string $expected
	): void {
		$this->runner($runner);

		$this->assertSame($expected, Kql::run($query));
	}
}
