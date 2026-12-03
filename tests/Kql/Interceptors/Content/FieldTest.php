<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Cms\Blocks;
use Kirby\Content\Field as FieldObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(Field::class)]
class FieldTest extends TestCase
{
	public function tearDown(): void
	{
		FieldObject::$methods = [];
	}

	public static function blockedMethodProvider(): array
	{
		return [
			['getMethod'],
			['hasMethod'],
			['kirby'],
			['model'],
			['parent'],
			['toEnum'],
		];
	}

	#[DataProvider('blockedMethodProvider')]
	public function testBlockedMethod(string $method): void
	{
		$field = new Field(new FieldObject(null, 'test', 'a'));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::' . $method . '()" is not allowed in the API context');

		$field->$method('test');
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
		$this->app->clone([
			'fieldMethods' => [
				'shout' => fn (FieldObject $field) => $field
			],
			'options' => [
				'kql' => ['methods' => ['blocked' => [
					'Kirby\Content\Field::toPages',
					'Kirby\Content\Field::shout'
				]]]
			]
		]);

		$field = new Field(new FieldObject(null, 'test', 'a'));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::' . $method . '()" is not allowed in the API context');

		$field->$method();
	}

	public function testBlockedMethodWithBlockedConfigForAlias(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['methods' => ['blocked' => ['Kirby\Content\Field::kirbytext']]]
			]
		]);

		$field = new Field(new FieldObject(null, 'test', 'a'));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::kt()" is not allowed in the API context');

		$field->kt();
	}

	public function testCoreMethods(): void
	{
		$field = new Field(new FieldObject(null, 'test', 'Hello World'));

		$this->assertSame('HELLO WORLD', $field->upper()->value());
		$this->assertSame('HELLO WORLD', $field->UPPER()->value());
		$this->assertSame('hello-world', $field->slug()->value());
		$this->assertSame(2, $field->words());
		$this->assertInstanceOf(Blocks::class, $field->toBlocks());
	}

	public function testCustomMethod(): void
	{
		$this->app->clone([
			'fieldMethods' => [
				'shout' => fn (FieldObject $field) => $field->value(strtoupper($field->value) . '!')
			]
		]);

		$field = new Field(new FieldObject(null, 'test', 'hello'));
		$this->assertSame('HELLO!', $field->shout()->value());
	}

	/**
	 * Kirby marks its field method aliases with `@see self::method()`;
	 * a new or changed alias must be added to the constant
	 */
	public function testFieldMethodAliasesMatchKirby(): void
	{
		$aliases = [];

		foreach ((new ReflectionClass(FieldObject::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if (
				str_starts_with($method->getName(), '__') === false &&
				preg_match('/@see self::(\w+)\(\)/', $method->getDocComment() ?: '', $matches) === 1
			) {
				$aliases[strtolower($method->getName())] = strtolower($matches[1]);
			}
		}

		$this->assertNotSame([], $aliases, 'Kirby\'s docblocks could not be read');

		ksort($aliases);

		$this->assertSame($aliases, Field::FIELD_METHOD_ALIASES);
	}

	public function testFieldMethods(): void
	{
		$methods = (new ReflectionMethod(Field::class, 'fieldMethods'))->invoke(null);

		$this->assertContains('kirbytext', $methods);
		$this->assertContains('toblocks', $methods);
		$this->assertContains('upper', $methods);
		$this->assertNotContains('__call', $methods);
		$this->assertNotContains('getmethod', $methods);
		$this->assertNotContains('hasmethod', $methods);
		$this->assertNotContains('toenum', $methods);
	}

	public static function helperMethodProvider(): array
	{
		return [
			['fieldMethodAliases'],
			['fieldMethods'],
			['isBlockedMethod'],
		];
	}

	#[DataProvider('helperMethodProvider')]
	public function testHelperMethodIsNotReachable(string $method): void
	{
		$field = new Field(new FieldObject(null, 'test', 'a'));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Content\Field::' . $method . '()" is not allowed in the API context');

		$field->$method('test');
	}

	public function testToResponse(): void
	{
		$field = new Field(new FieldObject(null, 'test', 'hello'));
		$this->assertSame('hello', $field->toResponse());
	}
}
