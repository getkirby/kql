<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Kql\Interceptor;
use Kirby\Toolkit\Locale;

class Language extends Interceptor
{
	public const CLASS_ALIAS = 'language';

	// `rules` holds every slug rule and `translations` every
	// custom string of the language, so they are only
	// returned when a query asks for them
	protected $toArray = [
		'code',
		'direction',
		'isDefault',
		'locale',
		'name',
		'url'
	];

	public function allowedMethods(): array
	{
		return [
			'code',
			'direction',
			'id',
			'isDefault',
			'locale',
			'name',
			'rules',
			'translations',
			'url'
		];
	}

	/**
	 * Names the locale categories, as the values of
	 * the `LC_*` constants differ between systems
	 */
	protected function locale(): array
	{
		return Locale::export($this->object->locale());
	}
}
