<?php

namespace Kirby\Kql;

use Kirby\Cms\App;
use Kirby\Exception\AuthException;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Sends requests to the `query` endpoint
 * of the API, which the plugin registers
 */
#[CoversClass(Kql::class)]
class ApiTest extends TestCase
{
	protected string $tmp;

	public function setUp(): void
	{
		parent::setUp();

		$this->tmp = sys_get_temp_dir() . '/kql-api-test';
	}

	public function tearDown(): void
	{
		App::instance()->session()->destroy();
		Dir::remove($this->tmp);

		parent::tearDown();
	}

	/**
	 * Authentication needs writable roots for the session
	 */
	protected function request(
		array $body,
		array $options = []
	): App {
		return $this->app->clone([
			'options' => $options,
			'roots'   => [
				'index' => $this->tmp
			],
			'request' => [
				'body'   => $body,
				'method' => 'POST'
			]
		]);
	}

	public function testQuery(): void
	{
		$app = $this->request(
			body: [
				'query'  => 'site.children',
				'select' => ['title' => 'page.title.upper']
			],
			options: ['api' => ['allowImpersonation' => true]]
		);

		$app->impersonate('kirby');

		$this->assertSame([
			'code'   => 200,
			'result' => [
				['title' => 'PROJECTS'],
				['title' => 'ABOUT'],
				['title' => 'CONTACT'],
			],
			'status' => 'ok'
		], $app->api()->call(path: 'query', method: 'POST'));
	}

	public function testQueryRequiresAuthentication(): void
	{
		$app = $this->request(body: ['query' => 'site.title']);

		$this->expectException(AuthException::class);
		$this->expectExceptionMessage('Unauthenticated');

		$app->api()->call(path: 'query', method: 'POST');
	}

	public function testQueryWithoutAuthentication(): void
	{
		$app = $this->request(
			body: ['query' => 'site.title'],
			options: ['kql' => ['auth' => false]]
		);

		$this->assertSame([
			'code'   => 200,
			'result' => 'Test Site',
			'status' => 'ok'
		], $app->api()->call(path: 'query', method: 'POST'));
	}
}
