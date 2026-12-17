<?php

/**
 * Tests for the smart component redirects and preview page.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\ComponentEndpoints;
use Pantheon\ContentPublisher\SmartComponents;
use WP_REST_Request;
use WP_UnitTestCase;

class ComponentEndpointsTest extends WP_UnitTestCase
{
	private ComponentEndpoints $endpoints;

	public function setUp(): void
	{
		parent::setUp();
		$this->endpoints = new ComponentEndpoints(new SmartComponents());
	}

	private function previewRequest(string $componentId, ?string $attrs = null): WP_REST_Request
	{
		$route = '/' . CPUB_API_NAMESPACE . '/api/pantheoncloud/component/' . $componentId;
		$request = new WP_REST_Request('GET', $route);
		$request->set_param('component_id', $componentId);
		if ($attrs !== null) {
			$request->set_param('attrs', $attrs);
		}

		return $request;
	}

	public function testSchemaPathRedirectsToRestRoute(): void
	{
		$this->assertSame(
			rest_url(CPUB_API_NAMESPACE . '/api/pantheoncloud/component_schema'),
			$this->endpoints->resolveRedirectUrl('api/pantheoncloud/component_schema', 'ignored=1')
		);
	}

	public function testComponentPathRedirectKeepsQueryString(): void
	{
		$this->assertSame(
			rest_url(CPUB_API_NAMESPACE . '/api/pantheoncloud/component/media_embed') . '?attrs=abc',
			$this->endpoints->resolveRedirectUrl('api/pantheoncloud/component/media_embed', 'attrs=abc')
		);
	}

	public function testOtherPathsDoNotRedirect(): void
	{
		$this->assertNull($this->endpoints->resolveRedirectUrl('hello-world', ''));
	}

	public function testPreviewRendersComponentFromBase64Attrs(): void
	{
		$attrs = base64_encode((string) wp_json_encode(['url' => 'https://example.com/video']));

		$html = $this->endpoints->renderComponentPreview($this->previewRequest('media_embed', $attrs));

		$this->assertStringStartsWith('<!DOCTYPE html>', $html);
		$this->assertStringContainsString('<iframe src="https://example.com/video"', $html);
	}

	public function testPreviewWithInvalidAttrsRendersEmptyBody(): void
	{
		$html = $this->endpoints->renderComponentPreview($this->previewRequest('media_embed', '%%%'));

		$this->assertStringContainsString('<body></body>', $html);
	}

	public function testPreviewOfUnknownComponentRendersEmptyBody(): void
	{
		$html = $this->endpoints->renderComponentPreview($this->previewRequest('nope'));

		$this->assertStringContainsString('<body></body>', $html);
	}
}
