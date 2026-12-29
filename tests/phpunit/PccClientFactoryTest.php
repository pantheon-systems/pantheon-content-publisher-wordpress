<?php

/**
 * Tests for replacing the PCC client in tests, and the flows it unlocks.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSyncManager;
use PccPhpSdk\api\Query\Enums\PublishingLevel;
use PccPhpSdk\core\PccClient;
use WP_REST_Request;

class PccClientFactoryTest extends PccTestCase
{
	public function setUp(): void
	{
		parent::setUp();
		update_option(CPUB_SITE_ID_OPTION_KEY, 'site-1');
		update_option(CPUB_API_KEY_OPTION_KEY, 'api-key');
		update_option(CPUB_INTEGRATION_POST_TYPE_OPTION_KEY, 'post');
	}

	public function testRealClientIsBuiltByDefault(): void
	{
		$client = (new PccSyncManager())->pccClient();

		$this->assertSame(PccClient::class, get_class($client));
	}

	public function testFactoryReceivesConfigWithGrant(): void
	{
		$this->fakePcc(static fn() => '{}');

		$client = (new PccSyncManager())->pccClient('grant-1');

		$this->assertInstanceOf(FakePccClient::class, $client);
		$this->assertSame('site-1', $client->config->getSiteId());
		// With a grant and no API key, the SDK sends the grant as the token.
		$this->assertSame('pcc_grant grant-1', $client->config->getSiteToken());
	}

	/**
	 * PHPUnit runs the fake-installing test first, and skips this one when that test did not run.
	 *
	 * @depends testFactoryReceivesConfigWithGrant
	 */
	public function testFactoryIsResetAfterEachTest(): void
	{
		$this->assertSame(PccClient::class, get_class((new PccSyncManager())->pccClient()));
	}

	public function testFetchAndStoreDocumentStoresTheArticle(): void
	{
		$this->fakePcc(static fn() => self::articleResponse([
			'id' => 'doc-1',
			'slug' => 'from-pcc',
			'title' => 'From PCC',
			'tags' => [],
			'content' => '{"tag":"p","data":"Hello from PCC"}',
			'metadata' => [],
		]));

		$postId = (new PccSyncManager())->fetchAndStoreDocument('doc-1', PublishingLevel::PRODUCTION);

		$this->assertGreaterThan(0, $postId);
		$this->assertSame('From PCC', get_post($postId)->post_title);
		$this->assertStringContainsString('Hello from PCC', get_post($postId)->post_content);
		$this->assertSame('doc-1', get_post_meta($postId, CPUB_CONTENT_META_KEY, true));
		$this->assertSame('doc-1', $this->fakeClients[0]->requests[0]['variables']['id'] ?? null);
	}

	public function testConnectCollectionUsesTheFactory(): void
	{
		wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
		$this->fakePcc(static fn() => (string) wp_json_encode(['data' => ['site' => ['id' => 'site-2']]]));

		$request = new WP_REST_Request('POST', '/' . CPUB_API_NAMESPACE . '/collection/connect');
		$request->set_param('collection_id', 'site-2');
		$request->set_param('access_token', 'token-2');
		$response = rest_get_server()->dispatch($request);

		$this->assertSame(200, $response->get_status());
		$this->assertSame('site-2', get_option(CPUB_SITE_ID_OPTION_KEY));
		$this->assertSame('token-2', get_option(CPUB_API_KEY_OPTION_KEY));
		$this->assertSame('token-2', $this->fakeClients[0]->config->getSiteToken());
	}
}
