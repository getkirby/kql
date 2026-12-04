<?php

namespace Kirby\Kql\Interceptors\Cms;

use Kirby\Cms\Blueprint as BlueprintObject;
use Kirby\Cms\Page;
use Kirby\Kql\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Blueprint::class)]
class BlueprintTest extends TestCase
{
	protected function blueprint(): Blueprint
	{
		return new Blueprint(new BlueprintObject([
			'model' => new Page(['slug' => 'test']),
			'name'  => 'test',
			'title' => 'Test',
			'tabs'  => [
				'content' => [
					'columns' => [
						[
							'width'  => '2/3',
							'fields' => [
								'text' => ['type' => 'textarea']
							]
						],
						[
							'width'    => '1/3',
							'sections' => [
								'meta' => [
									'type'   => 'fields',
									'fields' => [
										'date' => ['type' => 'date'],
										'tags' => ['type' => 'tags']
									]
								],
								'gallery' => ['type' => 'files']
							]
						]
					]
				],
				'seo' => [
					'fields' => [
						'description' => ['type' => 'text']
					]
				]
			]
		]));
	}

	public function testFields(): void
	{
		$fields = $this->blueprint()->fields();

		$this->assertSame(['text', 'date', 'tags', 'description'], array_keys($fields));
	}

	public function testSections(): void
	{
		$this->assertSame(
			['content-col-0-fields', 'meta', 'gallery', 'seo-fields'],
			$this->blueprint()->sections()
		);
	}

	public function testTab(): void
	{
		$tab = $this->blueprint()->tab('content');

		$this->assertSame('content', $tab['name']);
		$this->assertSame('Content', $tab['label']);
		$this->assertSame(['content-col-0-fields'], $tab['columns'][0]['sections']);
		$this->assertSame(['meta', 'gallery'], $tab['columns'][1]['sections']);
	}

	public function testTabMissing(): void
	{
		$this->assertNull($this->blueprint()->tab('missing'));
	}

	public function testTabs(): void
	{
		$tabs = $this->blueprint()->tabs();

		$this->assertSame(['content', 'seo'], array_keys($tabs));
		$this->assertSame(['seo-fields'], $tabs['seo']['columns'][0]['sections']);
	}

	public function testToArray(): void
	{
		$result = $this->blueprint()->toArray();

		$this->assertSame('test', $result['name']);
		$this->assertSame('Test', $result['title']);
		$this->assertSame(['content-col-0-fields', 'meta', 'gallery', 'seo-fields'], $result['sections']);
		$this->assertSame(['content', 'seo'], array_keys($result['tabs']));
	}
}
