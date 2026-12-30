<?php

/**
 * Tests for the plugin upgrade routine and the 1.3.1 migration.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\Migrations\PluginUpgrade;
use Pantheon\ContentPublisher\Migrations\Upgrade_131;
use WP_UnitTestCase;

class MigrationsTest extends WP_UnitTestCase
{
	public function testUpgradeFromOldVersionRunsMigrationAndStoresVersion(): void
	{
		update_option('cpub_version', '1.0.0');
		$postId = self::factory()->post->create();
		update_post_meta($postId, 'pcc_id', 'doc-1');

		PluginUpgrade::isUpgradeNeeded();

		$this->assertSame(CPUB_VERSION, get_option('cpub_version'));
		$this->assertSame('doc-1', get_post_meta($postId, 'cpub_id', true));
	}

	public function testCurrentVersionRunsNothing(): void
	{
		update_option('cpub_version', CPUB_VERSION);
		$postId = self::factory()->post->create();
		update_post_meta($postId, 'pcc_id', 'doc-1');

		PluginUpgrade::isUpgradeNeeded();

		$this->assertSame('doc-1', get_post_meta($postId, 'pcc_id', true));
		$this->assertSame('', get_post_meta($postId, 'cpub_id', true));
	}

	public function testMetaRenamedOnPostsAndPagesOnly(): void
	{
		register_post_type('cpub_book', ['public' => true]);
		$post = self::factory()->post->create();
		$page = self::factory()->post->create(['post_type' => 'page']);
		$book = self::factory()->post->create(['post_type' => 'cpub_book']);
		foreach ([$post, $page, $book] as $id) {
			update_post_meta($id, 'pcc_id', "doc-$id");
		}

		Upgrade_131::run();

		$this->assertSame("doc-$post", get_post_meta($post, 'cpub_id', true));
		$this->assertSame("doc-$page", get_post_meta($page, 'cpub_id', true));
		$this->assertSame("doc-$book", get_post_meta($book, 'pcc_id', true));
		$this->assertSame('', get_post_meta($book, 'cpub_id', true));
		unregister_post_type('cpub_book');
	}

	public function testOptionsRenamed(): void
	{
		update_option('pcc_site_id', 'site-1');
		update_option('pcc_encoded_site_url', 'encoded');
		update_option('pcc_api_key', 'key');
		wp_cache_flush();

		Upgrade_131::run();
		wp_cache_flush();

		$this->assertSame('site-1', get_option('cpub_site_id'));
		$this->assertSame('encoded', get_option('cpub_encoded_site_url'));
		$this->assertSame('key', get_option('cpub_api_key'));
		$this->assertFalse(get_option('pcc_site_id'));
	}

	public function testRunningTwiceIsHarmless(): void
	{
		$postId = self::factory()->post->create();
		update_post_meta($postId, 'pcc_id', 'doc-1');
		update_option('pcc_site_id', 'site-1');

		Upgrade_131::run();
		Upgrade_131::run();
		wp_cache_flush();

		$this->assertSame(['doc-1'], get_post_meta($postId, 'cpub_id'));
		$this->assertSame('site-1', get_option('cpub_site_id'));
	}
}
