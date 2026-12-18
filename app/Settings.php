<?php

/**
 * Configure Admin Dashboard Settings UI, logic and assets.
 *
 */

namespace Pantheon\ContentPublisher;

if (!defined('ABSPATH')) {
	exit;
}

use Exception;
use PccPhpSdk\api\Query\Enums\PublishingLevel;
use PccPhpSdk\api\ArticlesApi;
use PccPhpSdk\api\Query\Enums\ContentType;

use function add_action;
use function filemtime;
use function get_post_meta;
use function wp_enqueue_script;
use function wp_strip_all_tags;

use const CPUB_CONTENT_META_KEY;
use const CPUB_INTEGRATION_POST_TYPE_OPTION_KEY;
use const CPUB_PLUGIN_DIR;
use const CPUB_PLUGIN_DIR_URL;

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

/**
 * Class Settings
 *
 */
class Settings
{
	private SmartComponents $smartComponents;
	private PccSyncManager $pccSyncManager;
	private PreviewSigner $previewSigner;

	/**
	 * Pantheon menu icon in base64
	 */
	// phpcs:ignore Generic.Files.LineLength.TooLong
	private const CPUB_ICON_BASE64 = 'PHN2ZyB3aWR0aD0iMTYiIGhlaWdodD0iMTYiIHZpZXdCb3g9IjAgMCAxNiAxNiIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KICAgIDxwYXRoIGQ9Ik00LjcxNjkxIDFMNi4xNTA3MSA0LjQ1NDE4SDQuMzI1ODdMNC45MTI0MiA1Ljk1MzE2SDguNjI3MjlMNC43MTY5MSAxWiIgZmlsbD0id2hpdGUiLz4KICAgIDxwYXRoIGQ9Ik05LjU3MjI5IDEzLjU0NThMOC45NTMxNCAxMi4wNDY5SDguMTA1ODlMNi4zNDYyMiA3Ljc3ODAySDUuNTk2NzNMNy4zNTY0IDEyLjA0NjlINS4yMDU2OUw5LjE4MTI1IDE3TDcuNzQ3NDQgMTMuNTQ1OEg5LjU3MjI5WiIKICAgICAgICAgIGZpbGw9IndoaXRlIi8+CiAgICA8cGF0aCBkPSJNMTAuMDYxMSAxMC41MTUzSDcuNzQ3NDRMOC4yMzYyNCAxMS42ODg0SDEwLjA2MTFDMTAuMDkzNyAxMS42ODg0IDEwLjIyNCAxMS42MjMyIDEwLjIyNCAxMS4xMDE4QzEwLjE5MTQgMTAuNTgwNCAxMC4wOTM3IDEwLjUxNTMgMTAuMDYxMSAxMC41MTUzWiIKICAgICAgICAgIGZpbGw9IndoaXRlIi8+CiAgICA8cGF0aCBkPSJNMTAuMjg5MiA5LjExNDA0SDcuMTkzNDhMNy42ODIyOCAxMC4yODcySDEwLjI4OTJDMTAuMzIxOCAxMC4yODcyIDEwLjQ1MjEgMTAuMjIyIDEwLjQ1MjEgOS43MDA2QzEwLjQxOTYgOS4xNzkyMiAxMC4zMjE4IDkuMTE0MDQgMTAuMjg5MiA5LjExNDA0WiIKICAgICAgICAgIGZpbGw9IndoaXRlIi8+CiAgICA8cGF0aCBkPSJNMTAuMDYxMSA3LjQ4NDczQzEwLjA5MzcgNy40ODQ3MyAxMC4yMjQgNy40MTk1NiAxMC4yMjQgNi44OTgxN0MxMC4yMjQgNi4zNzY3OSAxMC4xMjYzIDYuMzExNjEgMTAuMDYxMSA2LjMxMTYxSDcuNTE5MzVMOC4wMDgxNSA3LjQ4NDczSDEwLjA2MTFaIgogICAgICAgICAgZmlsbD0id2hpdGUiLz4KICAgIDxwYXRoIGQ9Ik04LjU2MjEgOC44ODU5NUgxMC4yNTY2QzEwLjI4OTIgOC44ODU5NSAxMC40MTk1IDguODIwNzcgMTAuNDE5NSA4LjI5OTM5QzEwLjQxOTUgNy43NzggMTAuMzIxOCA3LjcxMjgzIDEwLjI1NjYgNy43MTI4M0g4LjA3MzNMOC41NjIxIDguODg1OTVaIgogICAgICAgICAgZmlsbD0id2hpdGUiLz4KICAgIDxwYXRoIGQ9Ik01Ljc1OTY3IDguODg1OTVMNS4yMDU3IDcuNDg0NzNINi40NzY1OEw3LjA2MzE0IDguODg1OTVIOC4yNjg4NEw3LjE5MzQ4IDYuMzExNjFINC41NTM5N0M0LjM1ODQ1IDYuMzExNjEgNC4yMjgxMSA2LjMxMTYxIDQuMTMwMzUgNi42MDQ4OUM0LjAzMjU5IDYuOTYzMzUgNCA3LjY0NzY2IDQgOC45ODM3MUM0IDEwLjMxOTggNCAxMS4wMDQxIDQuMTMwMzUgMTEuMzYyNUM0LjIyODExIDExLjY1NTggNC4zMjU4NyAxMS42NTU4IDQuNTUzOTcgMTEuNjU1OEg2Ljg2NzYyTDUuNzU5NjcgOC44ODU5NVoiCiAgICAgICAgICBmaWxsPSJ3aGl0ZSIvPgo8L3N2Zz4=';

