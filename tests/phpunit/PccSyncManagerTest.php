<?php

/**
 * Tests for PccSyncManager behaviour that needs no call to the Content Publisher API.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSyncManager;
use PccPhpSdk\api\Query\Enums\PublishingLevel;
use WP_UnitTestCase;

class PccSyncManagerTest extends WP_UnitTestCase
{
	private PccSyncManager $manager;

	public function setUp(): void
	{
		parent::setUp();
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');
		$this->manager = new PccSyncManager();
		register_post_type('cpub_book', ['public' => true]);
		register_post_type('cpub_private', ['public' => false]);
	}

	public function tearDown(): void
	{
		unregister_post_type('cpub_book');
		unregister_post_type('cpub_private');
		parent::tearDown();
	}

	// preparePostDataFromArticle

	public function testStyleBlocksAreRemovedFromContent(): void
	{
		$article = ArticleFactory::make([
			'content' => "<style>p{color:red}</style><p>Body</p><style type=\"text/css\">\nh1{}\n</style>",
		]);

		$data = $this->manager->preparePostDataFromArticle($article);

		$this->assertSame('<p>Body</p>', $data['post_content']);
	}

	public function testMetadataTitleOverridesTitleAndDescriptionBecomesExcerpt(): void
	{
		$article = ArticleFactory::make(['metadata' => ['title' => 'SEO Title', 'description' => 'Summary']]);

		$data = $this->manager->preparePostDataFromArticle($article);

		$this->assertSame('SEO Title', $data['post_title']);
		$this->assertSame('Summary', $data['post_excerpt']);
	}

	public function testEmptyMetadataTitleKeepsDocumentTitle(): void
	{
		$data = $this->manager->preparePostDataFromArticle(ArticleFactory::make(['metadata' => ['title' => '']]));

		$this->assertSame('Original Title', $data['post_title']);
		$this->assertSame('', $data['post_excerpt']);
	}

	// isPCCConfigured

	/**
	 * @dataProvider configurations
	 */
	public function testIsPccConfigured(array $options, bool $expected): void
	{
		foreach ($options as $key => $value) {
			update_option($key, $value);
		}

		$this->assertSame($expected, (new PccSyncManager())->isPCCConfigured());
	}

	public static function configurations(): array
	{
		$site = [CPUB_SITE_ID_OPTION_KEY => 'site-1', CPUB_ENCODED_SITE_URL_OPTION_KEY => 'encoded'];

		return [
			'api key' => [$site + [CPUB_API_KEY_OPTION_KEY => 'key'], true],
			'access token' => [$site + [CPUB_ACCESS_TOKEN_OPTION_KEY => 'token'], true],
			'no credential' => [$site, false],
			'no site id' => [[CPUB_API_KEY_OPTION_KEY => 'key', CPUB_ENCODED_SITE_URL_OPTION_KEY => 'encoded'], false],
			'no encoded url' => [[CPUB_API_KEY_OPTION_KEY => 'key', CPUB_SITE_ID_OPTION_KEY => 'site-1'], false],
			'nothing' => [[], false],
		];
	}

	// getClientConfig

	public function testClientConfigUsesApiKeyByDefault(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'key-1');

		$config = (new PccSyncManager())->getClientConfig();

		$this->assertSame('site-1', $config->getSiteId());
		$this->assertSame('key-1', $config->getSiteToken());
	}

	public function testClientConfigUsesGrantInsteadOfApiKey(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'key-1');

		$config = (new PccSyncManager())->getClientConfig('grant-1');

		$this->assertSame('pcc_grant grant-1', $config->getSiteToken());
	}

	// preparePreviewingURL

	public function testPreviewUrlCarriesQueryArgs(): void
	{
		$postId = self::factory()->post->create();

		$url = $this->manager->preparePreviewingURL('doc-1', $postId, 'grant', PublishingLevel::DRAFT, 'v2');
		parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);

		$this->assertStringStartsWith(get_permalink($postId), $url);
		$this->assertSame(
			['publishing_level' => 'DRAFT', 'document_id' => 'doc-1', 'pccGrant' => 'grant', 'versionId' => 'v2'],
			array_intersect_key($query, array_flip(['publishing_level', 'document_id', 'pccGrant', 'versionId']))
		);
	}

	public function testPreviewUrlDefaultsToRealtimeWithoutVersion(): void
	{
		$postId = self::factory()->post->create();
		update_post_meta($postId, CPUB_CONTENT_META_KEY, 'doc-1');

		$url = $this->manager->preparePreviewingURL('doc-1', null, 'grant');
		parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);

		$this->assertStringStartsWith(get_permalink($postId), $url);
		$this->assertSame('REALTIME', $query['publishing_level']);
		$this->assertArrayNotHasKey('versionId', $query);
	}

	// unPublishPostByDocumentId

	public function testUnpublishTurnsConnectedPostIntoDraft(): void
	{
		$postId = $this->manager->storeArticle(ArticleFactory::make(['id' => 'doc-1']));

		$this->manager->unPublishPostByDocumentId('doc-1');

		$this->assertSame('draft', get_post_status($postId));
	}

	public function testUnpublishOfUnknownDocumentChangesNothing(): void
	{
		$postId = $this->manager->storeArticle(ArticleFactory::make(['id' => 'doc-1']));

		$this->manager->unPublishPostByDocumentId('doc-unknown');

		$this->assertSame('publish', get_post_status($postId));
	}

	// Integration post type

	public function testConfiguredPostTypeIsUsed(): void
	{
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'page');

		$postId = $this->manager->storeArticle(ArticleFactory::make());

		$this->assertSame('page', get_post_type($postId));
	}

	public function testInvalidConfiguredPostTypeFallsBackToPost(): void
	{
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'cpub_private');

		$postId = $this->manager->storeArticle(ArticleFactory::make());

		$this->assertSame('post', get_post_type($postId));
	}

	/**
	 * @dataProvider authorChoices
	 */
	public function testAuthorChoiceReadsDocumentMetadata(array $metadata, string $expected): void
	{
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'author_choice');

		$postId = $this->manager->storeArticle(ArticleFactory::make(['metadata' => $metadata]));

		$this->assertSame($expected, get_post_type($postId));
	}

	public static function authorChoices(): array
	{
		return [
			'public type' => [['wp-post-type' => 'cpub_book'], 'cpub_book'],
			'non-public type' => [['wp-post-type' => 'cpub_private'], 'post'],
			'unknown type' => [['wp-post-type' => 'nope'], 'post'],
			'missing field' => [[], 'post'],
		];
	}

	// Tags and categories

	public function testTagsAreReplacedOnUpdate(): void
	{
		$postId = $this->manager->storeArticle(ArticleFactory::make(['tags' => ['one', 'two']]));
		$this->manager->storeArticle(ArticleFactory::make(['tags' => ['three']]));

		$this->assertSame(['three'], wp_get_post_terms($postId, 'post_tag', ['fields' => 'names']));
	}

	public function testCategoriesAreCreatedOrReused(): void
	{
		$existing = self::factory()->category->create(['name' => 'News']);

		$postId = $this->manager->storeArticle(ArticleFactory::make(['metadata' => ['Categories' => 'News,Sport']]));

		$categories = wp_get_post_categories($postId, ['fields' => 'all']);
		$this->assertEqualsCanonicalizing(['News', 'Sport'], wp_list_pluck($categories, 'name'));
		$this->assertContains($existing, wp_list_pluck($categories, 'term_id'));
	}

	/**
	 * @dataProvider emptyCategories
	 */
	public function testEmptyCategoriesLeaveDefaultCategory(string $value): void
	{
		$postId = $this->manager->storeArticle(ArticleFactory::make(['metadata' => ['Categories' => $value]]));

		$this->assertSame([(int) get_option('default_category')], wp_get_post_categories($postId));
	}

	public static function emptyCategories(): array
	{
		return [
			'empty string' => [''],
			'only commas' => [','],
		];
	}

	// Allowed HTML during sync

	public function testSavingPostIdIsVisibleOnlyDuringSave(): void
	{
		$seen = null;
		add_filter('wp_insert_post_data', function ($data) use (&$seen) {
			$seen = $this->manager->getSavingPostId();
			return $data;
		});
		$postId = $this->manager->storeArticle(ArticleFactory::make());

		$this->manager->storeArticle(ArticleFactory::make(['title' => 'Again']));

		$this->assertSame($postId, $seen);
		$this->assertSame(0, $this->manager->getSavingPostId());
	}

	// Thumbnail helpers

	public function testThumbnailSkipFilters(): void
	{
		$this->assertSame([], $this->manager->skipThumbnailGeneration(['thumbnail' => []]));
		$this->assertFalse($this->manager->skipImageScaling(2560));
		$this->assertSame(
			['file' => 'a.jpg', 'width' => 10, 'height' => 20, 'filesize' => 30],
			$this->manager->skipMetadataGeneration(
				['file' => 'a.jpg', 'width' => 10, 'height' => 20, 'filesize' => 30, 'sizes' => ['x']],
				1
			)
		);
		$this->assertSame(
			['file' => '', 'width' => 0, 'height' => 0, 'filesize' => 0],
			$this->manager->skipMetadataGeneration([], 1)
		);
	}

	public function testAsyncThumbnailsForMissingFileDoNothing(): void
	{
		$attachmentId = self::factory()->attachment->create(['file' => 'missing.jpg']);

		PccSyncManager::generateThumbnailsAsync($attachmentId);

		$this->assertEmpty(wp_get_attachment_metadata($attachmentId));
	}

	public function testAsyncThumbnailsGenerateSizes(): void
	{
		$attachmentId = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/canola.jpg');
		wp_update_attachment_metadata($attachmentId, ['file' => get_post_meta($attachmentId, '_wp_attached_file', true)]);

		PccSyncManager::generateThumbnailsAsync($attachmentId);

		$this->assertNotEmpty(wp_get_attachment_metadata($attachmentId)['sizes'] ?? []);
	}

	// Disconnect

	public function testDisconnectDeletesSettingsAndLinksButKeepsPosts(): void
	{
		$options = [
			CPUB_ACCESS_TOKEN_OPTION_KEY,
			CPUB_SITE_ID_OPTION_KEY,
			CPUB_ENCODED_SITE_URL_OPTION_KEY,
			CPUB_INTEGRATION_POST_TYPE_OPTION_KEY,
			CPUB_WEBHOOK_SECRET_OPTION_KEY,
			CPUB_API_KEY_OPTION_KEY,
		];
		foreach ($options as $option) {
			update_option($option, 'value');
		}
		$postId = self::factory()->post->create();
		update_post_meta($postId, CPUB_CONTENT_META_KEY, 'doc-1');

		$this->manager->disconnect();

		foreach ($options as $option) {
			$this->assertFalse(get_option($option), $option);
		}
		$this->assertSame('', get_post_meta($postId, CPUB_CONTENT_META_KEY, true));
		$this->assertNotNull(get_post($postId));
	}
}
