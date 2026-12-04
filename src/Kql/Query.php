<?php

namespace Kirby\Kql;

use Kirby\Cms\App;
use Kirby\Exception\PermissionException;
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
	 * Global functions of the query that stand for
	 * the method of the same name of `Kirby\Cms\App`
	 */
	public const APP_FUNCTIONS = [
		'collection',
		'file',
		'page',
		'site',
		'user',
		'users'
	];

	/**
	 * The AST runner caches the resolver of each query
	 * together with the interceptor of the query that
	 * created it; KQL keeps its own cache, so that it
	 * never reuses a resolver of a core query, which
	 * has no interceptor
	 */
	public static array $cache = [];

	/**
	 * KQL always uses the AST runner, which intercepts
	 * every part of the query, whatever runner the
	 * `query.runner` option sets: the legacy runner
	 * resolves the arguments of a method and the parts
	 * of an expression with a core query, which has no
	 * interceptor, and a custom runner might skip the
	 * interceptor or share its cache with core queries
	 */
	public function __construct(string|null $query = null)
	{
		parent::__construct($query);

		$this->runner = DefaultRunner::for($this);

		$this->runner->global = static::functions();
	}

	/**
	 * Calls a global function of the query, unless the
	 * block list from the config lists it, e.g. with
	 * `Kirby\Query\Query::t` for `t()`; this covers the
	 * functions that plugins add, as KQL cannot know
	 * what they do
	 */
	protected static function callFunction(
		string $name,
		callable $entry,
		array $args
	): mixed {
		$method  = BaseQuery::class . '::' . $name;
		$blocked = array_map('strtolower', App::instance()->option('kql.methods.blocked', []));

		if (in_array(strtolower($method), $blocked, true) === true) {
			throw new PermissionException(
				message: 'The method "' . $method . '()" is not allowed in the API context'
			);
		}

		return $entry(...$args);
	}

	/**
	 * Returns the global functions of the query, e.g. `users`:
	 * those of the core that stand for a method of the app
	 * call it through its interceptor, so that its allow
	 * and block lists apply, every function can be blocked
	 * with its own entry, and like any method, each
	 * function only returns what the current user may see
	 */
	protected static function functions(): array
	{
		$functions = [];

		foreach (static::$entries as $name => $entry) {
			if (in_array($name, static::APP_FUNCTIONS, true) === true) {
				$entry = fn (...$args) => Interceptor::replace(App::instance())->__call($name, $args);
			}

			$functions[$name] = fn (...$args) => Interceptor::visible(
				static::callFunction(name: $name, entry: $entry, args: $args)
			);
		}

		return $functions;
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
