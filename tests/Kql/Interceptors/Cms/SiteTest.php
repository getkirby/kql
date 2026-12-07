<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Site::class)]
class SiteTest extends TestCase
{
	protected function site(): Site
	{
		return new Site($this->app->site());
	}

	public function testAllowedMethod(): void
	{
		$this->assertSame('Test Site', $this->site()->title()->value());
		$this->assertSame('about', $this->site()->page('about')->slug());
	}

	public function testForbiddenMethod(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Site::root()" is not allowed in the API context');
		$this->site()->root();
	}

	public function testToArray(): void
	{
		$this->assertSame(
			['children', 'drafts', 'files', 'title', 'url'],
			array_keys($this->site()->toArray())
		);
	}
}
