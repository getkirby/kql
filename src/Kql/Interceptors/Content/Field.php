<?php

namespace Kirby\Kql\Interceptors\Content;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\Site;
use Kirby\Content\Field as FieldObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Interceptor;
use Kirby\Kql\Query;
use Throwable;
use WeakMap;

class Field extends Interceptor
{
	/**
	 * Lowercase names of the core field methods that call
	 * a validator by a name from the query; `query` and
	 * `replace` resolve with a KQL query instead,
	 * see `QUERY_METHODS`
	 */
	public const BLOCKED_FIELD_METHODS = [
		'isvalid'
	];

	public const CLASS_ALIAS = 'field';

	/**
	 * Lowercase names of the core field methods that render
	 * the field value as KirbyText, Markdown or blocks, or
	 * parse it into fields, models or links; KQL only runs
	 * them on values from the content, not on values that
	 * a query supplies, e.g. with `or("…")`
	 */
	public const CONTENT_METHODS = [
		'excerpt',
		'kirbytags',
		'kirbytext',
		'kirbytextinline',
		'markdown',
		'permalinkstourls',
		'toblocks',
		'toentries',
		'tolayouts',
		'tolink',
		'toobject',
		'tostructure'
	];

	/**
	 * Core field methods that resolve the field value
	 * as query or template with a core query, which
	 * has no interceptor, and the methods of this
	 * interceptor that resolve it with a KQL query
	 */
	public const QUERY_METHODS = [
		'query'   => 'queryValue',
		'replace' => 'replacePlaceholders'
	];

	/**
	 * Fields with a value that a query supplied
	 */
	protected static WeakMap|null $fromQuery = null;

	public function __call($method, array $args = [])
	{
		// a field method passes a clone of the field to a
		// closure, e.g. `callback()`, so the clone needs to
		// keep where the value of the field is from
		if (static::isFromQuery($this->object) === true) {
			$args = array_map(
				fn (mixed $arg) => $arg instanceof Closure ? static::markArguments($arg) : $arg,
				$args
			);
		}

		$result = $this->callFieldMethod($method, $args);

		// a field keeps a value from the query, and gets
		// one when the query passes values of its own,
		// e.g. a fallback to `or("…")`; a field that is
		// returned as it is keeps where its value is from
		if (
			$result instanceof FieldObject &&
			$result !== $this->object &&
			in_array($result, $args, true) === false &&
			(
				static::isFromQuery($this->object) === true ||
				static::hasQueryValues($args) === true
			)
		) {
			static::markFromQuery($result);
		}

		return $result;
	}

	public function allowedMethods(): array
	{
		return [
			'exists',
			'isEmpty',
			'isNotEmpty',
			'key',
			'or',
			'value'
		];
	}

	protected function callFieldMethod(string $method, array $args): mixed
	{
		// the block list from the config also covers
		// core field methods and custom field methods
		if ($this->isBlockedMethod($method) === true) {
			$this->forbiddenMethod($method);
		}

		$fieldMethod = $this->fieldMethodName($method);

		// even if the allow list from the config lists them,
		// as they would render or parse a value from the query
		if (
			in_array($fieldMethod, static::CONTENT_METHODS, true) === true &&
			static::isFromQuery($this->object) === true &&
			static::isContentValue($this->object) === false
		) {
			throw new PermissionException(
				message: 'The method "' . $this->object::class . '::' . $method . '()" is not allowed on values from the query in the API context'
			);
		}

		// even if the allow list from the config
		// lists them, as the core methods would
		// skip the interceptor for the field value
		if ($query = static::QUERY_METHODS[strtolower($method)] ?? null) {
			return $this->$query(...$args);
		}

		if ($this->isAllowedMethod($method) === true) {
			return $this->callMethod($method, $args);
		}

		if (in_array($fieldMethod, static::BLOCKED_FIELD_METHODS, true) === true) {
			$this->forbiddenMethod($method);
		}

		// field methods
		$methods = array_keys($this->object::$methods);
		$method  = strtolower($method);

		if (in_array($method, $methods) === true) {
			return $this->object->$method(...$args);
		}

		// aliases
		$aliases = array_keys($this->object::$aliases);
		$alias   = strtolower($method);

		if (in_array($alias, $aliases) === true) {
			return $this->object->$method(...$args);
		}

		$this->forbiddenMethod($method);
	}

	/**
	 * Returns the lowercase name of the core
	 * field method that an alias stands for;
	 * a custom field method can take over an alias name
	 */
	protected function fieldMethodName(string $method): string
	{
		$name = strtolower($method);

		if (isset($this->object::$methods[$name]) === true) {
			return $name;
		}

		return strtolower($this->object::$aliases[$name] ?? $name);
	}

