<?php

/**
 * Tests for the pcc/v1 REST routes, dispatched through the REST server as an administrator.
 */

namespace Pantheon\ContentPublisher\Tests;

use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

class RestRoutesTest extends WP_UnitTestCase
{
	use FakeHttp;

	public function setUp(): void
	{
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();

		wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
	}

	public function tearDown(): void
	{
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	private function dispatch(string $method, string $route, array $params = [], array $headers = []): WP_REST_Response
	{
		$request = new WP_REST_Request($method, '/' . CPUB_API_NAMESPACE . $route);
		foreach ($params as $key => $value) {
			$request->set_param($key, $value);
		}
		foreach ($headers as $key => $value) {
			$request->set_header($key, $value);
		}

		return rest_get_server()->dispatch($request);
	}

	private function configurePcc(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'api-key');
		update_option(CPUB_ENCODED_SITE_URL_OPTION_KEY, 'encoded');
	}

	private function connectedPost(string $documentId, string $status = 'publish'): int
	{
		$postId = self::factory()->post->create(['post_status' => $status]);
		update_post_meta($postId, CPUB_CONTENT_META_KEY, $documentId);

		return $postId;
	}

	// Routes

	public function testAllRoutesAreRegistered(): void
	{
		$routes = rest_get_server()->get_routes();
		$expected = [
			'/oauth/access-token' => ['POST'],
			'/collection' => ['POST', 'PUT'],
			'/site' => ['POST'],
			'/api-key' => ['POST'],
			'/collection/connect' => ['POST'],
			'/webhook' => ['POST', 'PUT'],
			'/disconnect' => ['DELETE'],
			'/webhook-notice' => ['PUT'],
			'/api/pantheoncloud/status' => ['GET'],
			'/acf-mappings' => ['GET', 'PUT'],
			'/acf-fields' => ['GET'],
			'/post-types' => ['GET'],
		];

		foreach ($expected as $route => $methods) {
			$key = '/' . CPUB_API_NAMESPACE . $route;
			$this->assertArrayHasKey($key, $routes, $route);
			$registered = array_merge(...array_map(static fn($h) => array_keys($h['methods']), $routes[$key]));
			foreach ($methods as $method) {
				$this->assertContains($method, $registered, "$method $route");
			}
		}
	}

	public function testStatusReportsSmartComponents(): void
	{
		$this->configurePcc();

		$data = $this->dispatch('GET', '/api/pantheoncloud/status')->get_data();

		$this->assertSame('site-1', $data['siteId']);
		$this->assertTrue($data['smartComponents']);
		$this->assertGreaterThanOrEqual(1, $data['smartComponentsCount']);
	}

	// Webhook

	public function testWebhookWithWrongSecretIsRejected(): void
	{
		$this->configurePcc();
		update_option(CPUB_WEBHOOK_SECRET_OPTION_KEY, 'secret');
		$postId = $this->connectedPost('doc-1');

		$response = $this->dispatch(
			'POST',
			'/webhook',
			['event' => 'article.unpublish', 'payload' => ['articleId' => 'doc-1']],
			['x-pcc-webhook-secret' => 'wrong']
		);

		$this->assertSame(401, $response->get_status());
		$this->assertSame('publish', get_post_status($postId));
	}

	public function testWebhookWithRightSecretIsAccepted(): void
	{
		$this->configurePcc();
		update_option(CPUB_WEBHOOK_SECRET_OPTION_KEY, 'secret');
		$postId = $this->connectedPost('doc-1');

		$this->dispatch(
			'POST',
			'/webhook',
			['event' => 'article.unpublish', 'payload' => ['articleId' => 'doc-1']],
			['x-pcc-webhook-secret' => 'secret']
		);

		$this->assertSame('draft', get_post_status($postId));
	}

	public function testWebhookWithoutConfiguredSecretIsAccepted(): void
	{
		$this->configurePcc();
		$postId = $this->connectedPost('doc-1');

		$this->dispatch('POST', '/webhook', ['event' => 'article.unpublish', 'payload' => ['articleId' => 'doc-1']]);

		$this->assertSame('draft', get_post_status($postId));
	}

