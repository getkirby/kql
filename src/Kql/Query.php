<?php

namespace Kirby\Kql;

use Kirby\Query\Query as BaseQuery;

/**
 * Extends the core Query class with the KQL-specific
 * functionalities to intercept the segments chain calls
 *
 * @package   Kirby KQL
 * @author    Nico Hoffmann <nico@getkirby.com>
 * @link      https://getkirby.com
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Query extends BaseQuery
{
	/**
	 * Intercepts the chain of segments called
	 * on each other by replacing objects with
	 * their corresponding Interceptor which
	 * handles blocking calls to restricted methods;
	 * the query reaches the interceptor through a
	 * proxy, so that it can only call `__call()`,
	 * while objects of a class in `kql.classes.allowed`
	 * have no interceptor and are used as they are
	 */
	public function intercept(mixed $result): mixed
	{
		if (is_object($result) === false) {
			return $result;
		}

		$object = Interceptor::replace($result);

		if ($object instanceof Interceptor) {
			return new QueryProxy($object);
		}

		return $object;
	}
}
