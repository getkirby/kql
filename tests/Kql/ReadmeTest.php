<?php

namespace Kirby\Kql;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Cms\User;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Kql\Interceptors\Interceptor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

class ReadmeAlbumPage extends ReadmeCoverPage
{
}

class ReadmeCoverPage extends Page
{
	/**
	 * @kql-allowed
	 */
	public function allowedCover(): File|null
	{
		return $this->cover();
	}

	public function cover(): File|null
	{
		return $this->images()->findBy('name', 'cover') ?? $this->image();
	}
}

class ReadmeEditorUser extends User
{
}

class ReadmeSystemInterceptor extends Interceptor
{
	public const CLASS_ALIAS = 'system';

	protected $toArray = [
		'isInstallable',
	];

	public function allowedMethods(): array
	{
		return [
			'isInstallable',
			'isReady',
		];
	}

	protected function isReady(): string
	{
		return 'yes it is!';
	}
}

/**
 * Runs the examples of the README
 * against a site like the Starterkit
 */
#[CoversClass(Kql::class)]
class ReadmeTest extends TestCase
{
	protected array $pageMethods;
	protected string $tmp;

	public function setUp(): void
	{
		parent::setUp();

		$this->pageMethods = Page::$methods;
		$this->tmp         = sys_get_temp_dir() . '/kql-readme-test';

		$this->app = new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'site' => [
				'content' => [
					'title' => 'Kirby Starterkit'
				],
				'children' => [
					[
						'slug'     => 'photography',
						'num'      => 1,
						'content'  => ['title' => 'Photography'],
						'children' => [
							[
								'slug'     => 'trees',
								'num'      => 1,
								'template' => 'cover',
								'content'  => ['title' => 'Trees'],
								'files'    => [
									['filename' => 'cheesy-autumn.jpg'],
									['filename' => 'cover.jpg'],
									['filename' => 'credits.pdf'],
									['filename' => 'last-tree-standing.jpg'],
								]
							],
							[
								'slug'     => 'sky',
								'num'      => 2,
								'template' => 'album',
								'content'  => ['title' => 'Sky'],
								'files'    => [
									['filename' => 'blood-moon.jpg'],
									['filename' => 'coconut-milkyway.jpg'],
									['filename' => 'dark-forest.jpg'],
								]
							],
							[
								'slug'    => 'ocean',
								'content' => ['title' => 'Ocean'],
								'files'   => [
									['filename' => 'atlantic.jpg'],
									['filename' => 'pacific.jpg'],
									['filename' => 'southern.jpg'],
								]
							]
						]
					],
					[
						'slug'     => 'notes',
						'num'      => 2,
						'content'  => ['title' => 'Notes'],
						'children' => [
							$this->note('across-the-ocean', 'Across the ocean', '2018-07-30'),
							$this->note('a-night-in-the-forest', 'A night in the forest', '2018-06-24'),
							$this->note('in-the-jungle-of-sumatra', 'In the jungle of Sumatra', '2018-05-15'),
							$this->note('through-the-desert', 'Through the desert', '2018-04-21'),
							$this->note('himalaya-and-back', 'Himalaya and back', '2018-03-19'),
							$this->note('chasing-waterfalls', 'Chasing waterfalls', '2018-02-08'),
							$this->note('exploring-the-universe', 'Exploring the universe', '2018-01-02', listed: false),
						]
					],
					[
						'slug'    => 'about',
						'num'     => 3,
						'content' => [
							'title' => 'About us',
							'text'  => 'We are **Kirby**'
						]
					],
					[
						'slug'    => 'error',
						'content' => ['title' => 'Error']
					],
					[
						'slug'    => 'home',
						'content' => ['title' => 'Home']
					]
				]
			],
			'pageModels' => [
				'album' => ReadmeAlbumPage::class,
				'cover' => ReadmeCoverPage::class,
			],
			'users' => [
				[
					'email' => 'editor@getkirby.com',
					'model' => 'editor'
				],
				[
					'email' => 'homer@getkirby.com'
				]
			],
			'userModels' => [
				'editor' => ReadmeEditorUser::class
			]
		]);
	}

	public function tearDown(): void
	{
		// page methods are static and
		// would carry over to other tests
		Page::$methods = $this->pageMethods;

		Dir::remove($this->tmp);

		parent::tearDown();
	}

	/**
	 * Clones the app with the given KQL options
	 */
	protected function kql(array $options): App
	{
		return $this->app->clone([
			'options' => [
				'kql' => $options
			]
		]);
	}

	/**
	 * The system needs writable roots
	 */
	protected function kqlWithSystem(array $options): App
	{
		return $this->app->clone([
			'roots' => [
				'index' => $this->tmp
			],
			'options' => [
				'kql' => [
					...$options,
					'methods' => [
						...$options['methods'] ?? [],
						'allowed' => ['Kirby\Cms\App::system']
					]
				]
			]
		]);
	}

	protected function note(
		string $slug,
		string $title,
		string $date,
		bool $listed = true
	): array {
		return [
			'slug'    => $slug,
			'num'     => $listed === true ? (int)str_replace('-', '', $date) : null,
			'content' => [
				'title' => $title,
				'date'  => $date,
				'text'  => 'Text of ' . $title
			]
		];
	}

	public function testAllowedMethodsWithAllowList(): void
	{
		// the entry also covers subclasses
		$this->kql(['methods' => ['allowed' => ['Kirby\Kql\ReadmeCoverPage::cover']]]);

		$this->assertSame('cover.jpg', Kql::run('page("photography/trees").cover.filename'));
		$this->assertSame('blood-moon.jpg', Kql::run('page("photography/sky").cover.filename'));
	}

	public function testAllowedMethodsWithDocBlockComment(): void
	{
		$this->assertSame('cover.jpg', Kql::run('page("photography/trees").allowedCover.filename'));
		$this->assertSame('blood-moon.jpg', Kql::run('page("photography/sky").allowedCover.filename'));
	}

	public function testAllowedMethodsWithDocBlockCommentForPageMethod(): void
	{
		$this->app->clone([
			'pageMethods' => [
				/**
				 * @kql-allowed
				 */
				'cover' => function () {
					return $this->images()->findBy('name', 'cover') ?? $this->image();
				}
			]
		]);

		$this->assertSame('blood-moon.jpg', Kql::run('page("photography/sky").cover.filename'));
	}

	public function testBlockedClass(): void
	{
		$this->kql(['classes' => ['blocked' => ['Kirby\Cms\User']]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "Kirby\Cms\User" is blocked');

		Kql::run('kirby.user("homer@getkirby.com").email');
	}

	public function testBlockedClassForUserModel(): void
	{
		$this->kql(['classes' => ['blocked' => ['Kirby\Cms\User']]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "Kirby\Kql\ReadmeEditorUser" is blocked');

		Kql::run('kirby.user("editor@getkirby.com").email');
	}

	public function testBlockedMethod(): void
	{
		$this->kql(['methods' => ['blocked' => ['Kirby\Cms\Page::url']]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Page::url()" is not allowed in the API context');

		Kql::run('page("about").url');
	}

	public function testBlockedMethodForPageModel(): void
	{
		$this->kql(['methods' => ['blocked' => ['Kirby\Cms\Page::url']]]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Kql\ReadmeCoverPage::url()" is not allowed in the API context');

		Kql::run('page("photography/trees").url');
	}

	public function testCustomInterceptor(): void
	{
		$app = $this->kqlWithSystem([
			'interceptors' => ['Kirby\Cms\System' => ReadmeSystemInterceptor::class]
		]);

		$this->assertSame(
			['isInstallable' => $app->system()->isInstallable()],
			Kql::run('kirby.system')
		);
		$this->assertSame('yes it is!', Kql::run('kirby.system.isReady'));
	}

	public function testCustomInterceptorMethodWithBlockedConfig(): void
	{
		$this->kqlWithSystem([
			'interceptors' => ['Kirby\Cms\System' => ReadmeSystemInterceptor::class],
			'methods'      => ['blocked' => ['Kirby\Cms\System::isReady']]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\System::isReady()" is not allowed in the API context');

		Kql::run('kirby.system.isReady');
	}

	public function testCustomMethodWithoutAllowance(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Kql\ReadmeCoverPage::cover()" is not allowed in the API context');

		Kql::run('page("photography/trees").cover');
	}

	public function testCustomPageMethodWithoutAllowance(): void
	{
		$this->app->clone([
			'pageMethods' => [
				'cover' => function () {
					return 'called';
				}
			]
		]);

		// the query gets the content field
		// of that name instead of the method
		$this->assertSame('', Kql::run('page("about").cover'));
	}

	public static function mutationProvider(): array
	{
		return [
			['kirby.impersonate("kirby")', 'Kirby\Cms\App::impersonate()'],
			['kirby.user("homer@getkirby.com").changePassword("12345678")', 'Kirby\Cms\User::changePassword()'],
			['kirby.user("homer@getkirby.com").changeRole("admin")', 'Kirby\Cms\User::changeRole()'],
			['kirby.user("homer@getkirby.com").delete', 'Kirby\Cms\User::delete()'],
			['kirby.user("homer@getkirby.com").update', 'Kirby\Cms\User::update()'],
			['page("about").changeSlug("hacked")', 'Kirby\Cms\Page::changeSlug()'],
			['page("about").changeStatus("draft")', 'Kirby\Cms\Page::changeStatus()'],
			['page("about").changeTitle("Hacked")', 'Kirby\Cms\Page::changeTitle()'],
			['page("about").createChild', 'Kirby\Cms\Page::createChild()'],
			['page("about").delete', 'Kirby\Cms\Page::delete()'],
			['page("about").duplicate', 'Kirby\Cms\Page::duplicate()'],
			['page("about").update', 'Kirby\Cms\Page::update()'],
			['page("photography/trees").file("cover.jpg").changeName("hacked")', 'Kirby\Cms\File::changeName()'],
			['page("photography/trees").file("cover.jpg").delete', 'Kirby\Cms\File::delete()'],
			['page("photography/trees").file("cover.jpg").update', 'Kirby\Cms\File::update()'],
			['site.changeTitle("Hacked")', 'Kirby\Cms\Site::changeTitle()'],
			['site.createChild', 'Kirby\Cms\Site::createChild()'],
			['site.update', 'Kirby\Cms\Site::update()'],
		];
	}

	#[DataProvider('mutationProvider')]
	public function testNoMutations(string $query, string $method): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $method . '" is not allowed in the API context');

		Kql::run($query);
	}

	public function testPaginationInSubqueries(): void
	{
		$result = Kql::run([
			'query'  => 'page("photography").children',
			'select' => [
				'title'  => 'page.title',
				'images' => [
					'query'      => 'page.images',
					'pagination' => ['page' => 2, 'limit' => 2],
					'select'     => ['filename' => true]
				]
			]
		]);

		$this->assertSame([
			'title'  => 'Trees',
			'images' => [
				'data' => [
					['filename' => 'last-tree-standing.jpg']
				],
				'pagination' => [
					'page'   => 2,
					'pages'  => 2,
					'offset' => 2,
					'limit'  => 2,
					'total'  => 3
				]
			]
		], $result[0]);

		$this->assertSame('dark-forest.jpg', $result[1]['images']['data'][0]['filename']);
		$this->assertSame('southern.jpg', $result[2]['images']['data'][0]['filename']);
	}

	public function testPaginationOfPaginatedCollection(): void
	{
		$this->app->clone([
			'collections' => [
				'latest' => fn ($site) => $site->children()->paginate(2)
			]
		]);

		$result = Kql::run([
			'query'  => 'collection("latest")',
			'select' => ['title' => true]
		]);

		$this->assertSame([
			'data' => [
				['title' => 'Photography'],
				['title' => 'Notes'],
			],
			'pagination' => [
				'page'   => 1,
				'pages'  => 3,
				'offset' => 0,
				'limit'  => 2,
				'total'  => 5
			]
		], $result);

		$this->assertSame(3, Kql::run('collection("latest").pagination.pages'));
	}

	public function testPaginationWithLimit(): void
	{
		$result = Kql::run([
			'query'      => 'page("notes").children',
			'pagination' => ['limit' => 5],
			'select'     => ['title' => 'page.title']
		]);

		$this->assertSame([
			'data' => [
				['title' => 'Across the ocean'],
				['title' => 'A night in the forest'],
				['title' => 'In the jungle of Sumatra'],
				['title' => 'Through the desert'],
				['title' => 'Himalaya and back'],
			],
			'pagination' => [
				'page'   => 1,
				'pages'  => 2,
				'offset' => 0,
				'limit'  => 5,
				'total'  => 7
			]
		], $result);
	}

	public function testPaginationWithPage(): void
	{
		$result = Kql::run([
			'query'      => 'page("notes").children',
			'pagination' => ['page' => 2, 'limit' => 5],
			'select'     => ['title' => 'page.title']
		]);

		$this->assertSame([
			'data' => [
				['title' => 'Chasing waterfalls'],
				['title' => 'Exploring the universe'],
			],
			'pagination' => [
				'page'   => 2,
				'pages'  => 2,
				'offset' => 5,
				'limit'  => 5,
				'total'  => 7
			]
		], $result);
	}

	public function testPaginationWithPageOnly(): void
	{
		$result = Kql::run([
			'query'      => 'page("notes").children',
			'pagination' => ['page' => 1],
			'select'     => ['title' => 'page.title']
		]);

		$this->assertCount(7, $result['data']);
		$this->assertSame([
			'page'   => 1,
			'pages'  => 1,
			'offset' => 0,
			'limit'  => 20,
			'total'  => 7
		], $result['pagination']);
	}

	public function testQueryFieldMethod(): void
	{
		$this->assertSame('KIRBY STARTERKIT', Kql::run('site.title.upper'));
	}

	public function testQueryListOfPageIds(): void
	{
		$this->assertSame(
			['photography', 'notes', 'about', 'error', 'home'],
			Kql::run('site.children')
		);
	}

	public function testQuerySiteTitle(): void
	{
		$this->assertSame('Kirby Starterkit', Kql::run('site.title'));
	}

	public function testSelectAliases(): void
	{
		$result = Kql::run([
			'query'  => 'page("notes").children',
			'select' => [
				'title'          => 'page.title',
				'upperCaseTitle' => 'page.title.upper',
				'lowerCaseTitle' => 'page.title.lower',
				'guid'           => 'page.id',
				'date'           => 'page.date.toDate("d.m.Y")',
				'timestamp'      => 'page.date.toTimestamp',
			]
		]);

		$this->assertCount(7, $result);
		$this->assertSame([
			'title'          => 'Through the desert',
			'upperCaseTitle' => 'THROUGH THE DESERT',
			'lowerCaseTitle' => 'through the desert',
			'guid'           => 'notes/through-the-desert',
			'date'           => '21.04.2018',
			'timestamp'      => strtotime('2018-04-21'),
		], $result[3]);
	}

	public function testSelectFieldMethod(): void
	{
		$result = Kql::run([
			'query'  => 'site.children',
			'select' => ['title' => 'page.title.upper']
		]);

		$this->assertSame(['title' => 'PHOTOGRAPHY'], $result[0]);
		$this->assertSame(['title' => 'NOTES'], $result[1]);
	}

	public function testSelectMultipleQueriesInSingleCall(): void
	{
		$result = Kql::run([
			'query'  => 'site',
			'select' => [
				'title' => 'site.title',
				'url'   => 'site.url',
				'notes' => [
					'query'  => 'page("notes").children.listed',
					'select' => [
						'title' => true,
						'url'   => true,
						'date'  => 'page.date.toDate("d.m.Y")',
						'text'  => 'page.text.kirbytext',
					]
				],
				'photography' => [
					'query'  => 'page("photography").children.listed',
					'select' => [
						'title'  => true,
						'images' => [
							'query'  => 'page.images',
							'select' => [
								'url' => true,
								'alt' => true,
							]
						]
					]
				],
				'about' => [
					'query'  => 'page("about")',
					'select' => [
						'text' => 'page.text.kirbytext'
					]
				]
			]
		]);

		$this->assertSame('Kirby Starterkit', $result['title']);
		$this->assertSame('/', $result['url']);

		// the unlisted note is left out
		$this->assertCount(6, $result['notes']);
		$this->assertSame([
			'title' => 'Across the ocean',
			'url'   => '/notes/across-the-ocean',
			'date'  => '30.07.2018',
			'text'  => '<p>Text of Across the ocean</p>',
		], $result['notes'][0]);

		// the unlisted album is left out
		$this->assertSame(['Trees', 'Sky'], array_column($result['photography'], 'title'));
		$this->assertSame([
			'url' => '/media/pages/photography/trees/' . $this->app->page('photography/trees')->file('cheesy-autumn.jpg')->mediaHash() . '/cheesy-autumn.jpg',
			'alt' => ''
		], $result['photography'][0]['images'][0]);

		$this->assertSame(['text' => '<p>We are <strong>Kirby</strong></p>'], $result['about']);
	}

	public function testSelectPropertiesAsList(): void
	{
		$result = Kql::run([
			'query'  => 'site.children',
			'select' => ['title', 'url']
		]);

		$this->assertSame([
			['title' => 'Photography', 'url' => '/photography'],
			['title' => 'Notes', 'url' => '/notes'],
			['title' => 'About us', 'url' => '/about'],
			['title' => 'Error', 'url' => '/error'],
			['title' => 'Home', 'url' => '/'],
		], $result);
	}

	public function testSelectPropertiesAsObject(): void
	{
		$result = Kql::run([
			'query'  => 'site.children',
			'select' => [
				'title' => true,
				'url'   => true,
				'slug'  => false
			]
		]);

		$this->assertSame(['title' => 'About us', 'url' => '/about'], $result[2]);
	}

	public function testSelectQueryForField(): void
	{
		$result = Kql::run([
			'query'  => 'site.children',
			'select' => ['title' => 'page.title']
		]);

		$this->assertSame(['title' => 'Photography'], $result[0]);
	}

	public function testSubquery(): void
	{
		$result = Kql::run([
			'query'  => 'page("photography").children',
			'select' => [
				'title'  => 'page.title',
				'images' => 'page.images'
			]
		]);

		// the PDF is no image
		$this->assertSame([
			'title'  => 'Trees',
			'images' => [
				'photography/trees/cheesy-autumn.jpg',
				'photography/trees/cover.jpg',
				'photography/trees/last-tree-standing.jpg',
			]
		], $result[0]);
	}

	public function testSubqueryWithSelect(): void
	{
		$result = Kql::run([
			'query'  => 'page("photography").children',
			'select' => [
				'title'  => 'page.title',
				'images' => [
					'query'  => 'page.images',
					'select' => ['filename' => true]
				]
			]
		]);

		$this->assertSame([
			'title'  => 'Trees',
			'images' => [
				['filename' => 'cheesy-autumn.jpg'],
				['filename' => 'cover.jpg'],
				['filename' => 'last-tree-standing.jpg'],
			]
		], $result[0]);
	}

	public function testThumbs(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('::resize()" only takes the name of a preset in the API context');

		Kql::run('page("photography").children.first.images.first.resize(100)');
	}

	public function testUninterceptedClass(): void
	{
		$app = $this->kqlWithSystem([
			'classes' => ['allowed' => ['Kirby\Cms\System']]
		]);

		$this->assertSame($app->system()->isLocal(), Kql::run('kirby.system.isLocal'));
	}

	public function testValuesFromTheQuery(): void
	{
		$this->assertSame('<p>Photography</p>', Kql::run('page("photography").title.kirbytext'));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('::kirbytext()" is not allowed on values from the query in the API context');

		Kql::run('site.foo.or("(image: photo.jpg)").kirbytext');
	}
}
