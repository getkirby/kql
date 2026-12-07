<?php

namespace Kirby\Kql\Interceptors\Cms;

use Closure;
use Kirby\Cms\Collection as CollectionObject;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Interceptor;
use Kirby\Toolkit\Collection as BaseCollection;
use Kirby\Toolkit\Str;

class Collection extends Interceptor
{
	public const CLASS_ALIAS = 'collection';

	public function allowedMethods(): array
	{
		return [
			'chunk',
			'count',
			'filterBy',
			'find',
			'findBy',
			'findByKey',
			'first',
			'flip',
			'groupBy',
			'has',
			'isEmpty',
			'isEven',
			'isNotEmpty',
			'isOdd',
			'keys',
			'last',
			'limit',
			'not',
			'nth',
			'offset',
			'pagination',
			'pluck',
			'shuffle',
			'slice',
			'sortBy',
			'without',
		];
	}

	/**
	 * Kirby calls an array that names a method with the items
	 */
	protected function checkAttribute($attribute)
	{
		if (is_string($attribute) === false) {
			throw new PermissionException('The attribute must be a string in the API context');
		}
	}

	/**
	 * Kirby's method behind `filterBy()`, in case the
	 * allow list from the config lists it, with the
	 * same checks as `filterBy()`
	 */
	protected function filter($attribute, ...$args)
	{
		return $this->filterBy($attribute, ...$args);
	}

	protected function filterBy($attribute, ...$args)
	{
		// Kirby applies an array of filters one after the other
		if (is_array($attribute) === true) {
			$collection = $this->object;

			foreach ($attribute as $filter) {
				// string keys would name the arguments of the filter
				if (is_array($filter) === false || array_is_list($filter) === false) {
					throw new PermissionException('Each filter must be a list of arguments in the API context');
				}

				$collection = (new static($collection))->filterBy(...$filter);
			}

			return $collection;
		}

		// the query runner intercepts whatever
		// a closure from the query does with an item
		if ($attribute instanceof Closure) {
			return $this->object->filterBy($attribute, ...$args);
		}

		$this->checkAttribute($attribute);

		// Kirby applies the filter to the intercepted attribute
		return $this->object->filter(function ($item) use ($attribute, $args) {
			$values = [$attribute => $this->itemAttribute($item, $attribute)];

			return (new BaseCollection(['item' => $values]))->filterBy($attribute, ...$args)->count() === 1;
		});
	}

	protected function findBy($attribute, $value)
	{
		$this->checkAttribute($attribute);

		foreach ($this->object as $item) {
			if ($this->itemAttribute($item, $attribute) == $value) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Kirby's method behind `groupBy()`, in case the
	 * allow list from the config lists it, with the
	 * same checks as `groupBy()`
	 */
	protected function group($attribute, $caseInsensitive = true)
	{
		return $this->groupBy($attribute, $caseInsensitive);
	}

	protected function groupBy($attribute, $caseInsensitive = true)
	{
		if ($attribute instanceof Closure) {
			return $this->object->groupBy($attribute, $caseInsensitive);
		}

		$this->checkAttribute($attribute);

		// as in `Kirby\Cms\Collection::group()`
		$class  = $this->object::class;
		$groups = [];

		foreach ($this->object as $key => $item) {
			$value = $this->itemAttribute($item, $attribute);

			if ($value === null || $value === false || $value === []) {
				throw new InvalidArgumentException('Invalid grouping value for key: ' . $key);
			}

			$value = (string)$value;

			if ((bool)$caseInsensitive === true) {
				$value = Str::lower($value);
			}

			if (isset($groups[$value]) === false) {
				$groups[$value] = new $class([$key => $item]);
			} else {
				$groups[$value]->set($key, $item);
			}
		}

		return (new CollectionObject([], $this->object->parent()))->data($groups);
	}

	/**
	 * Reads an attribute like a query would; Kirby reads it
	 * from the item itself, past the allow and block lists
	 * and the permissions of the current user
	 */
	protected function itemAttribute($item, $attribute)
	{
		$interceptor = is_object($item) === true ? Interceptor::replace($item) : null;

		// arrays and objects of allowed classes have no interceptor
		if ($interceptor instanceof Interceptor === false) {
			return Interceptor::visible($this->object->getAttribute($item, $attribute));
		}

		return Interceptor::visible($interceptor->__call($attribute, []));
	}

	protected function pluck($attribute, ...$args)
	{
		$this->checkAttribute($attribute);

		$values = $this->object->toArray(
			fn ($item) => [$attribute => $this->itemAttribute($item, $attribute)]
		);

		return (new BaseCollection($values))->pluck($attribute, ...$args);
	}

	/**
	 * Kirby reads the searched values from the items
	 * themselves, past the allow and block lists
	 */
	protected function search(...$args)
	{
		static::ensureSearchable($this->object);
		return $this->object->search(...$args);
	}

	/**
	 * Kirby's method behind `sortBy()`, in case the
	 * allow list from the config lists it, with the
	 * same checks as `sortBy()`
	 */
	protected function sort(...$args)
	{
		return $this->sortBy(...$args);
	}

	protected function sortBy(...$args)
	{
		foreach ($args as $index => $arg) {
			// integers are sorting flags
			if (
				is_int($arg) === true ||
				$arg instanceof Closure ||
				(is_string($arg) === true && in_array(strtolower($arg), ['asc', 'desc'], true) === true)
			) {
				continue;
			}

			$this->checkAttribute($arg);
			$args[$index] = fn ($item) => $this->itemAttribute($item, $arg);
		}

		return $this->object->sortBy(...$args);
	}

	public function toArray(): array
	{
		return $this->object->keys();
	}
}
