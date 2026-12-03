<?php

namespace Kirby\Kql;

use Kirby\Exception\PermissionException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

class TestProxiedInterceptor extends Interceptor
{
	public const CLASS_ALIAS = 'test';

	public function allowedMethods(): array
	{
		return [
			'listed'
		];
	}

	protected function listed(): string
	{
		return 'listed';
	}

	public function unlisted(): string
	{
		return 'unlisted';
	}
}

#[CoversClass(QueryProxy::class)]
class QueryProxyTest extends TestCase
{
	public function testCallAllowedInterceptorMethod(): void
	{
		$proxy = new QueryProxy(new TestProxiedInterceptor(new TestObject()));
		$this->assertSame('listed', $proxy->listed());
	}

	public static function forbiddenMethodProvider(): array
	{
		return [
			['__debugInfo'],
			['allowedMethods'],
			['isAllowedMethod'],
			['more'],
			['toArray'],
			['unlisted'],
		];
	}

	#[DataProvider('forbiddenMethodProvider')]
	public function testCallForbiddenMethod(string $method): void
	{
		$proxy = new QueryProxy(new TestProxiedInterceptor(new TestObject()));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Kql\TestObject::' . $method . '()" is not allowed in the API context');

		$proxy->$method('test');
	}

	public function testQueryCannotCallUnlistedPublicMethod(): void
	{
		$interceptor = new TestProxiedInterceptor(new TestObject());

		$this->assertSame('listed', Kql::query('test.listed', $interceptor));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Kql\TestObject::unlisted()" is not allowed in the API context');

		Kql::query('test.unlisted', $interceptor);
	}
}
