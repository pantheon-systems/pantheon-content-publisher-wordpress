<?php

/**
 * Sync flows that call the PCC API, answered by FakePccClient.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSyncManager;
use PccPhpSdk\api\Query\Enums\PublishingLevel;
use RuntimeException;
use WP_REST_Request;
use WP_REST_Response;

class PccApiSyncTest extends PccTestCase
{
	public function setUp(): void
	{
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();

		// Admin, so kses keeps the Media Embed iframe (see SettingsHooksTest for the logged-out case).
		wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');
	}

	public function tearDown(): void
	{
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	private function configurePcc(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'api-key');
		update_option(CPUB_ENCODED_SITE_URL_OPTION_KEY, 'encoded');
	}

	private function dispatch(string $method, string $route, array $params = []): WP_REST_Response
	{
		$request = new WP_REST_Request($method, '/' . CPUB_API_NAMESPACE . $route);
		foreach ($params as $key => $value) {
			$request->set_param($key, $value);
		}

		return rest_get_server()->dispatch($request);
	}

	private static function tree(array $children): string
	{
		return (string) wp_json_encode(['tag' => 'div', 'children' => $children]);
	}

	private static function article(array $overrides = []): array
	{
		return array_merge([
			'id' => 'doc-1',
			'slug' => 'hello-world',
			'title' => 'Hello World',
			'tags' => [],
			'content' => self::tree([['tag' => 'p', 'data' => 'Hello']]),
			'metadata' => [],
		], $overrides);
	}

	// fetchAndStoreDocument()

	public function testFetchAndStoreDocumentCreatesPost(): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$postId = (new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::PRODUCTION);

		$post = get_post($postId);
		$this->assertSame('Hello World', $post->post_title);
		$this->assertSame('publish', $post->post_status);
		$this->assertStringContainsString('<p>Hello</p>', $post->post_content);
		$this->assertSame('doc-1', get_post_meta($postId, CPUB_CONTENT_META_KEY, true));
	}

	public function testFetchAndStoreDocumentSendsLevelAndVersion(): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		(new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::DRAFT, true, null, 'v9');

		$this->assertCount(1, $this->fakeClients);
		$this->assertCount(1, $this->fakeClients[0]->requests);
		$this->assertSame(
			['id' => 'doc-1', 'publishingLevel' => 'DRAFT', 'versionId' => 'v9'],
			$this->fakeClients[0]->requests[0]['variables']
		);
		$this->assertStringContainsString('TREE_PANTHEON_V2', $this->fakeClients[0]->requests[0]['query']);
	}

	public function testFetchAndStoreDocumentUsesGivenClient(): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => self::articleResponse(self::article()));
		$grantClient = (new PccSyncManager())->pccClient('grant-1');

		(new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::REALTIME, true, $grantClient);

		$this->assertCount(1, $this->fakeClients, 'No second client is built when one is given.');
		$this->assertSame('pcc_grant grant-1', $this->fakeClients[0]->config->getSiteToken());
	}

	public function testFetchAndStoreDocumentRendersSmartComponents(): void
	{
		$this->configurePcc();
		$attrs = base64_encode((string) wp_json_encode(['url' => 'https://example.com/video']));
		$this->fakePcc(function (array $body) use ($attrs) {
			if (str_contains($body['query'], 'TREE_PANTHEON_V2')) {
				return self::articleResponse(self::article([
					'content' => self::tree([
						['tag' => 'p', 'data' => 'Intro'],
						['tag' => 'component', 'attrs' => ['id' => 'c1']],
					]),
				]));
			}

			return self::articleResponse([
				'id' => 'doc-1',
				'content' => '<p>Intro</p><pcc-component id="c1" type="MEDIA_EMBED" attrs="' . $attrs . '"></pcc-component>',
			]);
		});

		$postId = (new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::PRODUCTION);

		$this->assertCount(2, $this->fakeClients[0]->requests, 'Raw content is fetched for the component attributes.');
		$this->assertStringNotContainsString('TREE_PANTHEON_V2', $this->fakeClients[0]->requests[1]['query']);
		$content = get_post($postId)->post_content;
		$this->assertStringContainsString('cpub-media-embed', $content);
		$this->assertStringContainsString('example.com/video', $content);
		$this->assertStringNotContainsString('<component', $content);
	}

	public function testFetchAndStoreDocumentWithoutComponentsFetchesOnce(): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		(new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::PRODUCTION);

		$this->assertCount(1, $this->fakeClients[0]->requests);
	}

	public function testFetchAndStoreDocumentUpdatesExistingPost(): void
	{
		$this->configurePcc();
		$postId = self::factory()->post->create(['post_title' => 'Old']);
		update_post_meta($postId, CPUB_CONTENT_META_KEY, 'doc-1');
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$storedId = (new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::PRODUCTION);

		$this->assertSame($postId, $storedId);
		$this->assertSame('Hello World', get_post($postId)->post_title);
	}

	// storeArticles()

	public function testStoreArticlesStoresEveryArticle(): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => (string) wp_json_encode(['data' => ['articles' => [
			self::article(['id' => 'a1', 'slug' => 'one', 'title' => 'One']),
			self::article(['id' => 'a2', 'slug' => 'two', 'title' => 'Two']),
		]]]));

		(new PccSyncManager())->storeArticles();

		$manager = new PccSyncManager();
		$this->assertSame('One', get_post($manager->findExistingConnectedPost('a1'))->post_title);
		$this->assertSame('Two', get_post($manager->findExistingConnectedPost('a2'))->post_title);
	}

	public function testStoreArticlesDoesNothingWithoutPostType(): void
	{
		$this->configurePcc();
		delete_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY);
		$this->fakePcc(fn() => '{}');

		(new PccSyncManager())->storeArticles();

		$this->assertSame([], $this->fakeClients);
	}

	// getSiteData()

	public function testGetSiteDataReturnsSite(): void
	{
		$this->configurePcc();
		$site = ['id' => 'site-1', 'url' => 'https://example.org', 'name' => 'Example'];
		$this->fakePcc(fn() => (string) wp_json_encode(['data' => ['site' => $site]]));

		$this->assertSame($site, (new PccSyncManager())->getSiteData());
		$this->assertSame(['siteId' => 'site-1'], $this->fakeClients[0]->requests[0]['variables']);
	}

	/**
	 * @dataProvider unusableSiteResponses
	 */
	public function testGetSiteDataReturnsNullOnUnusableResponse(array $response): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => (string) wp_json_encode($response));

		$this->assertNull((new PccSyncManager())->getSiteData());
	}

	public static function unusableSiteResponses(): array
	{
		return [
			'graphql error' => [['errors' => [['message' => 'Forbidden']]]],
			'no site' => [['data' => ['site' => null]]],
			'site without id' => [['data' => ['site' => ['id' => '']]]],
		];
	}

	// Webhook article.publish

	public function testWebhookPublishStoresDocument(): void
	{
		$this->configurePcc();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$response = $this->dispatch('POST', '/webhook', [
			'event' => 'article.publish',
			'payload' => ['articleId' => 'doc-1'],
		]);

		$this->assertSame(200, $response->get_status());
		$postId = (new PccSyncManager())->findExistingConnectedPost('doc-1');
		$this->assertSame('Hello World', get_post($postId)->post_title);
		$this->assertSame('PRODUCTION', $this->fakeClients[0]->requests[0]['variables']['publishingLevel']);
	}

	// connectCollection

	public function testConnectCollectionSavesSettings(): void
	{
		update_option(CPUB_WEBHOOK_NOTICE_DISMISSED_OPTION_KEY, true);
		$this->fakePcc(fn() => (string) wp_json_encode(['data' => ['site' => ['id' => 'col-1']]]));

		$response = $this->dispatch('POST', '/collection/connect', [
			'collection_id' => 'col-1',
			'access_token' => 'token-1',
		]);

		$this->assertSame(200, $response->get_status());
		$this->assertSame('col-1', get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertSame('token-1', get_option(CPUB_API_KEY_OPTION_KEY));
		$this->assertSame(md5(wp_parse_url(site_url())['host']), get_option(CPUB_ENCODED_SITE_URL_OPTION_KEY));
		$this->assertFalse((bool) get_option(CPUB_WEBHOOK_NOTICE_DISMISSED_OPTION_KEY));
		$this->assertSame('col-1', $this->fakeClients[0]->config->getSiteId());
		$this->assertSame('token-1', $this->fakeClients[0]->config->getSiteToken());
	}

	/**
	 * @dataProvider failedConnections
	 */
	public function testConnectCollectionFailureSavesNothing(callable $responder, int $status): void
	{
		$this->fakePcc($responder);

		$response = $this->dispatch('POST', '/collection/connect', [
			'collection_id' => 'col-1',
			'access_token' => 'token-1',
		]);

		$this->assertSame($status, $response->get_status());
		$this->assertFalse(get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertFalse(get_option(CPUB_API_KEY_OPTION_KEY));
	}

	public static function failedConnections(): array
	{
		return [
			'api call throws' => [static fn() => throw new RuntimeException('timeout'), 400],
			'invalid json' => [static fn() => 'not json', 500],
			'graphql error' => [static fn() => (string) wp_json_encode(['errors' => [['message' => 'Bad token']]]), 400],
			'collection not found' => [static fn() => (string) wp_json_encode(['data' => ['site' => null]]), 400],
		];
	}
}
