<?php

namespace Kirby\Kql;

use Kirby\Cms\Page;
use Kirby\Exception\PermissionException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\Kirby\Kql\Query::class)]
class QueryTest extends TestCase
{
	public function testIntercept(): void
	{
		// non-object
		$query = new Query('foo.bar');
		$result = $query->intercept('test');
		$this->assertSame('test', $result);

		// object with an interceptor: the query gets a proxy
		$result = $query->intercept(new Page(['slug' => 'test']));
		$this->assertInstanceOf(QueryProxy::class, $result);
		$this->assertSame('test', $result->slug());

		// object without an interceptor
		$object = new TestObject();
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('Access to the class "Kirby\Kql\TestObject" is not supported');
		$query->intercept($object);
	}

	public function testInterceptAllowedClass(): void
	{
		$this->app->clone([
			'options' => [
				'kql' => ['classes' => ['allowed' => [TestObject::class]]]
			]
		]);

		// an allowed class has no interceptor,
		// so the query gets the object itself
		$object = new TestObject();
		$query  = new Query('test.more');

		$this->assertSame($object, $query->intercept($object));
		$this->assertSame('no', $query->resolve(['test' => $object]));
	}
}
