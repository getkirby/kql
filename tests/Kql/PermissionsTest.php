<?php

namespace Kirby\Kql;

use Exception;
use Kirby\Cms\App;
use Kirby\Cms\ModelPermissions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * With `permissions`, which the query endpoint
 * of the API sets, queries only reach the models that
 * the current user may access or list, like in the
 * REST API of the core
 */
#[CoversClass(Interceptor::class)]
#[CoversClass(Kql::class)]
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
}
