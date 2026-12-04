<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Block as BlockObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Block::class)]
class BlockTest extends TestCase
{
	protected function block(): Block
	{
		return new Block(new BlockObject([
			'type'    => 'text',
			'content' => ['text' => 'Hello']
		]));
	}

	public function testAllowedMethod(): void
	{
		$this->assertSame('text', $this->block()->type());
		$this->assertSame('Hello', $this->block()->content()->get('text')->value());
	}

	public function testContentField(): void
	{
		$this->assertSame('Hello', $this->block()->text()->value());
	}

	public function testForbiddenMethod(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Block::controller()" is not allowed in the API context');
		$this->block()->controller();
	}

	public function testToArray(): void
	{
		$this->assertSame(
			['content', 'id', 'isEmpty', 'isHidden', 'type'],
			array_keys($this->block()->toArray())
		);
	}
}
