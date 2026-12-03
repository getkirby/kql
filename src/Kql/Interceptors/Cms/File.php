<?php

namespace Kirby\Kql\Interceptors\Cms;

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

	protected function dimensions(): array
	{
		return $this->object->dimensions()->toArray();
	}

	protected function exif(): array
	{
		return $this->object->exif()->toArray();
	}

	protected function srcset($sizes = null)
	{
		if (is_array($sizes) === true) {
			$sizes = array_map($this->thumbOptions(...), $sizes);
		}

		return $this->object->srcset($sizes);
	}

	protected function thumb($options = null)
	{
		return $this->object->thumb($this->thumbOptions($options));
	}

	/**
	 * Keeps the options that describe the image; Kirby
	 * hands every other option on to the thumb driver,
	 * e.g. the path to the binary of ImageMagick
	 */
	private function thumbOptions($options)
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
