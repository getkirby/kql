<?php

namespace Kirby\Kql\Interceptors\Content;

use Kirby\Cms\HasMethods;
use Kirby\Content\FieldMethods;
use Kirby\Kql\Interceptor;
use ReflectionClass;
use ReflectionMethod;

class Field extends Interceptor
{
	/**
	 * Core field methods that must not be
	 * called in the API context
	 */
	public const BLOCKED_FIELD_METHODS = [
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

	protected static array|null $fieldMethods = null;

	public function __call($method, array $args = [])
	{
		// the block list from the config also covers
		// core field methods and custom field methods
		if ($this->isBlockedMethod($method) === true) {
			$this->forbiddenMethod($method);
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

			if (
				$method->isStatic() === true ||
				str_starts_with($name, '__') === true ||
				in_array($name, $helpers, true) === true ||
				in_array($name, static::BLOCKED_FIELD_METHODS, true) === true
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

	public function toResponse()
	{
		return $this->object->toString();
	}
}
