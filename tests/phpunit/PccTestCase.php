<?php

/**
 * Base class for tests that replace the PCC API with FakePccClient.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PccSyncManager;
use PccPhpSdk\core\PccClientConfig;
use WP_UnitTestCase;

/**
 * @SuppressWarnings(PHPMD.StaticAccess) -- Tests swap the client through the static PccSyncManager factory.
 */
abstract class PccTestCase extends WP_UnitTestCase
{
	/** @var FakePccClient[] Clients built since the test started, in order. */
	protected array $fakeClients = [];

	public function tearDown(): void
	{
		// Restore the real client after every test, so a fake never leaks into later tests.
		PccSyncManager::setClientFactory(null);
		$this->fakeClients = [];
		parent::tearDown();
	}

	/**
	 * Make every PCC client built from now on a FakePccClient answering with $responder.
	 *
	 * @param callable(array<string, mixed>): string $responder
	 */
	protected function fakePcc(callable $responder): void
	{
		PccSyncManager::setClientFactory(function (PccClientConfig $config) use ($responder) {
			$client = new FakePccClient($config, $responder);
			$this->fakeClients[] = $client;
			return $client;
		});
	}

	/**
	 * JSON response for a single-article query.
	 *
	 * @param array<string, mixed> $article
	 */
	protected static function articleResponse(array $article): string
	{
		return (string) wp_json_encode(['data' => ['article' => $article]]);
	}
}
