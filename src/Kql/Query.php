<?php

namespace Kirby\Kql;

use Kirby\Query\Query as BaseQuery;
use Kirby\Query\Runners\DefaultRunner;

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
	 * The AST runner caches the resolver of each query
	 * together with the interceptor of the query that
	 * created it; KQL keeps its own cache, so that it
	 * never reuses a resolver of a core query, which
	 * has no interceptor
	 */
	public static array $cache = [];

	/**
	 * The legacy runner resolves the arguments of a
	 * method and the parts of an expression with a
	 * core query, which has no interceptor; KQL uses
	 * the AST runner instead, which intercepts every
	 * part of the query
	 */
	public function __construct(string|null $query = null)
	{
		parent::__construct($query);

		if ($this->runner === 'legacy') {
			$this->runner = DefaultRunner::for($this);
		}
	}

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