	/**
	 * Whether the arguments hold values from the query:
	 * strings, arrays and closures, or fields with such a value
	 */
	protected static function hasQueryValues(array $args): bool
	{
		foreach ($args as $arg) {
			if ($arg instanceof FieldObject) {
				if (static::isFromQuery($arg) === true) {
					return true;
				}

				continue;
			}

			if (
				is_string($arg) === true ||
				is_array($arg) === true ||
				$arg instanceof Closure
			) {
				return true;
			}
		}

		return false;
	}

	protected function isBlockedMethod(string $method): bool
	{
		// a custom field method can take over an alias name
		$aliasedMethod = isset($this->object::$methods[strtolower($method)]) === false
			? $this->object::$aliases[strtolower($method)] ?? null
			: null;

		if ($aliasedMethod !== null && parent::isBlockedMethod($aliasedMethod) === true) {
			return true;
		}

		return parent::isBlockedMethod($method);
	}

	/**
	 * Whether the field holds the value that the content
	 * of its parent holds for it, e.g. when a query
	 * returns a field from the content
	 */
	protected static function isContentValue(FieldObject $field): bool
	{
		$parent = $field->parent();

		if ($parent === null || method_exists($parent, 'content') === false) {
			return false;
		}

		return $parent->content()->get($field->key())->value() === $field->value();
	}

	/**
	 * Whether the value of the field comes from the query
	 */
	protected static function isFromQuery(FieldObject $field): bool
	{
		return isset(static::$fromQuery[$field]) === true;
	}

	/**
	 * Wraps a closure from the query, so that the
	 * fields it gets hold a value from the query
	 */
	protected static function markArguments(Closure $closure): Closure
	{
		return function (mixed ...$args) use ($closure): mixed {
			foreach ($args as $arg) {
				if ($arg instanceof FieldObject) {
					static::markFromQuery($arg);
				}
			}

			return $closure(...$args);
		};
	}

	/**
	 * Marks the field as holding a value from the query
	 */
	protected static function markFromQuery(FieldObject $field): void
	{
		static::$fromQuery ??= new WeakMap();
		static::$fromQuery[$field] = true;
	}

	/**
	 * Resolves the field value as query like the
	 * core field method, but with the query of KQL
	 */
	protected function queryValue(string|null $expect = null): mixed
	{
		if (empty($this->object->value) === true) {
			return null;
		}

		$result = $this->resolveQuery($this->object->value, $this->queryData());

		if ($expect !== null && $result instanceof $expect === false) {
			return null;
		}

		return $result;
	}

	/**
	 * Returns the data that the core field methods
	 * pass to the query of the field value
	 */
	protected function queryData(): array
	{
		$kirby  = App::instance();
		$parent = $this->object->parent();

		if ($parent === null) {
			return [
				'kirby' => $kirby,
				'site'  => $kirby->site(),
				'page'  => $kirby->page()
			];
		}

		$data = [
			'kirby' => $kirby,
			'site'  => $parent instanceof Site ? $parent : $kirby->site(),
			'model' => $parent
		];

		if (defined($parent::class . '::CLASS_ALIAS') === true) {
			$data[$parent::CLASS_ALIAS] = $parent;
		}

		return $data;
	}

	/**
	 * Replaces the placeholders in the field value
	 * like the core field method, but resolves
	 * them with the query of KQL
	 */
	protected function replacePlaceholders(
		array $data = [],
		string|null $fallback = ''
	): object {
		$data  = [...$this->queryData(), ...$data];
		$field = clone $this->object;

		$field->value = preg_replace_callback(
			'!(?:{{|{<|{)(.*?)(?:}}|>}|})!',
			function (array $match) use ($data, $fallback) {
				$result   = $this->resolveQuery(trim($match[1]), $data);
				$result ??= $fallback;

				// without a result, keep the original placeholder
				return (string)($result ?? $match[0]);
			},
			$field->value ?? ''
		);

		return $field;
	}

	/**
	 * Resolves the query like the core field methods,
	 * which return `null` for any error, except that
	 * KQL refuses a method
	 */
	protected function resolveQuery(string $query, array $data): mixed
	{
		try {
			return Query::factory($query)->resolve($data);
		} catch (PermissionException $e) {
			throw $e;
		} catch (Throwable) {
			return null;
		}
	}

	public function toResponse()
	{
		return $this->object->toString();
	}
}
