<?php

namespace Kirby\Kql;

use Kirby\Query\Query as BaseQuery;

/**
 * Extends the core Query class with the KQL-specific
 * functionalities to intercept the segments chain calls
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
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
		$result = Interceptor::visible($result);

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
