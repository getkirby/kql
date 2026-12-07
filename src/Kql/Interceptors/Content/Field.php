<?php

namespace Kirby\Kql\Interceptors\Content;

use Closure;
use Kirby\Cms\HasMethods;
use Kirby\Cms\Site;
use Kirby\Content\Field as FieldObject;
use Kirby\Content\FieldMethods;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Interceptor;
use Kirby\Kql\Query;
use ReflectionClass;
use ReflectionMethod;
use Throwable;
use WeakMap;

class Field extends Interceptor
{
	/**
	 * Lowercase names of the core field methods that call
	 * a class or a validator by a name from the query;
	 * `query` and `replace` resolve with a KQL query
	 * instead, see `QUERY_METHODS`
	 */
	public const BLOCKED_FIELD_METHODS = [
		'isvalid',
		'toenum'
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
	 * Lowercase names of the core field method aliases,
	 * mapped to the method they call; hardcoded, as reading
	 * Kirby's `@see self::method()` docblocks would yield no
	 * aliases with `opcache.save_comments=0`, and blocking
	 * a method would then no longer block its aliases
	 */
	public const FIELD_METHOD_ALIASES = [
		'bool'  => 'tobool',
		'esc'   => 'escape',
		'float' => 'tofloat',
		'h'     => 'html',
		'int'   => 'toint',
		'kt'    => 'kirbytext',
		'kti'   => 'kirbytextinline',
		'link'  => 'tolink',
		'md'    => 'markdown',
		'model' => 'parent',
		'sp'    => 'smartypants',
		'v'     => 'isvalid',
		'x'     => 'xml',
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

	protected static array|null $fieldMethods = null;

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

		// even if the allow list from the config lists them,
		// as they would render or parse a value from the query
		if (
			in_array($this->fieldMethodName($method), static::CONTENT_METHODS, true) === true &&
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

		// core field methods
		if (in_array(strtolower($method), static::fieldMethods(), true) === true) {
			return $this->object->$method(...$args);
		}

		// custom field methods registered by plugins
		if (
			method_exists($this->object, $method) === false &&
			$this->object->hasMethod(strtolower($method)) === true
		) {
			return $this->object->$method(...$args);
		}

		$this->forbiddenMethod($method);
	}

	/**
	 * Returns the lowercase name of the core
	 * field method that an alias stands for
	 */
	protected function fieldMethodName(string $method): string
	{
		$name = strtolower($method);
		return static::FIELD_METHOD_ALIASES[$name] ?? $name;
	}

	/**
	 * Returns the lowercase names of all core field methods
	 * from the `FieldMethods` trait, without the internal
	 * `HasMethods` helpers and blocked methods;
	 * protected, so that a query cannot call it
	 */
	protected static function fieldMethods(): array
	{
		if (static::$fieldMethods !== null) {
			return static::$fieldMethods;
		}

		$helpers = array_map(
			fn (ReflectionMethod $method) => strtolower($method->getName()),
			(new ReflectionClass(HasMethods::class))->getMethods()
		);

		$methods = [];

		foreach ((new ReflectionClass(FieldMethods::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			$name = strtolower($method->getName());

			$aliasedMethod = static::FIELD_METHOD_ALIASES[$name] ?? $name;

			if (
				$method->isStatic() === true ||
				str_starts_with($name, '__') === true ||
				in_array($name, $helpers, true) === true ||
				in_array($aliasedMethod, static::BLOCKED_FIELD_METHODS, true) === true
			) {
				continue;
			}

			$methods[] = $name;
		}

		return static::$fieldMethods = $methods;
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

	/**
	 * Blocking a core field method also blocks its aliases
	 */
	protected function isBlockedMethod(string $method): bool
	{
		$aliasedMethod = static::FIELD_METHOD_ALIASES[strtolower($method)] ?? null;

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
	 * Returns the data that the core field methods
	 * pass to the query of the field value
	 */
	protected function queryData(): array
	{
		$kirby  = $this->object->kirby();
		$parent = $this->object->parent();

		if ($parent === null) {
			return [
				'kirby' => $kirby,
				'site'  => $kirby->site(),
				'page'  => $kirby->page()
			];
		}

		return [
			'kirby'              => $kirby,
			'site'               => $parent instanceof Site ? $parent : $parent->site(),
			'model'              => $parent,
			$parent::CLASS_ALIAS => $parent
		];
	}

	/**
	 * Resolves the field value as query like the
	 * core field method, but with the query of KQL
	 */
	protected function queryValue(string|null $expect = null): mixed
	{
		if (empty($this->object->value()) === true) {
			return null;
		}

		$result = $this->resolveQuery($this->object->value(), $this->queryData());

		if ($expect !== null && $result instanceof $expect === false) {
			return null;
		}

		return $result;
	}

	/**
	 * Replaces the placeholders in the field value
	 * like the core field method, but resolves
	 * them with the query of KQL
	 */
	protected function replacePlaceholders(
		array $data = [],
		string|null $fallback = ''
	): FieldObject {
		$data  = [...$this->queryData(), ...$data];
		$value = preg_replace_callback(
			'!(?:{{|{<|{)(.*?)(?:}}|>}|})!',
			function (array $match) use ($data, $fallback): string {
				$query = trim($match[1]);

				// empty placeholders like `{}` are no queries
				if ($query === '') {
					return $match[0];
				}

				$result   = $this->resolveQuery($query, $data);
				$result ??= $fallback;

				// without a result, keep the original placeholder
				return (string)($result ?? $match[0]);
			},
			$this->object->value() ?? ''
		);

		return $this->object->value($value);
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
