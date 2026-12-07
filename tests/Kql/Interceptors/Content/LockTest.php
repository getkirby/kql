<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Content\Lock as LockObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Lock::class)]
class LockTest extends TestCase
{
	public function testModifiedFormatsWithDateAsDateHandler(): void
	{
		$lock = new Lock(new LockObject(modified: 86400));

		$this->assertSame('1970', $lock->modified('Y', 'date'));
	}

	public function testModifiedRefusesStrtoupperAsDateHandler(): void
	{
		$lock = new Lock(new LockObject(modified: 86400));

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The date handler is not allowed in the API context');

		$lock->modified('Y', 'strtoupper');
	}

	public function testToArray(): void
	{
		$object = new LockObject(modified: 86400);
		$result = (new Lock($object))->toArray();

		$this->assertSame($object->toArray(), $result);
		$this->assertSame(['isLegacy', 'isLocked', 'modified', 'user'], array_keys($result));
	}
}
