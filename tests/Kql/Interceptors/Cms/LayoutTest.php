<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Layout as LayoutObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Layout::class)]
#[CoversClass(LayoutColumn::class)]
#[CoversClass(LayoutColumns::class)]
class LayoutTest extends TestCase
{
	protected function layout(): LayoutObject
	{
		return new LayoutObject([
			'attrs'   => ['foo' => 'bar'],
			'columns' => [['width' => '1/1']]
		]);
	}

	public function testAllowedMethod(): void
	{
		$this->assertSame(1, (new Layout($this->layout()))->columns()->count());
	}

	public function testForbiddenMethod(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Layout::kirby()" is not allowed in the API context');
		(new Layout($this->layout()))->kirby();
	}

	public function testLayoutColumnRefusesUnknownName(): void
	{
		$this->expectException(PermissionException::class);
		(new LayoutColumn($this->layout()->columns()->first()))->foo();
	}

	public function testLayoutColumnsToArray(): void
	{
		$columns = $this->layout()->columns();
		$result  = (new LayoutColumns($columns))->toArray();

		$this->assertSame($columns->toArray(), $result);
		$this->assertSame('1/1', $result[0]['width']);
	}

	public function testUnknownNameReadsAttribute(): void
	{
		$this->assertSame('bar', (new Layout($this->layout()))->foo()->value());
	}
}
