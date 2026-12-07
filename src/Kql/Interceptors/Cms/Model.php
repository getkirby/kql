<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\App;
use Kirby\Content\Version as VersionObject;
use Kirby\Exception\PermissionException;
use Kirby\Kql\Interceptor;

class Model extends Interceptor
{
	public const CLASS_ALIAS = 'model';

	public function __call($method, array $args = [])
	{
		if ($this->isAllowedMethod($method) === true) {
			return $this->callMethod($method, $args);
		}

		if (
			method_exists($this->object, $method) === false &&
			$this->isAllowedMethod('content') === true
		) {
			return $this->object->content()->get($method);
		}

		$this->forbiddenMethod($method);
	}

	protected function allowedMethodsForChildren()
	{
		return [
			'children',
			'childrenAndDrafts',
			'draft',
			'drafts',
			'find',
			'findPageOrDraft',
			'grandChildren',
			'hasChildren',
			'hasDrafts',
			'hasListedChildren',
			'hasUnlistedChildren',
			'index',
			'search',
		];
	}

	protected function allowedMethodsForFiles()
	{
		return [
			'audio',
			'code',
			'documents',
			'file',
			'files',
			'hasAudio',
			'hasCode',
			'hasDocuments',
			'hasFiles',
			'hasImages',
			'hasVideos',
			'image',
			'images',
			'videos'
		];
	}

	protected function allowedMethodsForModels()
	{
		return [
			'apiUrl',
			'blueprint',
			'content',
			'exists',
			'id',
			'mediaUrl',
			'modified',
			'permissions',
			'panel',
			'uuid',
			'version'
		];
	}

	protected function allowedMethodsForSiblings()
	{
		return [
			'indexOf',
			'next',
			'nextAll',
			'prev',
			'prevAll',
			'siblings',
			'hasNext',
			'hasPrev',
			'isFirst',
			'isLast',
			'isNth'
		];
	}

	protected function allowedMethodsForParents()
	{
		return [
			'parent',
			'parentId',
			'site',
		];
	}

	/**
	 * Kirby calls any other date handler as a function
	 */
	protected function modified(...$args)
	{
		$handler = $args[1] ?? null;

		if ($handler !== null && in_array($handler, ['date', 'intl', 'strftime'], true) === false) {
			throw new PermissionException('The date handler is not allowed in the API context');
		}

		return $this->object->modified(...$args);
	}

	/**
	 * Returns the permissions as array, as the
	 * permissions object has no interceptor
	 */
	protected function permissions(): array
	{
		return $this->object->permissions()->toArray();
	}

	/**
	 * Kirby searches the index of the model and reads the
	 * searched values from the pages themselves, past
	 * the allow and block lists
	 */
	protected function search(...$args)
	{
		static::ensureSearchable($this->object->index());
		return $this->object->search(...$args);
	}

	protected function uuid(): string|null
	{
		return $this->object->uuid()?->toString();
	}

	protected function version($versionId = null)
	{
		// a version holds the content
		if ($this->isAllowedMethod('content') === false) {
			$this->forbiddenMethod('version');
		}

		// Kirby 3 and 4 return the content field of that name
		$version = $this->object->version($versionId);

		// without authentication, queries reach all content
		if (
			$version instanceof VersionObject &&
			$version->id()->is('changes') === true &&
			App::instance()->user() === null &&
			App::instance()->option('kql.auth') !== false
		) {
			throw new PermissionException('The changes version is not allowed in the API context without a user');
		}

		return $version;
	}
}
