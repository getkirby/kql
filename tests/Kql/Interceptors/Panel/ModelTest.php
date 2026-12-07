<?php

namespace Kirby\Kql\Interceptors\Panel;

use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Model::class)]
class ModelTest extends TestCase
{
	public function testDragTextReturnsMarkdownLinkForMarkdownType(): void
	{
		$app   = $this->app->clone(['options' => ['content' => ['uuid' => false]]]);
		$panel = new Model($app->page('projects')->panel());

		$this->assertSame('[projects](/projects)', $panel->dragText('markdown'));
	}

	public function testDragTextReturnsNullForSite(): void
	{
		$this->assertNull((new Model($this->app->site()->panel()))->dragText());
	}

	public function testDragTextReturnsPageLink(): void
	{
		$app   = $this->app->clone(['options' => ['content' => ['uuid' => false]]]);
		$panel = new Model($app->page('projects')->panel());

		$this->assertSame('(link: projects text: projects)', $panel->dragText());
	}

	public function testImageIgnoresSettings(): void
	{
		$panel = new Model($this->app->site()->panel());

		$this->assertSame($panel->image(), $panel->image(['{{ site.title }}']));
	}

	public function testImageReturnsNullForFalse(): void
	{
		$this->assertNull((new Model($this->app->site()->panel()))->image(false));
	}

	public function testRefusesDragTextListedInKqlMethodsBlocked(): void
	{
		$app = $this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Panel\Site::dragText']]]]]);

		$this->expectException(PermissionException::class);
		(new Model($app->site()->panel()))->dragText();
	}

	public function testToArrayLeavesOutDragTextListedInKqlMethodsBlocked(): void
	{
		$app = $this->app->clone(['options' => ['kql' => ['methods' => ['blocked' => ['Kirby\Panel\Site::dragText']]]]]);

		$this->assertArrayNotHasKey('dragText', (new Model($app->site()->panel()))->toArray());
	}
}
