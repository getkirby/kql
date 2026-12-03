<?php

namespace Kirby\Kql\Interceptors\Cms;

class User extends Model
{
	public const CLASS_ALIAS = 'user';

	protected $toArray = [
		'id',
		'name',
		'role',
		'username'
	];

	public function allowedMethods(): array
	{
		return array_merge(
			$this->allowedMethodsForFiles(),
			$this->allowedMethodsForModels(),
			$this->allowedMethodsForSiblings(),
			[
				'avatar',
				'email',
				'isAdmin',
				'language',
				'name',
				'role',
				'username',
			]
		);
	}

	/**
	 * Kirby returns the name or else the email
	 * of the user, past the allow and block lists
	 */
	protected function username()
	{
		$name = $this->isAllowedMethod('name') === true ? $this->object->name() : null;

		if ($name?->isNotEmpty() === true) {
			return $name->value();
		}

		return $this->isAllowedMethod('email') === true ? $this->object->email() : null;
	}
}
