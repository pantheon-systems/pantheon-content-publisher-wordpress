<?php

/**
 * Tests for setting the featured image from document metadata during sync.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSyncManager;
use WP_UnitTestCase;

class FeaturedImageTest extends WP_UnitTestCase
{
	use FakeHttp;

	private const IMAGE_URL = 'https://images.example.com/photo';

	private PccSyncManager $manager;

	public function setUp(): void
	{
		parent::setUp();
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');
		$this->manager = new PccSyncManager();
		$jpeg = (string) file_get_contents(DIR_TESTDATA . '/images/canola.jpg');
		$this->fakeHttp(static fn() => self::httpResponse(200, $jpeg));
	}

	public function tearDown(): void
	{
		wp_unschedule_hook('cpub_generate_thumbnails');
		parent::tearDown();
	}

	private function store(array $metadata, string $id = 'doc-1'): int
	{
		return $this->manager->storeArticle(ArticleFactory::make(['id' => $id, 'metadata' => $metadata]));
	}

	public function testImageKeySideloadsAndSetsThumbnail(): void
	{
		$postId = $this->store(['image' => self::IMAGE_URL]);

		$thumbnailId = (int) get_post_thumbnail_id($postId);
		$this->assertGreaterThan(0, $thumbnailId);
		$this->assertSame(self::IMAGE_URL . '#image.jpg', get_post_meta($thumbnailId, 'cpub_feature_image_url', true));
		$this->assertNotFalse(wp_next_scheduled('cpub_generate_thumbnails', [$thumbnailId]));
	}

	public function testLegacyFeaturedImageKeyWorks(): void
	{
		$postId = $this->store(['FeaturedImage' => self::IMAGE_URL]);

		$this->assertGreaterThan(0, (int) get_post_thumbnail_id($postId));
	}

	public function testImageKeyWinsOverLegacyKey(): void
	{
		$postId = $this->store(['image' => self::IMAGE_URL, 'FeaturedImage' => 'https://images.example.com/old']);

		$thumbnailId = (int) get_post_thumbnail_id($postId);
		$this->assertSame(self::IMAGE_URL . '#image.jpg', get_post_meta($thumbnailId, 'cpub_feature_image_url', true));
	}

	public function testFilterChangesTheMetadataKey(): void
	{
		add_filter('cpub_featured_image_key', static fn() => 'hero');

		$postId = $this->store(['hero' => self::IMAGE_URL]);

		$this->assertGreaterThan(0, (int) get_post_thumbnail_id($postId));
	}

	public function testSameUrlReusesTheAttachment(): void
	{
		$first = (int) get_post_thumbnail_id($this->store(['image' => self::IMAGE_URL], 'doc-1'));
		$second = (int) get_post_thumbnail_id($this->store(['image' => self::IMAGE_URL], 'doc-2'));

		$this->assertSame($first, $second);
		$this->assertCount(1, $this->httpRequests);
	}

	public function testDownloadErrorIsRecordedAndNoThumbnailSet(): void
	{
		remove_all_filters('pre_http_request');
		$this->fakeHttp(static fn() => new \WP_Error('http_request_failed', 'Timed out'));

		$postId = $this->store(['image' => self::IMAGE_URL]);

		$this->assertSame(0, (int) get_post_thumbnail_id($postId));
		$failure = get_post_meta($postId, '_pcc_featured_image_failed', true);
		$this->assertSame(self::IMAGE_URL . '#image.jpg', $failure['url']);
		$this->assertStringContainsString('Timed out', $failure['error']);
	}

	public function testSkipFiltersAreRemovedAfterUpload(): void
	{
		$this->store(['image' => self::IMAGE_URL]);

		$this->assertFalse(has_filter('intermediate_image_sizes_advanced', [$this->manager, 'skipThumbnailGeneration']));
		$this->assertFalse(has_filter('big_image_size_threshold', [$this->manager, 'skipImageScaling']));
		$this->assertFalse(has_filter('wp_generate_attachment_metadata', [$this->manager, 'skipMetadataGeneration']));
	}

	public function testNoImageKeyLeavesThumbnailAlone(): void
	{
		$postId = $this->store(['image' => self::IMAGE_URL]);
		$thumbnailId = (int) get_post_thumbnail_id($postId);

		$this->store(['title' => 'No image']);

		$this->assertSame($thumbnailId, (int) get_post_thumbnail_id($postId));
	}
}
