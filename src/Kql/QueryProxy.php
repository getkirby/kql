<?php

namespace Kirby\Kql;

/**
 * Stands in for an interceptor in a query: the query
 * runner calls every public method of the object it is
 * given, so the proxy has no public method but `__call()`,
 * which hands each call to the interceptor's `__call()`
 * and thus to its allow and block lists
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @internal
 */
final class QueryProxy
{
	public function __call(string $method, array $args = []): mixed
	{
		return $this->interceptor->__call($method, $args);
	}

	/**
	 * A query that calls the constructor cannot swap
	 * the interceptor, as the property is read-only
	 */
	public function __construct(
		private readonly Interceptor $interceptor
	) {
	}
}
