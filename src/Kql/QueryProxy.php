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
	/**
	 * A query that calls the constructor cannot swap
	 * the interceptor, as the property is read-only
	 */
	public function __construct(
		private readonly Interceptor $interceptor
	) {
	}

	public function __call(string $method, array $args = []): mixed
	{
		// the result only holds what the current user may see,
		// also when the query uses it as a value, e.g. in a
		// condition, and not only when it calls a method on it
		return Interceptor::visible($this->interceptor->__call($method, $args));
	}
}