	public function testWebhookWhenSiteNotConfiguredFails(): void
	{
		$response = $this->dispatch('POST', '/webhook', ['event' => 'article.unpublish', 'payload' => ['articleId' => 'doc-1']]);

		$this->assertSame(500, $response->get_status());
	}

	/**
	 * @dataProvider invalidPayloads
	 */
	public function testWebhookWithInvalidPayloadFails($payload): void
	{
		$this->configurePcc();

		$response = $this->dispatch('POST', '/webhook', ['event' => 'article.publish', 'payload' => $payload]);

		$this->assertSame(400, $response->get_status());
	}

	public static function invalidPayloads(): array
	{
		return [
			'missing' => [null],
			'not an array' => ['doc-1'],
			'no article id' => [['other' => 'x']],
			'empty article id' => [['articleId' => '']],
		];
	}

	public function testWebhookUnsupportedEventIsAcknowledged(): void
	{
		$this->configurePcc();
		$postId = $this->connectedPost('doc-1');

		$response = $this->dispatch('POST', '/webhook', ['event' => 'article.update', 'payload' => ['articleId' => 'doc-1']]);

		$this->assertSame(200, $response->get_status());
		$this->assertStringContainsString('unsupported', $response->get_data());
		$this->assertSame('publish', get_post_status($postId));
	}

	// Access token

	public function testEmptyAccessTokenIsRejected(): void
	{
		$response = $this->dispatch('POST', '/oauth/access-token', ['access_token' => '']);

		$this->assertSame(400, $response->get_status());
	}

