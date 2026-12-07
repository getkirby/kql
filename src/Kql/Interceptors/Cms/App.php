<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Kql\Interceptor;

class App extends Interceptor
{
	public const CLASS_ALIAS = 'kirby';

	protected $toArray = [
		'site',
		'url'
	];

	public function allowedMethods(): array
	{
		return [
			'collection',
			'defaultLanguage',
			'detectedLanguage',
			'file',
			'language',
			'languageCode',
			'languages',
			'multilang',
			'page',
			'roles',
			'site',
			'translation',
			'translations',
			'url',
			'user',
			'users',
			'version'
		];
	}

	/**
	 * Mirrors the system model of the REST API
	 */
	protected function version()
	{
		$permissions = $this->object->user()?->role()->permissions();

		if ($permissions?->for('access', 'system') !== true) {
			return null;
		}

		return $this->object->version();
	}
}
