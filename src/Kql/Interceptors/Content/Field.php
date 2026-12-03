<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Cms\App;
use Kirby\Cms\Site;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Interceptor;
use Kirby\Kql\Query;
use Throwable;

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
	 * Core field methods that resolve the field value
	 * as query or template with a core query, which
	 * has no interceptor, and the methods of this
	 * interceptor that resolve it with a KQL query
	 */
	public const QUERY_METHODS = [
		'query'   => 'queryValue',
		'replace' => 'replacePlaceholders'
	];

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

		// a custom field method can take over an alias name
		$name        = strtolower($method);
		$fieldMethod = isset($this->object::$methods[$name]) === true
			? $name
			: strtolower($this->object::$aliases[$name] ?? $name);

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
		$data = [...$this->queryData(), ...$data];

		$this->object->value = preg_replace_callback(
			'!(?:{{|{<|{)(.*?)(?:}}|>}|})!',
			function (array $match) use ($data, $fallback) {
				$result   = $this->resolveQuery(trim($match[1]), $data);
				$result ??= $fallback;

				// without a result, keep the original placeholder
				return (string)($result ?? $match[0]);
			},
			$this->object->value ?? ''
		);

		return $this->object;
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
