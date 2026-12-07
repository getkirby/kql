<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\User as UserObject;
use Kirby\Content\Field;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Model::class)]
class ModelTest extends TestCase
{
	public function testModifiedFormatsWithDateAsDateHandler(): void
	{
		$user = new User(new UserObject(['email' => 'homer@example.com']));

		$this->assertMatchesRegularExpression('/^\d{4}$/', $user->modified('Y', 'date'));
	}

	public function testModifiedRefusesFieldAsDateHandler(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The date handler is not allowed in the API context');

		(new Site($this->app->site()))->modified('Y', new Field(null, 'handler', 'date'));
	}

	public function testModifiedRefusesStrtoupperAsDateHandler(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The date handler is not allowed in the API context');

		(new Site($this->app->site()))->modified('Y', 'strtoupper');
	}

	public function testModifiedReturnsTimestampWithoutArguments(): void
	{
		$user = new User(new UserObject(['email' => 'homer@example.com']));

		$this->assertIsNumeric($user->modified());
	}

	public function testPermissionsReturnsArray(): void
	{
		$this->app->impersonate('kirby');

		$this->assertTrue((new Site($this->app->site()))->permissions()['update']);
	}

	public function testRefusesTextForContentListedInKqlMethodsBlocked(): void
	{
		$app = $this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\Page::content']]]]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Page::text()" is not allowed in the API context');

		(new Page($app->page('projects')))->text();
	}

	public function testRefusesVersionForContentListedInKqlMethodsBlocked(): void
	{
		$app = $this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\Page::content']]]]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Page::version()" is not allowed in the API context');

		(new Page($app->page('projects')))->version();
	}

	public function testSearchFindsPagesInIndex(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'a',
						'children' => [
							['slug' => 'c', 'content' => ['secret' => 'hunter2']]
						]
					],
					['slug' => 'b']
				]
			]
		]);

		$this->assertSame(['a/c'], (new Site($app->site()))->search('hunter2', 'secret')->keys());
	}

	public function testSearchFindsPagesInIndexOfPage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'a',
						'children' => [
							['slug' => 'c', 'content' => ['secret' => 'hunter2']]
						]
					],
					['slug' => 'b', 'content' => ['secret' => 'hunter2']]
				]
			]
		]);

		$this->assertSame(['a/c'], (new Page($app->page('a')))->search('hunter2', 'secret')->keys());
	}

	public function testSearchRefusesIndexWithContentListedInKqlMethodsBlocked(): void
	{
		$app = $this->app->clone([
			'options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\Page::content']]]],
			'site'    => [
				'children' => [
					['slug' => 'a', 'content' => ['secret' => 'hunter2']]
				]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Page::content()" is not allowed in the API context');

		(new Site($app->site()))->search('hunter2', 'secret');
	}

	public function testUuidReturnsNullWithContentUuidFalse(): void
	{
		$app = $this->app->clone(['options' => ['content' => ['uuid' => false]]]);

		$this->assertNull((new Site($app->site()))->uuid());
	}

	public function testVersionRefusesChangesWithoutUser(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The changes version is not allowed in the API context without a user');

		(new Site($this->app->site()))->version('changes');
	}

	public function testVersionReturnsChangesForUser(): void
	{
		$this->app->impersonate('kirby');

		$this->assertSame('changes', (new Site($this->app->site()))->version('changes')->id()->value());
	}

	public function testVersionReturnsChangesWithoutAuth(): void
	{
		$app = $this->app->clone(['options' => ['kql' => ['auth' => false]]]);

		$this->assertSame('changes', (new Site($app->site()))->version('changes')->id()->value());
	}

	public function testVersionReturnsLatestWithoutUser(): void
	{
		$this->assertSame('latest', (new Site($this->app->site()))->version()->id()->value());
	}
}
