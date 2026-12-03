<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\User as UserObject;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(User::class)]
class UserTest extends TestCase
{
	public function testUsernameReturns0ForUserNamed0(): void
	{
		$user = new User(new UserObject(['email' => 'homer@example.com', 'name' => '0']));

		$this->assertSame('0', $user->username());
	}

	public function testUsernameReturnsEmailForNameListedInKqlMethodsBlocked(): void
	{
		$this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\User::name']]]]]);

		$user = new User(new UserObject(['email' => 'homer@example.com', 'name' => 'Homer']));

		$this->assertSame('homer@example.com', $user->username());
	}

	public function testUsernameReturnsEmailForUserWithoutName(): void
	{
		$user = new User(new UserObject(['email' => 'homer@example.com']));

		$this->assertSame('homer@example.com', $user->username());
	}

	public function testUsernameReturnsNameForEmailListedInKqlMethodsBlocked(): void
	{
		$this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\User::email']]]]]);

		$user = new User(new UserObject(['email' => 'homer@example.com', 'name' => 'Homer']));

		$this->assertSame('Homer', $user->username());
	}

	public function testUsernameReturnsNullForUserWithoutNameAndEmailListedInKqlMethodsBlocked(): void
	{
		$this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\User::email']]]]]);

		$user = new User(new UserObject(['email' => 'homer@example.com']));

		$this->assertNull($user->username());
	}
}
