<?php

namespace Kirby\Kql;

use Closure;
use Kirby\Blueprint\Blueprint;
use Kirby\Blueprint\FileBlueprint;
use Kirby\Blueprint\PageBlueprint;
use Kirby\Blueprint\SiteBlueprint;
use Kirby\Blueprint\UserBlueprint;
use Kirby\Cms\App;
use Kirby\Cms\Collection as CmsCollection;
use Kirby\Cms\File;
use Kirby\Cms\FileVersion;
use Kirby\Cms\Language;
use Kirby\Cms\Page;
use Kirby\Cms\Pagination;
use Kirby\Cms\Role;
use Kirby\Cms\Site;
use Kirby\Cms\User;
use Kirby\Content\Content;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use NewsPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

require_once __DIR__ . '/fixtures/models.php';

class AppExtended extends App
{
}
class FileExtended extends File
{
}
class PageExtended extends Page
{
}
class RoleExtended extends User
{
}
class SiteExtended extends Site
{
}
class UserExtended extends User
{
}

abstract class TestAbstractInterceptor extends Interceptor
{
}

class TestInterceptor extends Interceptor
{
	public const CLASS_ALIAS = 'test';

	protected $toArray = ['more', 'foo'];

	public function allowedMethods(): array
	{
		return [
			'more'
		];
	}
}

class TestInterceptorWithMethods extends TestInterceptor
{
	private function foo(): string
	{
		return 'private';
	}

	protected function more(): string
	{
		return 'interceptor';
	}
}

/**
 * A searchable object without an interceptor,
 * for a class in `kql.classes.allowed`
 */
class TestSearchable
{
	public function __construct(
		protected string $id,
		protected array $content
	) {
	}

	public function content(): Content
	{
		return new Content($this->content);
	}

	public function id(): string
	{
		return $this->id;
	}
}

#[CoversClass(Interceptor::class)]
class InterceptorTest extends TestCase
{
	public function testAllowedMethods(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertSame(['more'], $interceptor->allowedMethods());
	}

	public function testCall(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertSame('no', $interceptor->more());

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Kql\TestObject::foo()" is not allowed in the API context');
		$interceptor->foo('test');
	}

