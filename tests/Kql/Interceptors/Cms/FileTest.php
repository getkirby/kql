<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\File as FileObject;
use Kirby\Cms\Page;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(File::class)]
class FileTest extends TestCase
{
	public const TMP = __DIR__ . '/tmp';

	public function setUp(): void
	{
		parent::setUp();

		Dir::make(static::TMP . '/content/test');

		$image = imagecreatetruecolor(4, 2);
		imagepng($image, static::TMP . '/content/test/image.png');

		$this->app = $this->app->clone([
			'options' => [
				'thumbs' => [
					'presets' => ['small' => ['width' => 2]],
					'srcsets' => ['small' => [1, 2]]
				]
			],
			'roots' => [
				'index' => static::TMP
			]
		]);
	}

	public function tearDown(): void
	{
		Dir::remove(static::TMP);
	}

	/**
	 * Allows thumbs with sizes and effects from the query
	 */
	protected function allowCustomThumbs(): void
	{
		$this->app = $this->app->clone([
			'options' => ['kql' => ['thumbs' => true]]
		]);
	}

	protected function file(): File
	{
		return new File(new FileObject([
			'filename' => 'image.png',
			'parent'   => new Page(['slug' => 'test'])
		]));
	}

	public function testBlurWithoutPixels(): void
	{
		// a single thumb, like a preset
		$this->assertSame(['blur' => true], $this->file()->blur()->modifications());
	}

	public static function customThumbProvider(): array
	{
		return [
			['blur', [5]],
			['crop', [2]],
			['resize', [2]],
			['srcset', [[1, 2]]],
			['thumb', [['width' => 2]]],
		];
	}

	#[DataProvider('customThumbProvider')]
	public function testCustomThumb(string $method, array $args): void
	{
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('The method "Kirby\Cms\File::' . $method . '()" only takes the name of a preset in the API context');

		$this->file()->$method(...$args);
	}

	#[DataProvider('customThumbProvider')]
	public function testCustomThumbWithOption(string $method, array $args): void
	{
		$this->allowCustomThumbs();

		$this->assertNotEmpty($this->file()->$method(...$args));
	}

	public function testDimensions(): void
	{
		$this->assertSame([
			'width'       => 4,
			'height'      => 2,
			'ratio'       => 2.0,
			'orientation' => 'landscape',
		], $this->file()->dimensions());
	}

	public function testExif(): void
	{
		$this->assertIsArray($this->file()->exif());
	}

	public function testSrcsetDropsBinOption(): void
	{
		$this->allowCustomThumbs();
		$this->file()->srcset(['1x' => ['width' => 2, 'bin' => 'convert']]);

		$jobs = glob(static::TMP . '/media/pages/test/*/.jobs/*.json');

		$this->assertSame(
			['width' => 2, 'filename' => 'image.png'],
			json_decode(file_get_contents($jobs[0]), true)
		);
	}

	public function testSrcsetWithPreset(): void
	{
		$srcset = $this->file()->srcset('small');

		$this->assertStringContainsString(' 1w', $srcset);
		$this->assertStringContainsString(' 2w', $srcset);
	}

	public function testThumbDropsBinOption(): void
	{
		$this->allowCustomThumbs();

		$thumb = $this->file()->thumb(['width' => 2, 'interlace' => true, 'bin' => 'convert']);

		$this->assertSame(['width' => 2, 'interlace' => true], $thumb->modifications());
	}

	public function testThumbWithPreset(): void
	{
		$this->assertSame(['width' => 2], $this->file()->thumb('small')->modifications());
	}

	public function testToArray(): void
	{
		$result = $this->file()->toArray();

		$this->assertSame('png', $result['extension']);
		$this->assertSame('image.png', $result['filename']);
		$this->assertSame(2, $result['height']);
		$this->assertSame('test/image.png', $result['id']);
		$this->assertSame('image/png', $result['mime']);
		$this->assertSame('image', $result['type']);
		$this->assertSame(4, $result['width']);
	}
}
