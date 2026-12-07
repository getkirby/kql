<?php

namespace Kirby\Kql;

use Exception;
use Kirby\Cms\App;
use Kirby\Cms\ModelPermissions;
use Kirby\Kql\Interceptors\Cms\Collection;
use Kirby\Query\Query as BaseQuery;
use Kirby\Toolkit\Collection as BaseCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * With `permissions`, which the query endpoint
 * of the API sets, queries only reach the models that
 * the current user may access or list, like in the
 * REST API of the core
 */
#[CoversClass(Collection::class)]
#[CoversClass(Interceptor::class)]
#[CoversClass(Kql::class)]
#[CoversClass(Query::class)]
#[CoversClass(QueryProxy::class)]
class PermissionsTest extends TestCase
{
	public function setUp(): void
	{
		ModelPermissions::$cache = [];

		$this->app = new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'blueprints' => [
				'pages/hidden' => ['options' => ['list' => ['editor' => false]]],
				'pages/secret' => ['options' => ['access' => ['editor' => false]]],
			],
			'roles' => [
				['name' => 'admin'],
				[
					'name'        => 'editor',
					'permissions' => [
						'users' => ['access' => false, 'list' => false]
					]
				]
			],
			'site' => [
				'children' => [
					[
						'slug'    => 'about',
						'content' => ['author' => 'user://admin']
					],
					[
						'slug'     => 'hidden',
						'template' => 'hidden'
					],
					[
						'slug'     => 'secret',
						'template' => 'secret'
					]
				]
			],
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'id'    => 'admin',
					'role'  => 'admin'
				],
				[
					'email' => 'editor@getkirby.com',
					'id'    => 'editor',
					'role'  => 'editor'
				],
				[
					'email' => 'other@getkirby.com',
					'id'    => 'other',
					'role'  => 'editor'
				]
			]
		]);

		$this->app->impersonate('editor@getkirby.com');
	}

	public function tearDown(): void
	{
		Interceptor::$permissions = false;
		ModelPermissions::$cache = [];

		parent::tearDown();
	}

	protected function query(array|string $query): mixed
	{
		return Kql::run(input: $query, permissions: true);
	}

	public function testAdminSeesAllUsers(): void
	{
		$this->app->impersonate('admin@getkirby.com');

		$this->assertSame(
			['admin@getkirby.com', 'editor@getkirby.com', 'other@getkirby.com'],
			$this->query('kirby.users.pluck("email")')
		);
	}

	public static function inaccessibleModelAsValueProvider(): array
	{
		return [
			['kirby.user("admin@getkirby.com") ? "yes" : "no"', 'no'],
			['user("admin") ? "yes" : "no"', 'no'],
			['kirby.user("admin") != null', false],
			['kirby.user("admin") ?? "none"', 'none'],
			['site.foo.or(kirby.user("admin@getkirby.com"))', ''],
			['site.foo.or(kirby.user.next)', ''],
			['page("secret") ? "yes" : "no"', 'no'],
			['site.foo.or(site.find("secret"))', ''],
			['kirby.users.findBy("id", "editor").next ? "yes" : "no"', 'no'],
			['kirby.users.filterBy("next", "!=", null).count', 0],
		];
	}

	/**
	 * A query that uses a model only as a value, e.g. in a
	 * condition, gets the same as for a model that does not exist
	 */
	#[DataProvider('inaccessibleModelAsValueProvider')]
	public function testInaccessibleModelAsValue(
		string $query,
		mixed $expected
	): void {
		$this->assertSame($expected, $this->query($query));
	}

	public function testInaccessibleModelFromCustomFunction(): void
	{
		BaseQuery::$entries['secret'] = fn () => App::instance()->page('secret');

		try {
			$this->assertNull($this->query('secret'));
			$this->assertSame('no', $this->query('secret() ? "yes" : "no"'));
		} finally {
			unset(BaseQuery::$entries['secret']);
		}
	}

	public function testInaccessiblePageIsLikeMissingPage(): void
	{
		$this->assertNull($this->query('page("secret")'));
		$this->assertNull($this->query('site.find("secret")'));
		$this->assertSame(['about'], $this->query('site.children'));
		$this->assertSame(1, $this->query('site.index.count'));
	}

	public function testInaccessibleUserIsLikeMissingUser(): void
	{
		$this->assertNull($this->query('kirby.user("admin@getkirby.com")'));
		$this->assertNull($this->query('user("admin")'));
		$this->assertNull($this->query('page("about").author.toUser'));
		$this->assertSame([], $this->query('page("about").author.toUsers.pluck("email")'));
	}

	public function testInaccessibleUserInChain(): void
	{
		$missing = null;

		try {
			$this->query('kirby.user("missing@getkirby.com").email');
		} catch (Exception $e) {
			$missing = $e->getMessage();
		}

		// the same error as for a user that does not exist
		$this->expectException(Exception::class);
		$this->expectExceptionMessage($missing);

		$this->query('kirby.user("admin@getkirby.com").email');
	}

	public function testQueriesApplyPermissionsToEachQuery(): void
	{
		$input = [
			'queries' => [
				'children' => 'site.children.pluck("id")',
				'secret'   => 'page("secret")'
			]
		];

		$this->assertSame(['about', 'hidden', 'secret'], Kql::run($input)['children']);
		$this->assertSame(['children' => ['about'], 'secret' => null], $this->query($input));
	}

	public function testRolesOnlyHoldTheAccessibleRoles(): void
	{
		$this->assertSame(['admin', 'editor'], Kql::run('kirby.roles.pluck("id")'));

		// roles have no `isListable()`, so their `isAccessible()` decides
		$this->assertSame(['editor'], $this->query('kirby.roles.pluck("id")'));
	}

	public function testRunRestoresPermissions(): void
	{
		$this->query('site.children');
		$this->assertFalse(Interceptor::$permissions);

		try {
			$this->query('site.children.first.delete');
		} catch (Exception) {
		}

		$this->assertFalse(Interceptor::$permissions);
	}

	public function testRunWithoutPermissions(): void
	{
		// e.g. `kql()` in PHP code, which reaches all models
		// like the rest of the site's code
		$this->assertSame(
			['admin@getkirby.com', 'editor@getkirby.com', 'other@getkirby.com'],
			Kql::run('kirby.users.pluck("email")')
		);

		$this->assertSame('secret', Kql::run('page("secret").slug'));
	}

	public function testSearchOnlyFindsListablePages(): void
	{
		$this->assertSame(['hidden'], Kql::run('site.search("hidden").pluck("id")'));
		$this->assertSame([], $this->query('site.search("hidden").pluck("id")'));
		$this->assertSame(0, $this->query('site.search("secret").count'));
	}

	public function testSelectFiltersCollections(): void
	{
		$result = $this->query([
			'query'  => 'kirby.users',
			'select' => ['email' => true]
		]);

		$this->assertSame([['email' => 'editor@getkirby.com']], $result);

		$result = $this->query([
			'query'      => 'site.children',
			'select'     => ['slug' => true],
			'pagination' => ['limit' => 10]
		]);

		$this->assertSame([['slug' => 'about']], $result['data']);
		$this->assertSame(1, $result['pagination']['total']);
	}

	public function testUnlistablePageIsAccessible(): void
	{
		$this->assertSame('hidden', $this->query('page("hidden").slug'));
		$this->assertNotContains('hidden', $this->query('site.children'));
	}

	public function testUsersOnlyHoldTheListableUsers(): void
	{
		$this->assertSame(['editor@getkirby.com'], $this->query('kirby.users.pluck("email")'));
		$this->assertSame('editor@getkirby.com', $this->query('kirby.users.first.email'));
		$this->assertSame(1, $this->query('kirby.users.count'));
		$this->assertSame('editor@getkirby.com', $this->query('kirby.user.email'));
	}

	public function testVisible(): void
	{
		$this->assertSame('foo', Interceptor::visible('foo'));

		// without the check, everything stays
		$secret = $this->app->page('secret');
		$this->assertSame($secret, Interceptor::visible($secret));

		Interceptor::$permissions = true;

		$this->assertNull(Interceptor::visible($secret));
		$this->assertSame(['about'], Interceptor::visible($this->app->site()->children())->keys());

		// objects without permissions stay
		$object = new TestObject();
		$this->assertSame($object, Interceptor::visible($object));
	}

	public function testVisibleKeepsItemsWithoutPermissions(): void
	{
		Interceptor::$permissions = true;

		$collection = new BaseCollection([
			'object' => new TestObject(),
			'string' => 'foo'
		]);

		$this->assertSame(['object', 'string'], Interceptor::visible($collection)->keys());
	}
}