	public function testCallInterceptorMethod(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['allowed' => ['Kirby\Kql\TestObject::foo']]]
			]
		]);

		$interceptor = new TestInterceptorWithMethods(new TestObject());

		// protected interceptor methods replace the object's,
		// private ones stay out of reach
		$this->assertSame('interceptor', $interceptor->more());
		$this->assertSame(['hello'], $interceptor->foo());
	}

	public function testClass(): void
	{
		$this->assertSame('Kirby\Kql\Interceptors\Kql\Test', Interceptor::class('Kirby\Kql\Test'));
	}

	public function testDebugInfo(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$result      = $interceptor->__debugInfo();

		$this->assertSame('test', $result['type']);
		$this->assertArrayHasKey('methods', $result);
		$this->assertArrayHasKey('value', $result);
	}

	public function testEnsureSearchableChecksEachClassOfItems(): void
	{
		new App([
			'roots'      => ['index' => '/dev/null'],
			'options'    => ['kql' => ['methods' => ['blocked' => ['NewsPage::content']]]],
			'pageModels' => ['news' => NewsPage::class],
			'site'       => [
				'children' => [
					['slug' => 'a', 'content' => ['secret' => 'hunter2']],
					['slug' => 'b', 'template' => 'news', 'content' => ['secret' => 'hunter2']]
				]
			]
		]);

		// the first page may be searched, the news page may not
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "NewsPage::content()" is not allowed in the API context');

		Kql::run('site.children.search("hunter2", "secret").count');
	}

	public function testEnsureSearchableSkipsItemsOfAllowedClasses(): void
	{
		new App([
			'roots'   => ['index' => '/dev/null'],
			'options' => [
				'kql' => [
					'classes' => ['allowed' => ['Kirby\Kql\TestSearchable']],
					'methods' => ['allowed' => ['Kirby\Cms\Collection::search']]
				]
			]
		]);

		$collection = new Interceptors\Cms\Collection(new CmsCollection([
			'a' => new TestSearchable(id: 'a', content: ['secret' => 'hunter2']),
			'b' => new TestSearchable(id: 'b', content: ['secret' => 'other'])
		]));

		// objects of allowed classes have no interceptor
		$this->assertSame(['a'], $collection->search('hunter2', 'secret')->keys());
	}

	public function testIsAllowedCallable(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertTrue($interceptor->isAllowedMethod('homer'));
	}

	public function testIsAllowedCustomMethod(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertFalse($interceptor->isAllowedMethod('simple'));

		$object      = new TestObjectWithMethods();
		$interceptor = new TestInterceptor($object);
		$this->assertFalse($interceptor->isAllowedMethod('simple'));

		TestObjectWithMethods::$methods = ['simple' => fn () => false];
		$this->assertFalse($interceptor->isAllowedMethod('simple'));

		$object      = new TestObjectWithMethodsAsChild();
		$interceptor = new TestInterceptor($object);
		$this->assertFalse($interceptor->isAllowedMethod('simple'));

		TestObjectWithMethods::$methods = ['closure' => function () {
		}];
		$this->assertFalse($interceptor->isAllowedMethod('closure'));

		TestObjectWithMethods::$methods = [
			/**
			 * @kql-allowed
			 */
			'closure' => function () {
			}
		];
		$this->assertTrue($interceptor->isAllowedMethod('closure'));

		TestObjectWithMethods::$methods = ['invalid' => 5];
		$this->assertFalse($interceptor->isAllowedMethod('invalid'));
	}

	public function testIsAllowedMethod(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertTrue($interceptor->isAllowedMethod('more'));
		$this->assertFalse($interceptor->isAllowedMethod('foo'));
	}

	public function testIsAllowedMethodWithAllowedConfig(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['allowed' => ['Kirby\Kql\TestObject::foo']]]
			]
		]);

		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertTrue($interceptor->isAllowedMethod('foo'));
	}

	public function testIsAllowedMethodWithAllowedConfigForParentClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['allowed' => ['Kirby\Kql\TestObject::foo']]]
			]
		]);

		$object      = new TestObjectWithMethods();
		$interceptor = new TestInterceptor($object);
		$this->assertTrue($interceptor->isAllowedMethod('foo'));
	}

	public function testIsAllowedMethodWithBlockedConfig(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => ['Kirby\Kql\TestObject::more']]]
			]
		]);

		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertFalse($interceptor->isAllowedMethod('more'));
	}

	public function testIsAllowedMethodWithBlockedConfigForParentClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => ['Kirby\Kql\TestObject::more']]]
			]
		]);

		$object      = new TestObjectWithMethods();
		$interceptor = new TestInterceptor($object);
		$this->assertFalse($interceptor->isAllowedMethod('more'));
	}

	public static function objectProvider(): array
	{
		$page = fn () => new Page(['slug' => 'test']);
		$file = fn () => new File(['filename' => 'test.jpg', 'parent' => $page()]);
		$user = fn () => new User(['email' => 'test@getkirby.com']);

		return [
			[
				fn () => new App(),
				'Kirby\Kql\Interceptors\Cms\App'
			],
			[
				fn () => new AppExtended(),
				'Kirby\Kql\Interceptors\Cms\App'
			],
			[
				fn () => new Blueprint([
					'model' => $page(),
					'name'  => 'test',
				]),
				'Kirby\Kql\Interceptors\Blueprint\Blueprint'
			],
			[
				fn () => new Content(),
				'Kirby\Kql\Interceptors\Content\Content'
			],
			[
				fn () => new Field(null, 'key', 'value'),
				'Kirby\Kql\Interceptors\Content\Field'
			],
			[
				$file,
				'Kirby\Kql\Interceptors\Cms\File'
			],
			[
				fn () => new FileBlueprint([
					'model' => $file(),
					'name'  => 'test',
				]),
				'Kirby\Kql\Interceptors\Blueprint\Blueprint'
			],
			[
				fn () => new FileExtended(['filename' => 'test.jpg', 'parent' => $page()]),
				'Kirby\Kql\Interceptors\Cms\File'
			],
			[
				fn () => new FileVersion([
					'original' => $file(),
					'url'      => '/test.jpg'
				]),
				'Kirby\Kql\Interceptors\Cms\FileVersion'
			],
			[
				fn () => new Language(['code' => 'en']),
				'Kirby\Kql\Interceptors\Cms\Language'
			],
			[
				$page,
				'Kirby\Kql\Interceptors\Cms\Page'
			],
			[
				fn () => new PageBlueprint([
					'model' => $page(),
					'name'  => 'test',
				]),
				'Kirby\Kql\Interceptors\Blueprint\Blueprint'
			],
			[
				fn () => new PageExtended(['slug' => 'test']),
				'Kirby\Kql\Interceptors\Cms\Page'
			],
			[
				fn () => new NewsPage(['slug' => 'test']),
				'Kirby\Kql\Interceptors\Cms\Page'
			],
			[
				fn () => new Pagination(['limit' => 2, 'total' => 5]),
				'Kirby\Kql\Interceptors\Cms\Pagination'
			],
			[
				fn () => new Role(['name' => 'admin']),
				'Kirby\Kql\Interceptors\Cms\Role'
			],
			[
				fn () => new Site(),
				'Kirby\Kql\Interceptors\Cms\Site'
			],
			[
				fn () => new SiteBlueprint([
					'model' => new Site(),
					'name'  => 'test',
				]),
				'Kirby\Kql\Interceptors\Blueprint\Blueprint'
			],
			[
				fn () => new SiteExtended(),
				'Kirby\Kql\Interceptors\Cms\Site'
			],
			[
				$user,
				'Kirby\Kql\Interceptors\Cms\User'
			],
			[
				fn () => new UserBlueprint([
					'model' => $user(),
					'name'  => 'test',
				]),
				'Kirby\Kql\Interceptors\Blueprint\Blueprint'
			],
			[
				fn () => new UserExtended(['email' => 'test@getkirby.com']),
				'Kirby\Kql\Interceptors\Cms\User'
			]
		];
	}

	#[DataProvider('objectProvider')]
	public function testReplace(Closure $object, string $interceptor): void
	{
		$result = Interceptor::replace($object());
		$this->assertInstanceOf($interceptor, $result);
	}

	public function testReplaceAllowedOptions(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['classes' => ['allowed' => ['stdClass']]]
			]
		]);

		$object = new stdClass();
		$this->assertSame($object, Interceptor::replace($object));
	}

	public function testReplaceAllowedOptionsForParentClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['classes' => ['allowed' => ['Kirby\Kql\TestObject']]]
			]
		]);

		$object = new TestObjectWithMethods();
		$this->assertSame($object, Interceptor::replace($object));
	}

	public function testReplaceBlockedOptions(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['classes' => ['blocked' => ['Kirby\Kql\TestOBJect']]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "Kirby\Kql\TestObject" is blocked');
		Interceptor::replace(new TestObject());
	}

	public function testReplaceBlockedOptionsForParentClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['classes' => ['blocked' => ['Kirby\Cms\Page']]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "NewsPage" is blocked');
		Interceptor::replace(new NewsPage(['slug' => 'test']));
	}

	public function testReplaceInterceptorOptions(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['interceptors' => ['STDclass' => TestInterceptor::class]]
			]
		]);

		$object = new stdClass();
		$this->assertInstanceOf(TestInterceptor::class, Interceptor::replace($object));
	}

	public function testReplaceInterceptorOptionsForParentClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['interceptors' => ['Kirby\Cms\Page' => TestInterceptor::class]]
			]
		]);

		$this->assertInstanceOf(TestInterceptor::class, Interceptor::replace(new PageExtended(['slug' => 'test'])));
		$this->assertInstanceOf(TestInterceptor::class, Interceptor::replace(new NewsPage(['slug' => 'test'])));
	}

	public function testReplaceInterceptorOptionsPrefersNearestClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['interceptors' => ['Kirby\Cms\ModelWithContent' => TestInterceptor::class]]
			]
		]);

		$result = Interceptor::replace(new Page(['slug' => 'test']));
		$this->assertInstanceOf('Kirby\Kql\Interceptors\Cms\Page', $result);
	}

	public function testReplaceInterceptorOptionsSkipsAbstractInterceptor(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['interceptors' => ['Kirby\Cms\Page' => TestAbstractInterceptor::class]]
			]
		]);

		$result = Interceptor::replace(new Page(['slug' => 'test']));
		$this->assertInstanceOf('Kirby\Kql\Interceptors\Cms\Page', $result);
	}

	public function testReplaceInterceptorOptionsWithAbstractInterceptor(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['interceptors' => ['stdClass' => TestAbstractInterceptor::class]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "stdClass" is not supported');
		Interceptor::replace(new stdClass());
	}

	public function testReplaceNonObject(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unsupported value: string');
		Interceptor::replace('hello');
	}

	public function testReplaceObjectIsInterceptor(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$this->assertSame($interceptor, Interceptor::replace($interceptor));
	}

	public function testReplaceUnknownObject(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "stdClass" is not supported');
		$object = new stdClass();
		Interceptor::replace($object);
	}

	public function testToArray(): void
	{
		$object      = new TestObject();
		$interceptor = new TestInterceptor($object);
		$expected    = ['more' => 'no'];
		$this->assertSame($expected, $interceptor->toArray());
		$this->assertSame($expected, $interceptor->toResponse());
	}
}
