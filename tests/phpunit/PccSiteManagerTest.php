<?php

/**
 * Tests for the Content Publisher site, API key and webhook setup calls.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSiteManager;
use WP_UnitTestCase;

class PccSiteManagerTest extends WP_UnitTestCase
{
	use FakeHttp;

	private PccSiteManager $siteManager;

	public function setUp(): void
	{
		parent::setUp();
		update_option(CPUB_ACCESS_TOKEN_OPTION_KEY, " token-1\n");
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		$this->siteManager = new PccSiteManager();
	}

	public function testRegisterWebhookSavesSecretOn204(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(204));

		$this->assertTrue($this->siteManager->registerWebhook());

		$request = $this->httpRequests[0];
		$body = json_decode($request['args']['body'], true);
		$this->assertSame(CPUB_ENDPOINT . '/sites/site-1', $request['url']);
		$this->assertSame('PATCH', $request['args']['method']);
		$this->assertSame('Bearer token-1', $request['args']['headers']['Authorization']);
		$this->assertSame(rest_url(CPUB_API_NAMESPACE . '/webhook'), $body['webhookConfig']['webhookUrl']);
		$this->assertSame(32, strlen($body['webhookConfig']['webhookSecret']));
		$this->assertSame($body['webhookConfig']['webhookSecret'], get_option(CPUB_WEBHOOK_SECRET_OPTION_KEY));
		$this->assertTrue((bool) get_option(CPUB_WEBHOOK_NOTICE_DISMISSED_OPTION_KEY));
	}

	public function testRegisterWebhookOtherStatusReturnsError(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(400));

		$this->assertWPError($this->siteManager->registerWebhook());
		$this->assertFalse(get_option(CPUB_WEBHOOK_SECRET_OPTION_KEY));
	}

	public function testGetSiteIdReusesSiteWithMatchingUrl(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, (string) wp_json_encode([
			['id' => 'other', 'url' => 'https://other.example.com'],
			['id' => 'mine', 'url' => site_url()],
		])));

		$this->assertSame('mine', $this->siteManager->getSiteID());
		$this->assertCount(1, $this->httpRequests);
	}

	public function testGetSiteIdCreatesSiteWhenNoneMatches(): void
	{
		$this->fakeHttp(static fn($url, $args) => ($args['method'] ?? 'GET') === 'POST'
			? self::httpResponse(200, '{"id":"new-site"}')
			: self::httpResponse(200, '[]'));

		$this->assertSame('new-site', $this->siteManager->getSiteID());
		$body = json_decode($this->httpRequests[1]['args']['body'], true);
		$this->assertSame(site_url(), $body['url']);
	}

	public function testGetSiteIdPassesApiErrorThrough(): void
	{
		$this->fakeHttp(static fn($url, $args) => ($args['method'] ?? 'GET') === 'POST'
			? self::httpResponse(200, '{"code":409,"message":"Site exists"}')
			: self::httpResponse(200, '[]'));

		$result = $this->siteManager->getSiteID();

		$this->assertWPError($result);
		$this->assertSame(409, $result->get_error_code());
		$this->assertSame('Site exists', $result->get_error_message());
	}

	public function testCreateSiteApiKeyReturnsKey(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, '{"apiKey":"key-1"}'));

		$this->assertSame('key-1', $this->siteManager->createSiteApiKey());
		$body = json_decode($this->httpRequests[0]['args']['body'], true);
		$this->assertSame(['siteId' => 'site-1', 'isManagementKey' => false], $body);
	}

	public function testCreateSiteApiKeyErrorReturnsWpError(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, '{}'));

		$this->assertWPError($this->siteManager->createSiteApiKey());
	}

	public function testValidateManagementTokenUsesTheGivenToken(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, '{"id":"default-site"}'));

		$this->assertTrue($this->siteManager->validateManagementToken('new-token'));
		$this->assertSame(CPUB_ENDPOINT . '/sites/default', $this->httpRequests[0]['url']);
		$this->assertSame('Bearer new-token', $this->httpRequests[0]['args']['headers']['Authorization']);
	}

	public function testValidateManagementTokenRejectsEmptyOrErrorResponse(): void
	{
		$this->fakeHttp(static fn() => self::httpResponse(200, '{"error":"unauthorized"}'));

		$this->assertFalse($this->siteManager->validateManagementToken('bad'));
	}
}
