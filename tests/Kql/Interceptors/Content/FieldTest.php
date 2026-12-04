<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Cms\Field as FieldObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Kql;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Field::class)]
class FieldTest extends TestCase
{
	protected array $methods;

	public function setUp(): void
	{
		parent::setUp();
		$this->methods = FieldObject::$methods;
	}

	public function tearDown(): void
	{
		FieldObject::$methods = $this->methods;
	}

	/**
	 * Allows the core methods in the config,
	 * which must not skip the interceptor either
	 */
	protected function allowQueryMethods(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['allowed' => [
					FieldObject::class . '::query',
					FieldObject::class . '::replace'
				]]],
				'secret' => 'secret'
			]
		]);
	}

	/**
	 * Calls the method like a query does, as `replace()`
	 * is a static method of the interceptor in PHP
	 */
	protected function call(
		FieldObject $object,
		string $method,
		array $args = []
	): mixed {
		return (new Field($object))->__call($method, $args);
	}

	/**
	 * Adds a page with KirbyText, blocks,
	 * a structure and a greeting
	 */
	protected function content(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'contact'],
					[
						'slug'    => 'about',
						'content' => [
							'blocks'   => '[{"type":"text","content":{"text":"Hi"}}]',
							'items'    => '- title: Item',
							'greeting' => 'Hi {{ name }}',
							'text'     => '(link: contact text: Contact)'
						]
					]
				]
			]
		]);
	}

	public static function blockedConfigMethodProvider(): array
	{
		return [
			['toPages'],
			['TOPAGES'],
			['shout'],
		];
	}

	#[DataProvider('blockedConfigMethodProvider')]
	public function testBlockedMethodWithBlockedConfig(string $method): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'fieldMethods' => [
				'shout' => fn (FieldObject $field) => $field
			],
			'options' => [
				'kql' => ['methods' => ['blocked' => [
					$object::class . '::toPages',
					$object::class . '::shout'
				]]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		(new Field($object))->$method();
	}

	public function testBlockedMethodWithBlockedConfigForAlias(): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => [$object::class . '::kirbytext']]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::kt()" is not allowed in the API context');

		(new Field($object))->kt();
	}

	#[DataProvider('contentMethodProvider')]
	public function testContentMethodInCallbackOnValueFromQuery(string $method): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::' . $method . '()" is not allowed on values from the query in the API context');

		Kql::run('site.foo.or("(link: contact)").callback((field) => field.' . $method . ')');
	}

	public function testContentMethodInNestedCallbackOnValueFromQuery(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::kirbytext()" is not allowed on values from the query in the API context');

		Kql::run('site.foo.or("(link: contact)").callback((field) => field.callback((inner) => inner.kirbytext))');
	}

	public function testContentMethodOnContent(): void
	{
		$this->content();

		$this->assertStringContainsString('>Contact</a>', Kql::run('page("about").text.callback((field) => field.kirbytext)'));

		$this->assertStringContainsString('>Contact</a>', Kql::run('page("about").text.kirbytext'));
		$this->assertStringContainsString('>Contact</a>', Kql::run('page("about").text.kt'));
		$this->assertStringContainsString('Hi', Kql::run('page("about").blocks.toBlocks.toHtml'));
		$this->assertSame('Item', Kql::run('page("about").items.toStructure.first.title.kirbytextinline'));
	}

	public static function contentMethodProvider(): array
	{
		return [
			['excerpt'],
			['kirbytags'],
			['kirbytext'],
			['KIRBYTEXT'],
			['kirbytextinline'],
			['kt'],
			['kti'],
			['markdown'],
			['md'],
			['permalinksToUrls'],
			['toBlocks'],
			['toEntries'],
			['toLayouts'],
			['toLink'],
			['toObject'],
			['toStructure'],
		];
	}

	#[DataProvider('contentMethodProvider')]
	public function testContentMethodOnValueFromQuery(string $method): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::' . $method . '()" is not allowed on values from the query in the API context');

		Kql::run('site.foo.or("(link: contact)").' . $method);
	}

	public function testContentMethodOnValueFromQueryWithAllowedConfig(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['allowed' => ['Kirby\Content\Field::kirbytext']]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('is not allowed on values from the query in the API context');

		Kql::run('site.foo.or("(link: contact)").kirbytext');
	}

	public function testContentMethodOnValueFromQueryWithoutParent(): void
	{
		// a value from the query, on a field without a parent
		$field = $this->call(
			object: new FieldObject(null, 'text', 'Hello'),
			method: 'short',
			args: [3, '(link: contact)']
		);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::kirbytext()" is not allowed on values from the query in the API context');

		$this->call(object: $field, method: 'kirbytext');
	}

	public function testCustomMethodWithAliasName(): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'fieldMethods' => [
				'kt' => fn (FieldObject $field) => 'custom'
			],
			'options' => [
				'kql' => ['methods' => ['blocked' => [$object::class . '::kirbytext']]]
			]
		]);

		$this->assertSame('custom', (new Field($object))->kt());
	}

	public function testQuery(): void
	{
		$object = new FieldObject($this->app->site(), 'test', 'site.title');
		$this->assertSame('Test Site', (string)$this->call(object: $object, method: 'query'));

		$object = new FieldObject($this->app->site(), 'test', 'model.children.first.slug');
		$this->assertSame('projects', (string)$this->call(object: $object, method: 'query'));
	}

	public static function queryMethodProvider(): array
	{
		return [
			['query', 'kirby.option("secret")'],
			['QUERY', 'kirby.option("secret")'],
			['replace', 'Hi {{ kirby.option("secret") }}'],
			['REPLACE', 'Hi {{ kirby.option("secret") }}'],
		];
	}

	#[DataProvider('queryMethodProvider')]
	public function testQueryMethodRefusesBlockedMethod(string $method, string $value): void
	{
		$this->allowQueryMethods();

		$object = new FieldObject($this->app->site(), 'test', $value);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\App::option()" is not allowed in the API context');

		$this->call(object: $object, method: $method);
	}

	#[DataProvider('queryMethodProvider')]
	public function testQueryMethodWithBlockedConfig(string $method, string $value): void
	{
		$object = new FieldObject($this->app->site(), 'test', $value);

		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => [
					$object::class . '::query',
					$object::class . '::replace'
				]]]
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		$this->call(object: $object, method: $method);
	}

	public function testQueryWithExpect(): void
	{
		$object = new FieldObject($this->app->site(), 'test', 'site.children');

		$this->assertInstanceOf('Kirby\Cms\Pages', $this->call(object: $object, method: 'query', args: ['Kirby\Cms\Pages']));
		$this->assertNull($this->call(object: $object, method: 'query', args: ['Kirby\Cms\Site']));
	}

	public function testQueryWithInvalidQuery(): void
	{
		// the core field method returns `null` for any error
		$object = new FieldObject($this->app->site(), 'test', 'page("missing").title');
		$this->assertNull($this->call(object: $object, method: 'query'));
	}

	public function testQueryWithoutParent(): void
	{
		$object = new FieldObject(null, 'test', 'site.title');
		$this->assertSame('Test Site', (string)$this->call(object: $object, method: 'query'));
	}

	public function testQueryWithoutValue(): void
	{
		$object = new FieldObject($this->app->site(), 'test', '');
		$this->assertNull($this->call(object: $object, method: 'query'));
	}

	public static function blockedMethodProvider(): array
	{
		return [
			['isValid'],
			['ISVALID'],
			['v'],
		];
	}

	#[DataProvider('blockedMethodProvider')]
	public function testRefusesBlockedFieldMethod(string $method): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		(new Field($object))->$method();
	}

	public static function objectMethodProvider(): array
	{
		return [
			['kirby'],
			['model'],
			['parent'],
		];
	}

	#[DataProvider('objectMethodProvider')]
	public function testRefusesObjectMethod(string $method): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "' . $object::class . '::' . $method . '()" is not allowed in the API context');

		(new Field($object))->$method();
	}

	public function testReplace(): void
	{
		$object = new FieldObject($this->app->site(), 'test', 'Hi {{ name }} on {{ site.title }} with {{ model.children.count }} pages');
		$result = $this->call(object: $object, method: 'replace', args: [['name' => 'Homer']]);

		// like the core field method, on a copy of the field
		$this->assertNotSame($object, $result);
		$this->assertSame('Hi Homer on Test Site with 3 pages', $result->value());
		$this->assertSame('Hi {{ name }} on {{ site.title }} with {{ model.children.count }} pages', $object->value());
	}

	public function testReplaceWithFallback(): void
	{
		$replace = fn (array $args) => $this->call(
			object: new FieldObject($this->app->site(), 'test', 'Hi {{ nobody }}'),
			method: 'replace',
			args: $args
		)->value();

		$this->assertSame('Hi ', $replace([]));
		$this->assertSame('Hi you', $replace([[], 'you']));

		// without a fallback, the placeholder stays
		$this->assertSame('Hi {{ nobody }}', $replace([[], null]));
	}

	public function testReplaceWithoutParent(): void
	{
		$object = new FieldObject(null, 'test', 'Hi {{ site.title }}');
		$this->assertSame('Hi Test Site', $this->call(object: $object, method: 'replace')->value());
	}

	public function testRunsCustomMethodNamedAfterBlockedAliasV(): void
	{
		$object = new FieldObject(null, 'test', 'a');

		$this->app->clone([
			'fieldMethods' => [
				'v' => fn (FieldObject $field) => 'custom'
			]
		]);

		$this->assertSame('custom', (new Field($object))->v());
	}

	public static function valueFromContentProvider(): array
	{
		return [
			'field'                     => ['site.title'],
			'or() with a value'         => ['site.title.or("(link: contact)")'],
			'or() with a field'         => ['site.foo.or(site.title)'],
			'field method'              => ['site.title.upper'],
			'field method with a field' => ['site.title.short(4, site.title)'],
			'query() with a field'      => ['site.foo.or("site.title").query'],
			'callback() with a field'   => ['site.foo.or("x").callback((field) => site.title)'],
		];
	}

	#[DataProvider('valueFromContentProvider')]
	public function testValueFromContent(string $query): void
	{
		$this->assertIsString(Kql::run($query . '.kirbytext'));

		// the field from the content stays usable
		$this->assertSame('<p>Test Site</p>', Kql::run('site.title.kirbytext'));
	}

	public static function valueFromQueryProvider(): array
	{
		return [
			'or()'                           => ['site.foo.or("(link: contact)")'],
			'value()'                        => ['site.title.value("(link: contact)")'],
			'field method'                   => ['site.foo.or("(link: contact)").upper'],
			'field method argument'          => ['site.title.short(4, "(link: contact)")'],
			'field method with such a field' => ['site.title.short(4, site.foo.or("(link: contact)"))'],
			'replace() argument'             => ['page("about").greeting.replace([], "(link: contact)")'],
			'callback()'                     => ['site.foo.or("(link: contact)").callback((field) => field)'],
			'or() with such a field'         => ['site.foo.or(site.foo.or("(link: contact)"))'],
		];
	}

	#[DataProvider('valueFromQueryProvider')]
	public function testValueFromQuery(string $query): void
	{
		$this->content();

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('::kirbytext()" is not allowed on values from the query in the API context');

		Kql::run($query . '.kirbytext');
	}
}
