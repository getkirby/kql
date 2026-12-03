<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Language as LanguageObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Language::class)]
class LanguageTest extends TestCase
{
	protected function language(): Language
	{
		return new Language(new LanguageObject([
			'code'         => 'de',
			'default'      => true,
			'locale'       => [LC_ALL => 'de_DE', LC_TIME => 'de_AT'],
			'name'         => 'Deutsch',
			'translations' => ['readMore' => 'Weiterlesen']
		]));
	}

	public static function forbiddenMethodProvider(): array
	{
		return [
			['delete'],
			['guards'],
			['permissions'],
			['slugs'],
			['variables'],
		];
	}

	#[DataProvider('forbiddenMethodProvider')]
	public function testForbiddenMethod(string $method): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Language::' . $method . '()" is not allowed in the API context');

		$this->language()->$method();
	}

	public function testLocaleNamesCategories(): void
	{
		$this->assertSame(
			['LC_ALL' => 'de_DE', 'LC_TIME' => 'de_AT'],
			$this->language()->locale()
		);
	}

	public function testRulesReturnsSlugRules(): void
	{
		$this->assertSame('ae', $this->language()->rules()['ä']);
	}

	public function testToArrayLeavesOutRulesAndTranslations(): void
	{
		$this->assertSame([
			'code'      => 'de',
			'direction' => 'ltr',
			'isDefault' => true,
			'locale'    => ['LC_ALL' => 'de_DE', 'LC_TIME' => 'de_AT'],
			'name'      => 'Deutsch',
			'url'       => '/de'
		], $this->language()->toArray());
	}

	public function testTranslationsReturnsStrings(): void
	{
		$this->assertSame(
			['readMore' => 'Weiterlesen'],
			$this->language()->translations()
		);
	}
}
