<?php

/**
 * Publish and preview flows in Settings that call the PCC API, answered by FakePccClient.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSyncManager;
use Pantheon\ContentPublisher\PreviewRequest;
use Pantheon\ContentPublisher\PreviewSigner;
use Pantheon\ContentPublisher\Settings;
use Pantheon\ContentPublisher\SmartComponents;
use RuntimeException;
use WP_Query;

class PreviewFlowsTest extends PccTestCase
{
	private const ENDPOINT = 'api/pantheoncloud/document/';

	private Settings $settings;
	private array $savedGet;
	private $savedMainQuery;

	public function setUp(): void
	{
		parent::setUp();
		$this->savedGet = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->savedMainQuery = $GLOBALS['wp_the_query'] ?? null;
		wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'api-key');
		update_option(CPUB_ENCODED_SITE_URL_OPTION_KEY, 'encoded');
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');
		$this->settings = new Settings(new SmartComponents());
	}

	public function tearDown(): void
	{
		$_GET = $this->savedGet;
		$GLOBALS['wp_the_query'] = $this->savedMainQuery;
		remove_filter('comments_open', '__return_false');
		remove_filter('pings_open', '__return_false');
		parent::tearDown();
	}

	private static function article(array $overrides = []): array
	{
		return array_merge([
			'id' => 'doc-1',
			'slug' => 'hello-world',
			'title' => 'Live Title',
			'tags' => [],
			'content' => (string) wp_json_encode(['tag' => 'p', 'data' => 'Live body']),
			'metadata' => [],
		], $overrides);
	}

	private function connectedPost(string $status = 'draft'): int
	{
		$postId = self::factory()->post->create([
			'post_status' => $status,
			'post_title' => 'Stored Title',
			'post_content' => 'Stored body',
		]);
		update_post_meta($postId, CPUB_CONTENT_META_KEY, 'doc-1');

		return $postId;
	}

	/**
	 * Put a signed preview query for doc-1 in $_GET.
	 */
	private function signedPreviewQuery(string $level = 'REALTIME', string $versionId = ''): void
	{
		$ts = time();
		$_GET = [ // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'document_id' => 'doc-1',
			'publishing_level' => $level,
			'pccGrant' => 'grant-1',
			'versionId' => $versionId,
			'ts' => (string) $ts,
			'sig' => (new PreviewSigner())->sign($ts, 'doc-1', $versionId, $level),
		];
	}

	// Production publish

	public function testProductionPublishStoresDocumentAndRedirects(): void
	{
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$outcome = $this->settings->resolvePublishRequest(self::ENDPOINT . 'doc-1', []);

		$postId = (new PccSyncManager())->findExistingConnectedPost('doc-1');
		$this->assertNotNull($postId);
		$this->assertSame('publish', get_post_status($postId));
		$this->assertTrue($outcome->isRedirect);
		$this->assertSame(add_query_arg('nocache', 'true', get_permalink($postId)), $outcome->url);
		$this->assertSame('api-key', $this->fakeClients[0]->config->getSiteToken());
	}

	public function testProductionPublishUsesGrantWhenGiven(): void
	{
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$this->settings->resolvePublishRequest(self::ENDPOINT . 'doc-1', ['pccGrant' => 'grant-1']);

		$this->assertSame('pcc_grant grant-1', $this->fakeClients[0]->config->getSiteToken());
	}

	public function testProductionPublishApiFailureIsServerError(): void
	{
		$this->fakePcc(fn() => throw new RuntimeException('timeout'));

		$outcome = $this->settings->resolvePublishRequest(self::ENDPOINT . 'doc-1', []);

		$this->assertFalse($outcome->isRedirect);
		$this->assertSame(500, $outcome->status);
		$this->assertNull((new PccSyncManager())->findExistingConnectedPost('doc-1'));
	}

	// Preview redirect for a document with no post yet

	public function testPreviewOfNewDocumentCreatesDraftAndRedirects(): void
	{
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$outcome = $this->settings->resolvePublishRequest(
			self::ENDPOINT . 'doc-1',
			['publishingLevel' => 'DRAFT', 'pccGrant' => 'grant-1', 'versionId' => 'v2']
		);

		$postId = (new PccSyncManager())->findExistingConnectedPost('doc-1', 'any');
		$this->assertSame('draft', get_post_status($postId));
		$this->assertSame('pcc_grant grant-1', $this->fakeClients[0]->config->getSiteToken());
		$this->assertSame(
			['id' => 'doc-1', 'publishingLevel' => 'DRAFT', 'versionId' => 'v2'],
			$this->fakeClients[0]->requests[0]['variables']
		);
		$this->assertTrue($outcome->isRedirect);
		$this->assertTrue($outcome->noCache);
		parse_str((string) wp_parse_url($outcome->url, PHP_URL_QUERY), $query);
		$this->assertTrue((new PreviewSigner())->verify(PreviewRequest::fromQuery($query)));
	}

	public function testPreviewOfNewDocumentApiFailureCreatesNothing(): void
	{
		$this->fakePcc(fn() => throw new RuntimeException('expired grant'));

		$outcome = $this->settings->resolvePublishRequest(
			self::ENDPOINT . 'doc-1',
			['publishingLevel' => 'REALTIME', 'pccGrant' => 'grant-1']
		);

		$this->assertFalse($outcome->isRedirect);
		$this->assertNull((new PccSyncManager())->findExistingConnectedPost('doc-1', 'any'));
	}

	// temporaryPreview()

	public function testPreviewReplacesPostInMemoryOnly(): void
	{
		$postId = $this->connectedPost();
		$this->signedPreviewQuery();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$posts = $this->settings->temporaryPreview([get_post($postId)]);

		$this->assertSame('Live Title', $posts[0]->post_title);
		$this->assertStringContainsString('Live body', $posts[0]->post_content);
		$this->assertSame('publish', $posts[0]->post_status);

		global $wpdb;
		$stored = $wpdb->get_row($wpdb->prepare("SELECT post_title, post_status FROM {$wpdb->posts} WHERE ID = %d", $postId));
		$this->assertSame('Stored Title', $stored->post_title);
		$this->assertSame('draft', $stored->post_status);
	}

	public function testPreviewSendsLevelAndVersionWithGrant(): void
	{
		$postId = $this->connectedPost();
		$this->signedPreviewQuery('DRAFT', 'v3');
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$this->settings->temporaryPreview([get_post($postId)]);

		$this->assertSame('pcc_grant grant-1', $this->fakeClients[0]->config->getSiteToken());
		$this->assertSame(
			['id' => 'doc-1', 'publishingLevel' => 'DRAFT', 'versionId' => 'v3'],
			$this->fakeClients[0]->requests[0]['variables']
		);
	}

	public function testPreviewClosesComments(): void
	{
		$postId = $this->connectedPost('publish');
		$this->signedPreviewQuery();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$this->settings->temporaryPreview([get_post($postId)]);

		$this->assertFalse(comments_open($postId));
		$this->assertFalse(pings_open($postId));
	}

	public function testPreviewWrapsSmartComponents(): void
	{
		$postId = $this->connectedPost();
		$this->signedPreviewQuery();
		$attrs = base64_encode((string) wp_json_encode(['url' => 'https://example.com/video']));
		$this->fakePcc(function (array $body) use ($attrs) {
			if (str_contains($body['query'], 'TREE_PANTHEON_V2')) {
				return self::articleResponse(self::article([
					'content' => (string) wp_json_encode(['tag' => 'div', 'children' => [
						['tag' => 'p', 'data' => 'Intro'],
						['tag' => 'component', 'attrs' => ['id' => 'c1']],
					]]),
				]));
			}

			return self::articleResponse([
				'id' => 'doc-1',
				'content' => '<p>Intro</p><pcc-component id="c1" type="MEDIA_EMBED" attrs="' . $attrs . '"></pcc-component>',
			]);
		});

		$posts = $this->settings->temporaryPreview([get_post($postId)]);

		$this->assertStringContainsString(
			'class="' . SmartComponents::PREVIEW_WRAPPER_CLASS . '" data-cpub-component-type="MEDIA_EMBED" data-cpub-component-id="c1"',
			$posts[0]->post_content
		);
		$this->assertStringContainsString('example.com/video', $posts[0]->post_content);
	}

	public function testPreviewWithInvalidSignatureKeepsPostAndCallsNoApi(): void
	{
		$postId = $this->connectedPost();
		$this->signedPreviewQuery();
		$_GET['sig'] = 'forged'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$posts = $this->settings->temporaryPreview([get_post($postId)]);

		$this->assertSame('Stored Title', $posts[0]->post_title);
		$this->assertSame([], $this->fakeClients);
	}

	public function testPreviewApiFailureFallsBackToStoredPost(): void
	{
		$postId = $this->connectedPost();
		$this->signedPreviewQuery();
		$this->fakePcc(fn() => throw new RuntimeException('timeout'));

		$posts = $this->settings->temporaryPreview([get_post($postId)]);

		$this->assertSame('Stored Title', $posts[0]->post_title);
		$this->assertSame('draft', $posts[0]->post_status);
	}

	public function testPreviewOfNoPostsReturnsEmpty(): void
	{
		$this->signedPreviewQuery();
		$this->fakePcc(fn() => self::articleResponse(self::article()));

		$this->assertSame([], $this->settings->temporaryPreview([]));
		$this->assertSame([], $this->fakeClients);
	}

	// handlePreviewPostResults()

	private function mainSingularQuery(): WP_Query
	{
		$query = new WP_Query();
		$query->is_singular = true;
		$GLOBALS['wp_the_query'] = $query;

		return $query;
	}

	public function testSignedPreviewMainQueryIncludesDraftsAndHooksPreview(): void
	{
		$this->signedPreviewQuery();
		$query = $this->mainSingularQuery();

		$this->settings->handlePreviewPostResults($query);

		$this->assertSame('any', $query->get('post_status'));
		$this->assertNotFalse(has_filter('posts_results', [$this->settings, 'temporaryPreview']));
	}

	public function testUnsignedRequestLeavesMainQueryAlone(): void
	{
		$query = $this->mainSingularQuery();

		$this->settings->handlePreviewPostResults($query);

		$this->assertSame('', $query->get('post_status'));
		$this->assertFalse(has_filter('posts_results', [$this->settings, 'temporaryPreview']));
	}

	public function testSecondaryQueryIsLeftAlone(): void
	{
		$this->signedPreviewQuery();
		$this->mainSingularQuery();
		$secondary = new WP_Query();
		$secondary->is_singular = true;

		$this->settings->handlePreviewPostResults($secondary);

		$this->assertSame('', $secondary->get('post_status'));
	}
}