	public function testAccessTokenRejectedByPccIsNotSaved(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, '{}'));

		$response = $this->dispatch('POST', '/oauth/access-token', ['access_token' => 'bad']);

		$this->assertSame(400, $response->get_status());
		$this->assertFalse(get_option(CPUB_ACCESS_TOKEN_OPTION_KEY));
	}

	public function testValidAccessTokenIsSaved(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, '{"id":"default-site"}'));

		$response = $this->dispatch('POST', '/oauth/access-token', ['access_token' => 'good']);

		$this->assertSame(200, $response->get_status());
		$this->assertSame('good', get_option(CPUB_ACCESS_TOKEN_OPTION_KEY));
	}

	// Site, API key and webhook registration

	public function testCreateSiteNeedsManagementToken(): void
	{
		$this->assertSame(401, $this->dispatch('POST', '/site')->get_status());
	}

	public function testCreateSiteSavesSiteIdAndEncodedUrl(): void
	{
		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, 'token');
		$this->fakeHttp(static fn() => self::httpResponse(200, (string) wp_json_encode([['id' => 'mine', 'url' => site_url()]])));

		$response = $this->dispatch('POST', '/site');

		$this->assertSame(200, $response->get_status());
		$this->assertSame('mine', get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertSame(md5(wp_parse_url(site_url())['host']), get_option(CPUB_ENCODED_SITE_URL_OPTION_KEY));
	}

	public function testCreateSitePassesPccErrorThrough(): void
	{
		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, 'token');
		$this->fakeHttp(static fn($url, $args) => ($args['method'] ?? 'GET') === 'POST'
			? self::httpResponse(200, '{"code":409,"message":"Site exists"}')
			: self::httpResponse(200, '[]'));

		$response = $this->dispatch('POST', '/site');

		$this->assertSame(409, $response->get_status());
		$this->assertSame('Site exists', $response->get_data());
	}

	public function testCreateApiKeyNeedsSite(): void
	{
		$this->assertSame(400, $this->dispatch('POST', '/api-key')->get_status());
	}

	public function testCreateApiKeySavesKey(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, 'token');
		$this->fakeHttp(static fn() => self::httpResponse(200, '{"apiKey":"key-1"}'));

		$this->assertSame(200, $this->dispatch('POST', '/api-key')->get_status());
		$this->assertSame('key-1', get_option(CPUB_API_KEY_OPTION_KEY));
	}

	public function testRegisterWebhookNeedsTokenAndSite(): void
	{
		$this->assertSame(400, $this->dispatch('PUT', '/webhook')->get_status());

		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, 'token');
		$this->assertSame(400, $this->dispatch('PUT', '/webhook')->get_status());
	}

	public function testRegisterWebhookSucceedsOn204(): void
	{
		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, 'token');
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		$this->fakeHttp(static fn() => self::httpResponse(204));

		$this->assertSame(200, $this->dispatch('PUT', '/webhook')->get_status());
		$this->assertNotEmpty(get_option(CPUB_WEBHOOK_SECRET_OPTION_KEY));
	}

	// Collection settings

	public function testCreateCollectionNeedsSiteIdAndPostType(): void
	{
		$this->assertSame(400, $this->dispatch('POST', '/collection', ['post_type' => 'post'])->get_status());
		$this->assertSame(400, $this->dispatch('POST', '/collection', ['site_id' => 'site-1'])->get_status());
	}

	public function testCreateCollectionSavesSettings(): void
	{
		$response = $this->dispatch('POST', '/collection', ['site_id' => 'site-1', 'post_type' => 'page']);

		$this->assertSame(200, $response->get_status());
		$this->assertSame('site-1', get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertSame('page', get_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY));
	}

	public function testUpdateCollectionOnlyWritesFieldsSent(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');

		$this->dispatch('PUT', '/collection', ['post_type' => 'page']);

		$this->assertSame('site-1', get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertSame('page', get_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY));
	}

	public function testConnectCollectionNeedsIdAndToken(): void
	{
		$this->assertSame(400, $this->dispatch('POST', '/collection/connect', ['collection_id' => 'c'])->get_status());
		$this->assertSame(400, $this->dispatch('POST', '/collection/connect', ['access_token' => 't'])->get_status());
	}

	// Disconnect and webhook notice

	public function testDisconnectDeletesSettingsAndResetsNotice(): void
	{
		$this->configurePcc();
		update_option(CPUB_WEBHOOK_NOTICE_DISMISSED_OPTION_KEY, true);
		$postId = $this->connectedPost('doc-1');

		$response = $this->dispatch('DELETE', '/disconnect');

		$this->assertSame(200, $response->get_status());
		$this->assertFalse(get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertFalse((bool) get_option(CPUB_WEBHOOK_NOTICE_DISMISSED_OPTION_KEY));
		$this->assertSame('', get_post_meta($postId, CPUB_CONTENT_META_KEY, true));
	}

	public function testWebhookNoticeStateIsSaved(): void
	{
		$response = $this->dispatch('PUT', '/webhook-notice', ['dismissed' => true]);

		$this->assertSame(['dismissed' => true], $response->get_data());
		$this->assertTrue((bool) get_option(CPUB_WEBHOOK_NOTICE_DISMISSED_OPTION_KEY));
	}

	// ACF and post types

	public function testUpdateAcfMappingsRejectsNonArray(): void
	{
		$this->assertSame(400, $this->dispatch('PUT', '/acf-mappings', ['mappings' => 'nope'])->get_status());
	}

	public function testUpdateAcfMappingsRejectsInvalidMapping(): void
	{
		$response = $this->dispatch('PUT', '/acf-mappings', ['mappings' => [['post_type' => 'post']]]);

		$this->assertSame(400, $response->get_status());
		$this->assertStringContainsString('index 0', $response->get_data()['message']);
	}

	public function testUpdateAcfMappingsSavesAndDefaultsMatchBy(): void
	{
		$mapping = ['post_type' => 'post', 'acf_field' => 'subtitle', 'cpub_field' => 'sub'];

		$data = $this->dispatch('PUT', '/acf-mappings', ['mappings' => [$mapping], 'user_match_by' => 'phone'])->get_data();

		$this->assertSame([$mapping], $data['mappings']);
		$this->assertSame('login', $data['user_match_by']);
	}

	public function testGetAcfMappingsReturnsErrorsOnce(): void
	{
		set_transient('cpub_acf_mapping_errors', ['Something failed'], HOUR_IN_SECONDS);

		$first = $this->dispatch('GET', '/acf-mappings')->get_data();
		$second = $this->dispatch('GET', '/acf-mappings')->get_data();

		$this->assertSame(['Something failed'], $first['errors']);
		$this->assertSame([], $second['errors']);
	}

	public function testPostTypesListsPublicTypes(): void
	{
		$names = array_column($this->dispatch('GET', '/post-types')->get_data(), 'name');

		$this->assertContains('post', $names);
		$this->assertNotContains('attachment', $names);
	}
}