	/**
	 * Pantheon Cloud Status endpoint required by PCC
	 */
	private const CPUB_STATUS_ENDPOINT = 'api/pantheoncloud/status';

	/**
	 * Publish document endpoint required by PCC
	 */
	private const CPUB_PUBLISH_DOCUMENT_ENDPOINT = 'api/pantheoncloud/document/';

	/**
	 * Google Docs edit URL.
	 */
	private const CPUB_DOCUMENT_EDIT_URL = 'https://docs.google.com/document/d/%s/edit';

	public function __construct(SmartComponents $smartComponents, ?PreviewSigner $previewSigner = null)
	{
		$this->smartComponents = $smartComponents;
		$this->pccSyncManager = new PccSyncManager();
		$this->previewSigner = $previewSigner ?? new PreviewSigner();
		$this->addHooks();
	}

	/**
	 * Add required hooks.
	 *
	 * @return void
	 */
	private function addHooks(): void
	{
		add_action('template_redirect', [$this, 'registerPantheonCloudStatusEndpoint']);
		add_action('template_redirect', [$this, 'publishDocuments']);
		add_action('template_redirect', [$this, 'setPreviewHeaders']);
		add_action('pre_get_posts', [$this, 'handlePreviewPostResults']);
		add_action(
			'wp_enqueue_scripts',
			[$this, 'enqueueFrontAssets']
		);
		add_action(
			'admin_enqueue_scripts',
			[$this, 'enqueueAdminAssets']
		);
		add_action('admin_menu', [$this, 'pluginAdminNotice']);
		add_filter('post_row_actions', [$this, 'addRowActions'], 10, 2);
		add_filter('page_row_actions', [$this, 'addRowActions'], 10, 2);
		add_filter('wp_list_table_class_name', [$this, 'overrideAdminWPPostsTable']);
		add_filter('the_content', [$this, 'addPreviewContainer']);
		// TODO: Decide if we need to verify the collection URL given a site can have multiple domains
		// add_filter('admin_init', [$this, 'verifyCollectionUrl']);
		add_filter('wp_kses_allowed_html', [$this, 'extendAllowedHtmlTags'], PHP_INT_MAX);
		add_filter('get_the_excerpt', [$this, 'stripExcerptTags'], -PHP_INT_MAX);
	}

	/**
	 * Strip excerpt tags.
	 *
	 * @param string $content
	 * @return string
	 */
	public function stripExcerptTags(string $content): string
	{
		if (get_post_meta(get_the_ID(), CPUB_CONTENT_META_KEY, true)) {
			return wp_strip_all_tags($content);
		}

		return $content;
	}

