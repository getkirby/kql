<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(App::class)]
class AppTest extends TestCase
{
	public function testVersionReturnsNullForUserWithoutSystemAccess(): void
	{
		$app = $this->app->clone([
			'roles' => [['name' => 'editor', 'permissions' => ['access' => ['system' => false]]]],
			'users' => [['email' => 'homer@example.com', 'role' => 'editor']]
		]);

		$app->impersonate('homer@example.com');

		$this->assertNull((new App($app))->version());
	}

	public function testVersionReturnsNullWithoutUser(): void
	{
		$this->assertNull((new App($this->app))->version());
	}

	public function testVersionReturnsVersionForUserWithSystemAccess(): void
	{
		$this->app->impersonate('kirby');

		$this->assertSame($this->app->version(), (new App($this->app))->version());
	}
}
