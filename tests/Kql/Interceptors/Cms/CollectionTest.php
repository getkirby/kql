<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Page as PageObject;
use Kirby\Cms\Pages as PagesObject;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Kql;
use Kirby\Kql\TestCase;
use Kirby\Query\Runners\DefaultRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Collection::class)]
#[CoversClass(Pages::class)]
#[CoversClass(Users::class)]
class CollectionTest extends TestCase
{
	public function tearDown(): void
	{
		PageObject::$methods = [];
	}

	public function testFilterByAppliesArrayOfFilters(): void
	{
		$pages = new Pages($this->app->site()->children());

		$this->assertSame(['projects'], $pages->filterBy([
			['slug', '!=', 'about'],
			['slug', '!=', 'contact']
		])->keys());
	}

	public function testFilterByReadsContentFieldInsteadOfCustomMethod(): void
	{
		$app = $this->app->clone([
			'pageMethods' => ['secret' => fn () => 'method'],
			'site'        => [
				'children' => [
					['slug' => 'a', 'content' => ['secret' => 'field']],
					['slug' => 'b']
				]
			]
		]);

		$pages = new Pages($app->site()->children());

		$this->assertSame(['a'], $pages->filterBy('secret', 'field')->keys());
	}

	public static function filterWithoutListProvider(): array
	{
		return [
			[['Kirby\Toolkit\Str', 'length']],
			[['Kirby\\\\Toolkit\\\\Str', 'length']],
			[['slug', 'about']],
			[[['attribute' => 'slug']]],
		];
	}

	#[DataProvider('filterWithoutListProvider')]
	public function testFilterByRefusesFilterThatIsNoList(array $filters): void
	{
		$pages = new Pages($this->app->site()->children());

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Each filter must be a list of arguments in the API context');

		$pages->filterBy($filters);
	}

	public function testFilterByRefusesAttributeListedInKqlMethodsBlockedInArrayOfFilters(): void
	{
		$app = $this->app->clone([
			'options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\User::email']]]],
			'users'   => [['email' => 'homer@example.com']]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\User::email()" is not allowed in the API context');

		(new Users($app->users()))->filterBy([['email', 'homer@example.com']]);
	}

	public function testFilterByRefusesRootOfPageInClosure(): void
	{
		$this->app->clone(['options' => ['query' => ['runner' => DefaultRunner::class]]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Page::root()" is not allowed in the API context');

		Kql::run('site.children.filterBy((page) => page.root() == "x")');
	}

	public function testFindByReadsContentFieldInsteadOfCustomMethod(): void
	{
		$app = $this->app->clone([
			'pageMethods' => ['secret' => fn () => 'method'],
			'site'        => [
				'children' => [
					['slug' => 'a', 'content' => ['secret' => 'field']],
					['slug' => 'b']
				]
			]
		]);

		$pages = new Pages($app->site()->children());

		$this->assertSame('a', $pages->findBy('secret', 'field')->id());
	}

	public static function groupByCaseProvider(): array
	{
		return [
			[true, ['news' => ['a', 'b'], '' => ['c']]],
			[1, ['news' => ['a', 'b'], '' => ['c']]],
			[false, ['News' => ['a'], 'news' => ['b'], '' => ['c']]],
		];
	}

	#[DataProvider('groupByCaseProvider')]
	public function testGroupByGroupsPagesByField(bool|int $caseInsensitive, array $expected): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'a', 'content' => ['category' => 'News']],
					['slug' => 'b', 'content' => ['category' => 'news']],
					['slug' => 'c', 'content' => ['category' => '']]
				]
			]
		]);

		$groups = (new Pages($app->site()->children()))->groupBy('category', $caseInsensitive);

		$this->assertSame($expected, $groups->toArray(fn ($group) => $group->keys()));
		$this->assertInstanceOf(PagesObject::class, $groups->first());
	}

	public function testGroupByRefusesPageWithNum0(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'a', 'num' => 0],
					['slug' => 'b', 'num' => 1],
					['slug' => 'c', 'num' => 2]
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid grouping value for key: a');

		(new Pages($app->site()->children()))->groupBy('num');
	}

	public function testPluckReadsContentFieldInsteadOfCustomMethod(): void
	{
		$app = $this->app->clone([
			'pageMethods' => ['secret' => fn () => 'value']
		]);

		$fields = (new Pages($app->site()->children()))->pluck('secret');

		$this->assertSame(['', '', ''], array_map(strval(...), $fields));
	}

	public static function arrayAttributeProvider(): array
	{
		return [
			['groupBy', ['Kirby\Toolkit\Str', 'length']],
			['sortBy', ['Kirby\Toolkit\Str', 'length']],
		];
	}

	#[DataProvider('arrayAttributeProvider')]
	public function testRefusesArrayAsAttribute(string $method, array $attribute): void
	{
		$pages = new Pages($this->app->site()->children());

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The attribute must be a string in the API context');

		$pages->$method($attribute);
	}

	public static function attributeMethodProvider(): array
	{
		return [
			['filterBy'],
			['findBy'],
			['groupBy'],
			['pluck'],
			['sortBy'],
		];
	}

	#[DataProvider('attributeMethodProvider')]
	public function testRefusesAttributeListedInKqlMethodsBlocked(string $method): void
	{
		$app = $this->app->clone([
			'options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\User::email']]]],
			'users'   => [['email' => 'homer@example.com']]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\User::email()" is not allowed in the API context');

		(new Users($app->users()))->$method('email', 'homer@example.com');
	}

	public function testSortBySortsDescendingWithDesc(): void
	{
		$pages = new Pages($this->app->site()->children());

		$this->assertSame(['projects', 'contact', 'about'], $pages->sortBy('slug', 'Desc', SORT_NATURAL)->keys());
	}
}
