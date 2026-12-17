<?php

/**
 * Tests for the publish document endpoint and preview request detection in Settings.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PreviewRequest;
use Pantheon\ContentPublisher\PreviewSigner;
use Pantheon\ContentPublisher\Settings;
use Pantheon\ContentPublisher\SmartComponents;
use WP_UnitTestCase;

/**
 * @SuppressWarnings(PHPMD.StaticAccess) -- PreviewRequest uses named constructors.
 * @SuppressWarnings(PHPMD.Superglobals) -- Tests set $_GET as a request would.
 * @SuppressWarnings(PHPMD.TooManyMethods) -- One method per test case.
 */
class PublishRequestTest extends WP_UnitTestCase
{
	private const ENDPOINT = 'api/pantheoncloud/document/';

	private Settings $settings;
	private array $savedGet;

	public function setUp(): void
	{
		parent::setUp();
		$this->savedGet = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->settings = new Settings(new SmartComponents());
	}

	public function tearDown(): void
	{
		$_GET = $this->savedGet;
		parent::tearDown();
	}

	private function configurePcc(): void
	{
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'api-key');
		update_option(CPUB_ENCODED_SITE_URL_OPTION_KEY, 'encoded');
	}

	private function connectedPost(string $documentId): int
	{
		$postId = self::factory()->post->create(['post_status' => 'draft']);
		update_post_meta($postId, CPUB_CONTENT_META_KEY, $documentId);

		return $postId;
	}

	public function testOtherPathsAreIgnored(): void
	{
		$this->configurePcc();

		$this->assertNull($this->settings->resolvePublishRequest('some/page', []));
	}

	public function testNothingHappensWhenPccIsNotConfigured(): void
	{
		$this->assertNull($this->settings->resolvePublishRequest(self::ENDPOINT . 'doc-1', []));
	}

	public function testProductionWithoutDocumentIdFails(): void
	{
		$this->configurePcc();

		$outcome = $this->settings->resolvePublishRequest(self::ENDPOINT, []);

		$this->assertFalse($outcome->isRedirect);
		$this->assertStringContainsString('Missing document ID', $outcome->message);
	}

	public function testUnknownPublishingLevelIsIgnored(): void
	{
		$this->configurePcc();

		$this->assertNull(
			$this->settings->resolvePublishRequest(self::ENDPOINT . 'doc-1', ['publishingLevel' => 'STAGING'])
		);
	}

	public function testPreviewWithoutGrantFails(): void
	{
		$this->configurePcc();

		$outcome = $this->settings->resolvePublishRequest(self::ENDPOINT . 'doc-1', ['publishingLevel' => 'REALTIME']);

		$this->assertFalse($outcome->isRedirect);
		$this->assertStringContainsString('Missing parameters for preview', $outcome->message);
	}

	public function testPreviewOfConnectedPostRedirectsToSignedUrl(): void
	{
		$this->configurePcc();
		$postId = $this->connectedPost('doc-1');

		$outcome = $this->settings->resolvePublishRequest(
			self::ENDPOINT . 'doc-1',
			['publishingLevel' => 'DRAFT', 'pccGrant' => 'grant', 'versionId' => 'v2']
		);

		$this->assertTrue($outcome->isRedirect);
		$this->assertTrue($outcome->noCache);
		$this->assertStringStartsWith(get_permalink($postId), $outcome->url);

		parse_str((string) wp_parse_url($outcome->url, PHP_URL_QUERY), $query);
		$this->assertSame('doc-1', $query['document_id']);
		$this->assertSame('DRAFT', $query['publishing_level']);
		$this->assertSame('v2', $query['versionId']);
		$this->assertTrue((new PreviewSigner())->verify(PreviewRequest::fromQuery($query)));
	}

	public function testRedirectedPreviewUrlIsAcceptedAsPreviewRequest(): void
	{
		$this->configurePcc();
		$this->connectedPost('doc-1');

		$outcome = $this->settings->resolvePublishRequest(
			self::ENDPOINT . 'doc-1',
			['publishingLevel' => 'REALTIME', 'pccGrant' => 'grant']
		);
		parse_str((string) wp_parse_url($outcome->url, PHP_URL_QUERY), $_GET); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$this->assertTrue($this->settings->isPreviewRequest());
	}

	public function testUnsignedPreviewParamsAreNotAPreviewRequest(): void
	{
		$_GET = ['document_id' => 'doc-1', 'publishing_level' => 'REALTIME', 'pccGrant' => 'grant'];

		$this->assertFalse($this->settings->isPreviewRequest());
	}

	public function testSignedProductionLevelIsNotAPreviewRequest(): void
	{
		$timestamp = time();
		$_GET = [
			'document_id' => 'doc-1',
			'publishing_level' => 'PRODUCTION',
			'pccGrant' => 'grant',
			'ts' => (string) $timestamp,
			'sig' => (new PreviewSigner())->sign($timestamp, 'doc-1', '', 'PRODUCTION'),
		];

		$this->assertFalse($this->settings->isPreviewRequest());
	}
}
