<?php

namespace Kirby\Kql\Interceptors\Panel;

use Kirby\Kql\Interceptor;

class Model extends Interceptor
{
	public const CLASS_ALIAS = 'panel';

	protected $toArray = [
		'dragText',
		'image',
		'path',
		'url',
	];

	public function allowedMethods(): array
	{
		return [
			'dragText',
			'image',
			'path',
			'url',
		];
	}

	/**
	 * Only the Panel page and file have a drag text
	 */
	protected function dragText(...$args)
	{
		if (method_exists($this->object, 'dragText') === false) {
			return null;
		}

		return $this->object->dragText(...$args);
	}

	/**
	 * Kirby runs image settings as queries and string
	 * templates, unless they hide the thumbnail
	 */
	protected function image($settings = null, ...$args)
	{
		if ($settings !== false && $settings !== 'icon') {
			$settings = [];
		}

		return $this->object->image($settings, ...$args);
	}
}
