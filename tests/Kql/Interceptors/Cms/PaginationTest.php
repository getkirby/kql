<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Pagination as PaginationObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Kql;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Pagination::class)]
class PaginationTest extends TestCase
{
	protected function pagination(): Pagination
	{
		return new Pagination(new PaginationObject([
			'limit' => 2,
			'page'  => 1,
			'total' => 5
		]));
	}

	public function testAllowedMethod(): void
	{
		$pagination = $this->pagination();

		$this->assertSame(2, $pagination->nextPage());
		$this->assertTrue($pagination->hasNextPage());
		$this->assertSame([1, 2, 3], $pagination->range());
	}

	public function testForbiddenMethod(): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\Pagination::clone()" is not allowed in the API context');

		$this->pagination()->clone();
	}

	public function testQueryOnPaginatedCollection(): void
	{
		$this->app->clone([
			'collections' => [
				'latest' => fn ($site) => $site->children()->paginate(2)
			]
		]);

		$this->assertSame(2, Kql::run('collection("latest").pagination.pages'));
		$this->assertSame(3, Kql::run('collection("latest").pagination.total'));
	}

	public function testToArray(): void
	{
		$this->assertSame([
			'end'       => 2,
			'firstPage' => 1,
			'lastPage'  => 3,
			'limit'     => 2,
			'offset'    => 0,
			'page'      => 1,
			'pages'     => 3,
			'start'     => 1,
			'total'     => 5
		], $this->pagination()->toArray());
	}
}
