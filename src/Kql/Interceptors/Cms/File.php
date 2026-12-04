<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\App;
use Kirby\Exception\PermissionException;

class File extends Model
{
	public const CLASS_ALIAS = 'file';

	protected $toArray = [
		'extension',
		'filename',
		'height',
		'id',
		'mime',
		'niceSize',
		'template',
		'type',
		'url',
		'width'
	];

	public function allowedMethods(): array
	{
		return array_merge(
			$this->allowedMethodsForModels(),
			$this->allowedMethodsForParents(),
			$this->allowedMethodsForSiblings(),
			[
				'blur',
				'bw',
				'crop',
				'dataUri',
				'dimensions',
				'exif',
				'extension',
				'filename',
				'files',
				'grayscale',
				'greyscale',
				'height',
				'html',
				'isPortrait',
				'isLandscape',
				'isSquare',
				'mime',
				'name',
				'niceSize',
				'orientation',
				'permalink',
				'previewUrl',
				'ratio',
				'resize',
				'size',
				'srcset',
				'template',
				'templateSiblings',
				'thumb',
				'type',
				'url',
				'width'
			]
		);
	}

	protected function blur(...$args)
	{
		if ($args !== []) {
			$this->ensureCustomThumbs('blur');
		}

		return $this->object->blur(...$args);
	}

	protected function crop(...$args)
	{
		$this->ensureCustomThumbs('crop');
		return $this->object->crop(...$args);
	}

	protected function dimensions(): array
	{
		return $this->object->dimensions()->toArray();
	}

	/**
	 * Every size and effect writes a thumb job that its
	 * URL then renders, so a query may only use the presets
	 * of the `thumbs.presets` and `thumbs.srcsets` options,
	 * unless the `kql.thumbs` option allows custom thumbs
	 */
	protected function ensureCustomThumbs(string $method): void
	{
		if (App::instance()->option('kql.thumbs', false) === true) {
			return;
		}

		throw new PermissionException(
			message: 'The method "' . $this->object::class . '::' . $method . '()" only takes the name of a preset in the API context'
		);
	}

	protected function exif(): array
	{
		return $this->object->exif()->toArray();
	}

	protected function resize(...$args)
	{
		$this->ensureCustomThumbs('resize');
		return $this->object->resize(...$args);
	}

	protected function srcset($sizes = null)
	{
		if (is_array($sizes) === true) {
			$this->ensureCustomThumbs('srcset');
			$sizes = array_map($this->thumbOptions(...), $sizes);
		}

		return $this->object->srcset($sizes);
	}

	protected function thumb($options = null)
	{
		if (is_array($options) === true) {
			$this->ensureCustomThumbs('thumb');
		}

		return $this->object->thumb($this->thumbOptions($options));
	}

	/**
	 * Keeps the options that describe the image; Kirby
	 * hands every other option on to the thumb driver,
	 * e.g. the path to the binary of ImageMagick
	 */
	protected function thumbOptions($options)
	{
		if (is_array($options) === false) {
			return $options;
		}

		return array_intersect_key($options, array_flip([
			'autoOrient',
			'blur',
			'bw',
			'crop',
			'format',
			'grayscale',
			'greyscale',
			'height',
			'interlace',
			'quality',
			'scaleHeight',
			'scaleWidth',
			'sharpen',
			'width'
		]));
	}
}