	/**
	 * Verify collection URL.
	 *
	 * @return true
	 */
	public function verifyCollectionUrl()
	{
		$accessToken = $this->getAccessToken();
		$siteId = $this->getSiteId();
		$encodedSiteURL = get_option(CPUB_ENCODED_SITE_URL_OPTION_KEY);
		$apiKey = $this->getAPIAccessKey();

		if (!$accessToken || !$siteId || !$apiKey || !$encodedSiteURL) {
			return;
		}

		// TODO: Decide if we need to check the encoded site URL given a site can have multiple domains
		// $currentHashedSiteURL = md5(wp_parse_url(site_url())['host']);
		// // if both are not equal then disconnect
		// if ($encodedSiteURL !== $currentHashedSiteURL) {
		// 	(new PccSyncManager())->disconnect();
		// }
	}

	/**
	 * Get access token from the database.
	 *
	 * @return array|mixed
	 */
	private function getAccessToken(): mixed
	{
		$pccToken = get_option(CPUB_ACCESS_TOKEN_OPTION_KEY);

		return $pccToken ?: [];
	}

	/**
	 * @return false|mixed|null
	 */
	private function getSiteId(): mixed
	{
		return get_option(CPUB_SITE_ID_OPTION_KEY);
	}

	/**
	 * Get access token from the database.
	 *
	 * @return array|mixed
	 */
	private function getAPIAccessKey(): mixed
	{
		$apiKey = get_option(CPUB_API_KEY_OPTION_KEY);

		return $apiKey ?: [];
	}

	/**
	 * Whether the request is a valid preview: preview parameters present, signature
	 * valid and not expired, publishing level realtime or draft.
	 */
	public function isPreviewRequest(): bool
	{
		$request = $this->currentPreviewRequest();

		if (!$request->hasPreviewParams() || !$this->previewSigner->verify($request)) {
			return false;
		}

		return in_array(
			$request->publishingLevel,
			[PublishingLevel::REALTIME->value, PublishingLevel::DRAFT->value],
			true
		);
	}

