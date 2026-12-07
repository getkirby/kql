<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Collection as CollectionObject;
use Kirby\Cms\Page as PageObject;
use Kirby\Cms\Pages as PagesObject;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Kql;
use Kirby\Kql\TestCase;
use Kirby\Query\Runners\DefaultRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Blocks::class)]
#[CoversClass(Collection::class)]
#[CoversClass(Files::class)]
#[CoversClass(Layouts::class)]
#[CoversClass(Pages::class)]
#[CoversClass(Structure::class)]
#[CoversClass(Users::class)]
class CollectionTest extends TestCase
{
	public function tearDown(): void
	{
		PageObject::$methods = [];
	}

	public static function closureQueryProvider(): array
	{
		return [
			['site.children.filterBy((page) => page.slug == "about")', ['about']],
			['site.children.filterBy([[(page) => page.slug == "about"]])', ['about']],
			['site.children.groupBy((page) => page.template)', ['default']],
			['site.children.sortBy((page) => page.slug, "desc")', ['projects', 'contact', 'about']],
		];
	}

	#[DataProvider('closureQueryProvider')]
	public function testAppliesClosure(string $query, array $expected): void
	{
		$this->assertSame($expected, Kql::run($query));
	}

	public function testBlocksToArray(): void
	{
		$field  = new Field(null, 'blocks', json_encode([
			['type' => 'text', 'content' => ['text' => 'Hello']]
		]));
		$blocks = new Blocks($field->toBlocks());
		$result = $blocks->toArray();

		$this->assertCount(1, $result);
		$this->assertSame('text', $result[0]['type']);
		$this->assertSame(['text' => 'Hello'], $result[0]['content']);
	}

	public function testBlocksToHtml(): void
	{
		$field  = new Field(null, 'blocks', json_encode([
			['type' => 'text', 'content' => ['text' => 'Hello']]
		]));
		$blocks = new Blocks($field->toBlocks());

		$this->assertSame('Hello', $blocks->toHtml());
	}

	public static function coreMethodProvider(): array
	{
		return [
			['filter'],
			['group'],
			['sort'],
		];
	}

	public static function coreMethodWithCallableProvider(): array
	{
		return [
			['filter', 'Each filter must be a list of arguments in the API context'],
			['group', 'The attribute must be a string in the API context'],
			['sort', 'The attribute must be a string in the API context'],
		];
	}

	#[DataProvider('coreMethodWithCallableProvider')]
	public function testCoreMethodRefusesArrayThatNamesStaticMethod(
		string $method,
		string $message
	): void {
		$app = $this->app->clone([
			'options' => ['kql' => ['methods' => ['allowed' => ['Kirby\Cms\Pages::' . $method]]]]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage($message);

		(new Pages($app->site()->children()))->$method(['Kirby\Toolkit\Str', 'length']);
	}

	#[DataProvider('coreMethodProvider')]
	public function testCoreMethodRefusesAttributeListedInKqlMethodsBlocked(string $method): void
	{
		$app = $this->app->clone([
			'options' => [
				'kql' => [
					'methods' => [
						'allowed' => ['Kirby\Cms\Users::' . $method],
						'blocked' => ['Kirby\Cms\User::email']
					]
				]
			],
			'users' => [['email' => 'homer@example.com']]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\User::email()" is not allowed in the API context');

		(new Users($app->users()))->$method('email');
	}

	public function testCoreMethodsWithAllowedConfig(): void
	{
		$app = $this->app->clone([
			'options' => [
				'kql' => [
					'methods' => [
						'allowed' => [
							'Kirby\Cms\Pages::filter',
							'Kirby\Cms\Pages::group',
							'Kirby\Cms\Pages::sort'
						]
					]
				]
			]
		]);

		$pages = new Pages($app->site()->children());

		$this->assertSame(['about'], $pages->filter('slug', 'about')->keys());
		$this->assertSame(['projects', 'about', 'contact'], $pages->group('slug')->keys());
		$this->assertSame(['projects', 'contact', 'about'], $pages->sort('slug', 'desc')->keys());
	}

	public function testFilesTemplate(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'a',
						'files' => [
							['filename' => 'a.jpg', 'content' => ['template' => 'cover']],
							['filename' => 'b.jpg']
						]
					]
				]
			]
		]);

		$files = new Files($app->page('a')->files());

		$this->assertSame(['a/a.jpg'], $files->template('cover')->keys());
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

	public function testFindByReturnsNullWithoutMatch(): void
	{
		$pages = new Pages($this->app->site()->children());

		$this->assertNull($pages->findBy('slug', 'missing'));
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

	public function testLayoutsToArray(): void
	{
		$field   = new Field(null, 'layout', json_encode([
			['columns' => [['width' => '1/2', 'blocks' => []]]]
		]));
		$layouts = new Layouts($field->toLayouts());
		$result  = $layouts->toArray();

		$this->assertCount(1, $result);
		$this->assertSame('1/2', $result[0]['columns'][0]['width']);
	}

	public function testPluckReadsArrayItems(): void
	{
		$collection = new Collection(new CollectionObject([
			['name' => 'a'],
			['name' => 'b']
		]));

		$this->assertSame(['a', 'b'], $collection->pluck('name'));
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

	public function testSearchFindsPagesByContent(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'a', 'content' => ['secret' => 'hunter2']],
					['slug' => 'b', 'content' => ['secret' => 'other']]
				]
			]
		]);

		$pages = new Pages($app->site()->children());

		$this->assertSame(['a'], $pages->search('hunter2', 'secret')->keys());
	}

	public function testSearchRefusesContentListedInKqlMethodsBlocked(): void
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

		(new Pages($app->site()->children()))->search('hunter2', 'secret');
	}

	public function testSearchRefusesContentListedInKqlMethodsBlockedInQuery(): void
	{
		$this->app->clone([
			'options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Cms\Page::content']]]],
			'site'    => [
				'children' => [
					['slug' => 'a', 'content' => ['secret' => 'hunter2']]
				]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Page::content()" is not allowed in the API context');

		Kql::run('site.children.search("hunt", "secret").first.id');
	}

	public function testSearchRefusesEmailListedInKqlMethodsBlocked(): void
	{
		$app = $this->app->clone([
			'options' => [
				'kql' => [
					'methods' => [
						'allowed' => ['Kirby\Cms\Users::search'],
						'blocked' => ['Kirby\Cms\User::email']
					]
				]
			],
			'users' => [['email' => 'homer@example.com']]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\User::email()" is not allowed in the API context');

		(new Users($app->users()))->search('homer', 'email');
	}

	public function testSortBySortsDescendingWithDesc(): void
	{
		$pages = new Pages($this->app->site()->children());

		$this->assertSame(['projects', 'contact', 'about'], $pages->sortBy('slug', 'Desc', SORT_NATURAL)->keys());
	}

	public function testStructureToArray(): void
	{
		$field     = new Field(null, 'items', "- name: One\n- name: Two");
		$structure = new Structure($field->toStructure());

		$this->assertSame([
			['name' => 'One', 'id' => '0'],
			['name' => 'Two', 'id' => '1'],
		], $structure->toArray());
	}
}
