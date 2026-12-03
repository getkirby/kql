<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Exception\PermissionException;
use Kirby\Kql\Interceptor;

class Lock extends Interceptor
{
	public const CLASS_ALIAS = 'lock';

	public function allowedMethods(): array
	{
		return [
			'isActive',
			'isLocked',
			'modified',
			'toArray',
			'user',
		];
	}

	/**
	 * Kirby calls any other date handler as a function
	 */
	protected function modified(...$args)
	{
		$handler = $args[1] ?? null;

		if ($handler !== null && in_array($handler, ['date', 'intl', 'strftime'], true) === false) {
			throw new PermissionException('The date handler is not allowed in the API context');
		}

		return $this->object->modified(...$args);
	}

	public function toArray(): array
	{
		return $this->object->toArray();
	}
}
