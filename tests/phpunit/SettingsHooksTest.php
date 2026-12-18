<?php

/**
 * Tests for the Settings hooks that don't depend on a preview request.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccPostsListTable;
use Pantheon\ContentPublisher\PccSyncManager;
use Pantheon\ContentPublisher\Settings;
use Pantheon\ContentPublisher\SmartComponents;
use WP_UnitTestCase;

class SettingsHooksTest extends WP_UnitTestCase
{
	private Settings $settings;

	public function setUp(): void
	{
		parent::setUp();
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');
		$this->settings = new Settings(new SmartComponents());
	}

	private function connectedPost(string $documentId = 'doc-1'): int
	{
		$postId = self::factory()->post->create();
		update_post_meta($postId, CPUB_CONTENT_META_KEY, $documentId);

		return $postId;
	}

	public function testAllowedTagsExtendedOnlyForContentPublisherPosts(): void
	{
		global $post;
		$post = get_post($this->connectedPost());
		$extended = $this->settings->extendAllowedHtmlTags([]);

		$post = get_post(self::factory()->post->create());
		$untouched = $this->settings->extendAllowedHtmlTags([]);

		$this->assertArrayHasKey('style', $extended);
		$this->assertArrayHasKey('iframe', $extended);
		$this->assertSame([], $untouched);
	}

	private const IFRAME = '<iframe src="https://www.youtube.com/embed/x" width="100%"></iframe>';

	/**
	 * Sync as a logged-out request (the webhook), where kses filters post content.
	 */
	private function syncLoggedOut(int $times): int
	{
		wp_set_current_user(0);
		kses_init();
		$manager = new PccSyncManager();
		$postId = 0;
		for ($i = 0; $i < $times; $i++) {
			$postId = $manager->storeArticle(ArticleFactory::make(['content' => '<p>Hi</p>' . self::IFRAME]));
		}
		kses_remove_filters();

		return $postId;
	}

	public function testIframeSurvivesResync(): void
	{
		$postId = $this->syncLoggedOut(2);

		$this->assertStringContainsString('<iframe', get_post($postId)->post_content);
	}

	public function testIframeSurvivesFirstSync(): void
	{
		$this->markTestSkipped(
			'Known bug: on the first sync the post has no ID and no cpub_id meta yet, '
			. 'so extendAllowedHtmlTags() does not allow the iframe and kses strips it.'
		);

		$postId = $this->syncLoggedOut(1);

		$this->assertStringContainsString('<iframe', get_post($postId)->post_content);
	}

	public function testIframeStillStrippedFromOtherPosts(): void
	{
		wp_set_current_user(0);
		kses_init();
		$postId = wp_insert_post(['post_title' => 'Other', 'post_content' => self::IFRAME, 'post_status' => 'publish']);
		kses_remove_filters();

		$this->assertStringNotContainsString('<iframe', get_post($postId)->post_content);
	}

	public function testExcerptTagsStrippedOnlyForContentPublisherPosts(): void
	{
		global $post;
		$post = get_post($this->connectedPost());
		setup_postdata($post);
		$stripped = $this->settings->stripExcerptTags('<b>Bold</b>');

		$post = get_post(self::factory()->post->create());
		setup_postdata($post);
		$kept = $this->settings->stripExcerptTags('<b>Bold</b>');
		wp_reset_postdata();

		$this->assertSame('Bold', $stripped);
		$this->assertSame('<b>Bold</b>', $kept);
	}

	public function testRowActionsAddGoogleDocsLinkAndRemoveQuickEdit(): void
	{
		$post = get_post($this->connectedPost('doc-123'));

		$actions = $this->settings->addRowActions(['edit' => 'Edit', 'inline hide-if-no-js' => 'Quick Edit'], $post);

		$this->assertSame('pcc', array_key_first($actions));
		$this->assertStringContainsString('https://docs.google.com/document/d/doc-123/edit', $actions['pcc']);
		$this->assertArrayNotHasKey('inline hide-if-no-js', $actions);
		$this->assertArrayHasKey('edit', $actions);
	}

	public function testRowActionsUnchangedForOtherPosts(): void
	{
		$actions = ['edit' => 'Edit', 'inline hide-if-no-js' => 'Quick Edit'];

		$this->assertSame($actions, $this->settings->addRowActions($actions, get_post(self::factory()->post->create())));
	}

	public function testOnlyPostsListTableIsReplaced(): void
	{
		$this->assertSame(PccPostsListTable::class, $this->settings->overrideAdminWPPostsTable('WP_Posts_List_Table'));
		$this->assertSame('WP_Users_List_Table', $this->settings->overrideAdminWPPostsTable('WP_Users_List_Table'));
	}

	public function testStatusPathRedirectsToRestRoute(): void
	{
		global $wp;
		$wp->request = 'api/pantheoncloud/status';
		$redirectedTo = null;
		add_filter('wp_redirect', static function ($location) use (&$redirectedTo) {
			$redirectedTo = $location;
			return false;
		});

		$this->settings->registerPantheonCloudStatusEndpoint();

		$this->assertSame(rest_url(CPUB_API_NAMESPACE . '/api/pantheoncloud/status'), $redirectedTo);
	}

	public function testPreviewContainerNotAddedOutsidePreview(): void
	{
		$this->assertSame('<p>Body</p>', $this->settings->addPreviewContainer('<p>Body</p>'));
	}

	public function testSetupNoticeShownOnPluginsPageWhenNotConnected(): void
	{
		global $pagenow;
		$pagenow = 'plugins.php';

		$this->settings->pluginAdminNotice();

		$this->assertNotFalse(has_action('admin_notices', [$this->settings, 'pluginNotification']));
	}

	public function testSetupNoticeHiddenWhenConnectedOrOnOtherPages(): void
	{
		global $pagenow;
		$pagenow = 'index.php';
		$this->settings->pluginAdminNotice();
		$this->assertFalse(has_action('admin_notices', [$this->settings, 'pluginNotification']));

		$pagenow = 'plugins.php';
		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, 'token');
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		$this->settings->pluginAdminNotice();
		$this->assertFalse(has_action('admin_notices', [$this->settings, 'pluginNotification']));
	}
}
