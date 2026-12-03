<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Kql\Interceptor;

class Pagination extends Interceptor
{
	public const CLASS_ALIAS = 'pagination';

	protected $toArray = [
		'end',
		'firstPage',
		'lastPage',
		'limit',
		'offset',
		'page',
		'pages',
		'start',
		'total'
	];

	public function allowedMethods(): array
	{
		return [
			'end',
			'firstPage',
			'firstPageUrl',
			'hasNextPage',
			'hasPage',
			'hasPages',
			'hasPrevPage',
			'isFirstPage',
			'isLastPage',
			'lastPage',
			'lastPageUrl',
			'limit',
			'nextPage',
			'nextPageUrl',
			'offset',
			'page',
			'pages',
			'pageUrl',
			'prevPage',
			'prevPageUrl',
			'range',
			'rangeEnd',
			'rangeStart',
			'start',
			'total'
		];
	}
}
