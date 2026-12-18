<?php

/**
 * Tests for small gaps: Media Embed escaping, allowed tags, ACF errors, plugin boot, component routes.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\AcfFieldMapper;
use Pantheon\ContentPublisher\Components\MediaEmbed;
use Pantheon\ContentPublisher\Interfaces\SmartComponentInterface;
use Pantheon\ContentPublisher\PccSyncManager;
use Pantheon\ContentPublisher\Plugin;
use Pantheon\ContentPublisher\SmartComponents;
use WP_UnitTestCase;

class SmallGapsTest extends WP_UnitTestCase
{
	public function testMediaEmbedNeverOutputsJavascriptUrl(): void
	{
		$html = (new MediaEmbed())->render(['url' => 'javascript://x%0Aalert(1)']);

		$this->assertStringNotContainsString('javascript:', $html);
	}

	public function testMediaEmbedEscapesDimensions(): void
	{
		$html = (new MediaEmbed())->render([
			'url' => 'https://example.com/custom-video',
			'width' => '100%" onload="alert(1)',
			'height' => '400px;" onerror="x',
		]);

		$this->assertStringNotContainsString('" onload="', $html);
		$this->assertStringNotContainsString('" onerror="', $html);
	}

	public function testMediaEmbedOembedUsesFullWidthAndAuthorHeight(): void
	{
		add_filter('pre_oembed_result', static fn() => '<iframe src="https://www.youtube.com/embed/x" width="560" height="315"></iframe>');

		$html = (new MediaEmbed())->render(['url' => 'https://www.youtube.com/watch?v=x', 'height' => '500px']);

		$this->assertStringContainsString('width="100%"', $html);
		$this->assertStringContainsString('height="500px"', $html);
	}

	public function testAllowedTagsMergeAttributesAcrossComponents(): void
	{
		$extra = new class implements SmartComponentInterface {
			public function type(): string
			{
				return 'EXTRA';
			}

			public function schema(): array
			{
				return [];
			}

			public function allowedHtmlTags(): array
			{
				return ['iframe' => ['sandbox' => true]];
			}

			public function render(array $attrs): string
			{
				return '';
			}
		};
		$registry = new SmartComponents();
		$registry->register($extra);

		$iframe = $registry->getAllowedHtmlTags()['iframe'];

		$this->assertTrue($iframe['src']);
		$this->assertTrue($iframe['sandbox']);
	}

	public function testAcfErrorsAccumulateAcrossSyncs(): void
	{
		update_option(CPUB_ACF_FIELD_MAPPINGS_OPTION_KEY, [
			['post_type' => 'post', 'acf_field' => 'subtitle', 'cpub_field' => 'missing'],
		]);
		$mapper = new AcfFieldMapper();
		$first = self::factory()->post->create();
		$second = self::factory()->post->create();

		$mapper->applyMappings($first, 'post', []);
		$mapper->applyMappings($second, 'post', []);

		$this->assertCount(2, $mapper->consumeErrors());
	}

	public function testPluginIsASingletonAndHooksThumbnailCron(): void
	{
		$this->assertSame(Plugin::getInstance(), Plugin::getInstance());
		$this->assertNotFalse(has_action('cpub_generate_thumbnails', [PccSyncManager::class, 'generateThumbnailsAsync']));
	}

	public function testComponentRoutesArePublic(): void
	{
		global $wp_rest_server;
		$wp_rest_server = null;
		$routes = rest_get_server()->get_routes();

		foreach (['/api/pantheoncloud/component_schema', '/api/pantheoncloud/component/(?P<component_id>[a-zA-Z0-9_-]+)'] as $route) {
			$handler = $routes['/' . CPUB_API_NAMESPACE . $route][0];
			$this->assertSame('__return_true', $handler['permission_callback'], $route);
		}
		$wp_rest_server = null;
	}

	public function testComponentSchemaListsMediaEmbedWithCorsHeaders(): void
	{
		global $wp_rest_server;
		$wp_rest_server = null;

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request('GET', '/' . CPUB_API_NAMESPACE . '/api/pantheoncloud/component_schema')
		);

		$this->assertArrayHasKey('MEDIA_EMBED', $response->get_data());
		$this->assertSame('*', $response->get_headers()['Access-Control-Allow-Origin']);
		$wp_rest_server = null;
	}
}