	/**
	 * Preview parameters of the current request.
	 *
	 * @SuppressWarnings(PHPMD.Superglobals) -- Reading $_GET is this method's purpose.
	 */
	private function currentPreviewRequest(): PreviewRequest
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preview links are public; verified by PreviewSigner.
		return new PreviewRequest($_GET);
	}

	/**
	 * Extend allowed HTML tags for Content Publisher posts.
	 *
	 * @param $allowedTags
	 * @return mixed
	 */
	public function extendAllowedHtmlTags($allowedTags)
	{
		// Resolve post ID. In REST/webhook context get_the_ID() returns 0;
		// PccSyncManager exposes the ID being saved in that case.
		$postId = get_the_ID() ?: $this->pccSyncManager->getSavingPostId();

		// Check if this is a Content Publisher document.
		if ($postId && get_post_meta($postId, CPUB_CONTENT_META_KEY, true)) {
			$allowedTags['style'] = [];

			// Collect allowed tags (e.g. iframe for MediaEmbed).
			foreach ($this->smartComponents->getAllowedHtmlTags() as $tag => $attrs) {
				$allowedTags[$tag] = array_merge($allowedTags[$tag] ?? [], $attrs);
			}
		}

		return $allowedTags;
	}

	/**
	 * Publish or preview a document from Google Docs (template_redirect hook).
	 *
	 * @SuppressWarnings(PHPMD.Superglobals) -- Hook handler passes $_GET to resolvePublishRequest().
	 * @return void
	 */
	public function publishDocuments(): void
	{
		global $wp;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Called by Content Publisher; access is checked against the PCC API.
		$outcome = $this->resolvePublishRequest((string) $wp->request, $_GET);
		if ($outcome) {
			$outcome->send();
		}
	}

	/**
	 * Decide how to answer a request to the publish document endpoint.
	 *
	 * @param string $path Request path, as in $wp->request.
	 * @param array<string, mixed> $query Query parameters, slashed as in $_GET.
	 * @return RequestOutcome|null Null when the request is not for this endpoint or needs no action.
	 */
	public function resolvePublishRequest(string $path, array $query): ?RequestOutcome
	{
		if (!str_starts_with($path, static::CPUB_PUBLISH_DOCUMENT_ENDPOINT)) {
			return null;
		}

		$PCCManager = new PccSyncManager();
		if (!$PCCManager->isPCCConfigured()) {
			return null;
		}

		$params = new PreviewRequest($query);

		// Default to production if no publishing level is provided
		$publishingLevel = match ($params->param('publishingLevel') ?: PublishingLevel::PRODUCTION->value) {
			PublishingLevel::PRODUCTION->value => PublishingLevel::PRODUCTION,
			PublishingLevel::REALTIME->value => PublishingLevel::REALTIME,
			PublishingLevel::DRAFT->value => PublishingLevel::DRAFT,
			default => null,
		};

		$parts = explode('/', $path);
		$documentId = sanitize_text_field(wp_unslash(end($parts)));
		$pccGrant = $params->param('pccGrant');

		if (PublishingLevel::PRODUCTION === $publishingLevel) {
			try {
				return $this->resolveProductionPublish($PCCManager, $documentId, $pccGrant);
			} catch (Exception) {
				return new RequestOutcome(
					message: __('Content Publisher: Authorization failed.', 'pantheon-content-publisher'),
					status: 500
				);
			}
		}

		if (PublishingLevel::REALTIME === $publishingLevel || PublishingLevel::DRAFT === $publishingLevel) {
			$versionId = $params->param('versionId');
			try {
				return $this->resolvePreviewRedirect($PCCManager, $documentId, $pccGrant, $versionId, $publishingLevel);
			} catch (Exception) {
				// No Action needed for safe exit
			}
		}

		return null;
	}

	/**
	 * Production publish: check the document exists, store it, redirect to the post.
	 *
	 * @throws Exception When the PCC API call fails.
	 */
	private function resolveProductionPublish(
		PccSyncManager $PCCManager,
		string $documentId,
		string $pccGrant
	): RequestOutcome {
		if (empty($documentId)) {
			return new RequestOutcome(
				message: __('Content Publisher: Missing document ID parameter', 'pantheon-content-publisher')
			);
		}

		// For production publishing, pccGrant is optional since we use the site's configured API key
		try {
			$pccClient = empty($pccGrant)
				? (new PccSyncManager())->pccClient()
				: (new PccSyncManager())->pccClient($pccGrant);

			// Check the doc exists and is allowed.
			$articlesApi = new ArticlesApi($pccClient);
		} catch (Exception $e) {
			return new RequestOutcome(
				message: __('Content Publisher: Failed to initialize PCC client.', 'pantheon-content-publisher'),
				status: 500
			);
		}

		$article = $articlesApi->getArticleById(
			$documentId,
			['id'],
			PublishingLevel::PRODUCTION,
			ContentType::TREE_PANTHEON_V2
		);

		if (!$article) {
			return new RequestOutcome(
				message: __(
					'Content Publisher: Document not found or not connected to your collection',
					'pantheon-content-publisher'
				),
				status: 403
			);
		}

		$postId = $PCCManager->fetchAndStoreDocument($documentId, PublishingLevel::PRODUCTION);

		return new RequestOutcome(url: add_query_arg('nocache', 'true', get_permalink($postId) ?: site_url()));
	}

	/**
	 * Preview: find or create the draft post, redirect to its signed preview URL.
	 *
	 */
	private function resolvePreviewRedirect(
		PccSyncManager $PCCManager,
		string $documentId,
		string $pccGrant,
		string $versionId,
		PublishingLevel $publishingLevel
	): RequestOutcome {
		$previewFailed = __(
			'Content Publisher: Failed to preview this document. Confirm that this document is connected to your collection. Reach out to support if the issue persists.',
			'pantheon-content-publisher'
		);

		if (empty($documentId) || empty($pccGrant)) {
			return new RequestOutcome(
				message: __('Content Publisher: Missing parameters for preview', 'pantheon-content-publisher')
			);
		}

		try {
			$pccClient = (new PccSyncManager())->pccClient($pccGrant);
		} catch (Exception $e) {
			return new RequestOutcome(
				message: __(
					'Content Publisher: Failed to initialize PCC client for preview.',
					'pantheon-content-publisher'
				)
			);
		}

		$version = $versionId ?: null;

		// Consider even draft posts.
		$postId = $PCCManager->findExistingConnectedPost($documentId, 'any');

		if (!$postId) {
			try {
				// If the grant is invalid, the document is not fetched and no post is created.
				$postId = $PCCManager->fetchAndStoreDocument(
					$documentId,
					$publishingLevel,
					true,
					$pccClient,
					$version
				);
			} catch (Exception $ex) {
				return new RequestOutcome(
					message: __(
						'Content Publisher: Failed to preview this document. Your preview link may have expired. Try previewing this document again from Content Publisher.',
						'pantheon-content-publisher'
					)
				);
			}
		}

		// findExistingConnectedPost() returns int|null, fetchAndStoreDocument() an int (0 on failure).
		if (empty($postId)) {
			return new RequestOutcome(message: $previewFailed);
		}

		$url = $PCCManager->preparePreviewingURL(
			$documentId,
			$postId,
			$pccGrant,
			$publishingLevel,
			$version
		);

		// Sign the preview URL with a timestamp and signature.
		$timestamp = time();
		$signature = $this->previewSigner->sign($timestamp, $documentId, $versionId, $publishingLevel->value);

		// The signature expires after 15 minutes, so this redirect must
		// never be served from a CDN/page cache: a cached redirect would
		// keep sending later previews to an already-expired URL.
		return new RequestOutcome(
			url: add_query_arg(['ts' => $timestamp, 'sig' => $signature], $url),
			noCache: true
		);
	}

	/**
	 * Set no-cache and noindex headers for preview pages.
	 *
	 * @return void
	 */
	public function setPreviewHeaders(): void
	{
		// Any URL carrying preview parameters must stay out of CDN/page caches,
		// even when the signature no longer validates. Otherwise the fallback
		// (non-preview) response is cached under the preview URL.
		if ($this->currentPreviewRequest()->hasPreviewParams()) {
			nocache_headers();
		}

		if ($this->isPreviewRequest()) {
			header("X-Testing: true");
			header('X-Robots-Tag: noindex');
		}
	}

	/**
	 * Register custom endpoint for Pantheon Cloud Status.
	 * This endpoint is used to check site status
	 */
	public function registerPantheonCloudStatusEndpoint()
	{
		global $wp;
		if (static::CPUB_STATUS_ENDPOINT === $wp->request) {
			$url = rest_url(CPUB_API_NAMESPACE . '/' . static::CPUB_STATUS_ENDPOINT);

			return wp_safe_redirect($url);
		}
	}

	/**
	 * Hook for pre_get_posts that allows us to extend the
	 * results with custom logic.
	 *
	 * @param WP_Query $query
	 * @return void
	 */
	public function handlePreviewPostResults($query)
	{
		if (
			$query->is_main_query() // Main page data query
			&& $query->is_singular() // Single post/page
			&& $this->isPreviewRequest() // Preview request
		) {
			// Allow the main query to find posts regardless of status (publish, draft, etc.)
			// This is crucial so temporaryPreview receives the post object even if it's a draft.
			$query->set('post_status', 'any');

			add_filter('posts_results', [$this, 'temporaryPreview'], 10, 2);
		}
	}

	/**
	 * Filter for posts_results that allows us to temporarily
	 * make a post object for a Content Publisher document
	 * available for viewing regardless of its publishing status.
	 *
	 * @param array $posts
	 * @param WP_Query $query
	 * @return array
	 */
	public function temporaryPreview($posts)
	{
		remove_filter('posts_results', [$this, 'temporaryPreview'], 10, 2);

		if (empty($posts)) {
			return $posts;
		}

		$request = $this->currentPreviewRequest();

		// Validate preview signature.
		if (!$this->previewSigner->verify($request)) {
			return $posts; // Invalid signature, return original posts.
		}

		$post = $posts[0];
		$pccGrant = $request->pccGrant;
		$documentId = $request->documentId;
		$versionId = $request->versionId;
		$publishingLevelParam = $request->publishingLevel;

		if (empty($pccGrant) || empty($documentId)) {
			// Return original posts if params are missing. WP might show draft/404.
			return $posts;
		}

		try {
			// Initialize PCC client with the grant
			$pccClient = (new PccSyncManager())->pccClient($pccGrant);
			$articlesApi = new ArticlesApi($pccClient);
			$publishingLevel = $publishingLevelParam === PublishingLevel::DRAFT->value
				? PublishingLevel::DRAFT
				: PublishingLevel::REALTIME;

			// Fetch the article data needed for prerendering the
			// preview page. This also serves as a guard to ensure
			// the document is valid and the grant is valid.
			$article = $articlesApi->getArticleById(
				$documentId,
				[
					'id',
					'title',
					'content',
					'metadata',
				],
				$publishingLevel,
				ContentType::TREE_PANTHEON_V2,
				$versionId ?: null
			);

			// A null article means Content Publisher answered but could not
			// return the document (not connected to this collection, deleted,
			// or the grant was rejected). Silently returning $posts here would
			// render the last-synced copy of the post as if it were a live
			// preview, which hides the real problem from the editor. Stop with
			// the same message publishDocuments() uses when the redirect-time
			// fetch fails.
			if (!$article) {
				status_header(403);
				wp_die(
					esc_html__(
						'Content Publisher: Failed to preview this document. Confirm that this document is connected to your collection. Reach out to support if the issue persists.',
						'pantheon-content-publisher'
					)
				);
			}

			// Process smart components (e.g. Media Embed) if present.
			if ($this->smartComponents->contentHasComponents($article->content)) {
				$rawArticle = $articlesApi->getArticleById(
					$documentId,
					['id', 'content'],
					$publishingLevel,
					null,
					$versionId ?: null
				);
				if ($rawArticle && $rawArticle->content) {
					// Wrap each rendered component so pcc-front.js can keep it
					// across realtime updates (see SmartComponents::wrapForPreview).
					$article->content = $this->smartComponents->processContent(
						$article->content,
						$rawArticle->content,
						true
					);
				}
			}

			// Apply updates to the in-memory post object
			// Set Status to Publish
			$post->post_status = 'publish';

			// Update Title, Content, and Excerpt
			$PCCManager = new PccSyncManager();
			$preparedData = $PCCManager->preparePostDataFromArticle($article);

			$post->post_title = $preparedData['post_title'];
			$post->post_content = $preparedData['post_content'];
			$post->post_excerpt = $preparedData['post_excerpt'];

			// Disable comments/pings for preview display
			add_filter('comments_open', '__return_false');
			add_filter('pings_open', '__return_false');

			// Return the array containing the modified post object
			return $posts;
		} catch (Exception $e) {
			// Transport-level failures (timeout, DNS, malformed response) keep
			// the previous fallback: log and let WP render the stored post.
			error_log('PCC Preview Error: Failed to fetch article ' . $documentId . ' - ' . $e->getMessage());
			return $posts;
		}
	}

	/**
	 * Build the Google Docs edit URL.
	 *
	 * @param string $documentId
	 * @return string
	 */
	private function buildEditDocumentURL(string $documentId): string
	{
		return sprintf(self::CPUB_DOCUMENT_EDIT_URL, $documentId);
	}

	/**
	 * Adds a PCC content container if the conditions are met.
	 *
	 * This function checks if the current post preview is for a Google document and
	 * if the document ID and publishing level match the expected values. If the
	 * conditions are met, it returns a div container for PCC content preview.
	 * Otherwise, it returns the original content.
	 *
	 * @param string $content The original post content.
	 * @return string The modified post content with PCC content container if conditions are met.
	 */
	public function addPreviewContainer(string $content): string
	{
		if ($this->isPreviewRequest()) {
			// Wrap the original content with the preview container div.
			// This will then be hydrated by the frontend JS.
			return '<div id="pcc-content-preview">' . $content . '</div>';
		}

		return $content;
	}

	/**
	 * Add PCC actions to quick edit box.
	 *
	 * @param $actions
	 * @param $post
	 * @return array|mixed
	 */
	public function addRowActions($actions, $post): mixed
	{
		$documentId = get_post_meta($post->ID, CPUB_CONTENT_META_KEY, true);
		if (!$documentId) {
			return $actions;
		}

		$customActions = array(
			'pcc' => sprintf(
				'<a href="' . $this->buildEditDocumentURL($documentId) . '"
                        class="pcc-sync" data-id="%d" target="_blank">%s</a>',
				$post->ID,
				esc_html__(
					'Edit in Google Docs',
					'pantheon-content-publisher'
				) . '<svg width="12px" height="12px" viewBox="0 0 24 24" style="display:inline">
                    <g stroke-width="2.1" stroke="#666" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="17 13.5 17 19.5 5 19.5 5 7.5 11 7.5"></polyline>
                    <path d="M14,4.5 L20,4.5 L20,10.5 M20,4.5 L11,13.5"></path></g></svg>'
			)
		);

		$actions = array_merge($customActions, $actions);

		if (isset($actions['inline hide-if-no-js'])) {
			unset($actions['inline hide-if-no-js']);
		}

		return $actions;
	}

	/**
	 * Build menu icon url.
	 * @return string
	 */
	public function pccMenuIcon(): string
	{
		return 'data:image/svg+xml;base64,' . self::CPUB_ICON_BASE64;
	}

	/**
	 * Enqueue plugin assets on the WP Admin Dashboard.
	 *
	 * @return void
	 */
	public function enqueueAdminAssets(): void
	{
		wp_enqueue_style(
			'pantheon-content-publisher',
			CPUB_PLUGIN_DIR_URL . 'assets/dist/app.css',
			[],
			filemtime(CPUB_PLUGIN_DIR . 'assets/dist/app.css')
		);
	}

	/**
	 * Enqueue plugin assets on the WP front.
	 *
	 * @return void
	 */
	public function enqueueFrontAssets(): void
	{
		if (!(new PccSyncManager())->isPCCConfigured()) {
			return;
		}
		if (!$this->isPreviewRequest()) {
			return;
		}

		wp_enqueue_script(
			'pantheon-content-publisher',
			CPUB_PLUGIN_DIR_URL . 'assets/dist/pcc-front.js',
			[],
			filemtime(CPUB_PLUGIN_DIR . 'assets/dist/pcc-front.js'),
			true
		);

		wp_localize_script(
			'pantheon-content-publisher',
			'PCCFront',
			[
				'site_id' => sanitize_text_field(wp_unslash($this->getSiteId())),
			]
		);
	}

	/**
	 * Show notification when authentication details are not set or collection not created
	 */
	public function pluginAdminNotice()
	{
		global $pagenow;
		if ('plugins.php' !== $pagenow) {
			return;
		}

		// Show notification when authentication details are not set or collection not created
		if (!$this->getAccessToken() || !$this->getSiteId()) {
			add_action('admin_notices', [$this, 'pluginNotification']);
		}
	}

	/**
	 * Plugin notification to continue setup
	 */
	public function pluginNotification()
	{
		require CPUB_PLUGIN_DIR . 'admin/templates/partials/plugin-notification.php';
	}

	/**
	 * Replace WP_Posts_List_Table with Custom_Posts_List_Table.
	 *
	 * @param string $className The list table class to use.
	 *
	 * @return string The custom list table class.
	 */
	public function overrideAdminWPPostsTable($className)
	{
		if ('WP_Posts_List_Table' === $className) {
			return PccPostsListTable::class;
		}

		return $className;
	}

	/**
	 * @return false|mixed|null
	 */
	private function getEncodedSiteURL(): mixed
	{
		return get_option(CPUB_ENCODED_SITE_URL_OPTION_KEY);
	}
}
