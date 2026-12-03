<?php

namespace Kirby\Kql\Interceptors\Content;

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

	public function __call($method, array $args = [])
	{
		// the block list from the config also covers
		// core field methods and custom field methods
		if ($this->isBlockedMethod($method) === true) {
			$this->forbiddenMethod($method);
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
