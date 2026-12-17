<?php

/**
 * Tests for preview URL signing and verification.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PreviewRequest;
use Pantheon\ContentPublisher\PreviewSigner;
use WP_UnitTestCase;

/**
 * @SuppressWarnings(PHPMD.StaticAccess) -- PreviewRequest uses named constructors.
 */
class PreviewSignerTest extends WP_UnitTestCase
{
	private PreviewSigner $signer;
	private int $now;

	public function setUp(): void
	{
		parent::setUp();
		$this->signer = new PreviewSigner();
		$this->now = time();
	}

	/**
	 * A preview request signed at $signedAt, with optional field overrides.
	 *
	 * @param array<string, mixed> $overrides
	 */
	private function signedRequest(int $signedAt, array $overrides = []): PreviewRequest
	{
		$query = array_merge([
			'document_id' => 'doc-1',
			'publishing_level' => 'realtime',
			'pccGrant' => 'grant',
			'versionId' => 'v2',
			'ts' => (string) $signedAt,
			'sig' => $this->signer->sign($signedAt, 'doc-1', 'v2', 'realtime'),
		], $overrides);

		return PreviewRequest::fromQuery($query);
	}

	public function testValidSignatureVerifies(): void
	{
		$this->assertTrue($this->signer->verify($this->signedRequest($this->now), $this->now));
	}

	public function testSignatureWithoutVersionVerifies(): void
	{
		$request = PreviewRequest::fromQuery([
			'document_id' => 'doc-1',
			'publishing_level' => 'draft',
			'pccGrant' => 'grant',
			'ts' => (string) $this->now,
			'sig' => $this->signer->sign($this->now, 'doc-1', '', 'draft'),
		]);

		$this->assertTrue($this->signer->verify($request, $this->now));
	}

	/**
	 * @dataProvider tamperedFields
	 */
	public function testChangedFieldFailsVerification(string $field, string $value): void
	{
		$this->assertFalse($this->signer->verify($this->signedRequest($this->now, [$field => $value]), $this->now));
	}

	public static function tamperedFields(): array
	{
		return [
			'document' => ['document_id', 'doc-2'],
			'version' => ['versionId', 'v3'],
			'level' => ['publishing_level', 'draft'],
			'signature' => ['sig', str_repeat('a', 64)],
		];
	}

	public function testChangedTimestampFailsVerification(): void
	{
		$request = $this->signedRequest($this->now, ['ts' => (string) ($this->now - 1)]);

		$this->assertFalse($this->signer->verify($request, $this->now));
	}

	public function testSignatureExpiresAfterFifteenMinutes(): void
	{
		$signedAt = $this->now - PreviewSigner::TTL_SECONDS;
		$this->assertTrue($this->signer->verify($this->signedRequest($signedAt), $this->now));

		$signedAt = $this->now - PreviewSigner::TTL_SECONDS - 1;
		$this->assertFalse($this->signer->verify($this->signedRequest($signedAt), $this->now));
	}

	public function testTimestampTooFarInTheFutureFails(): void
	{
		$signedAt = $this->now + PreviewSigner::TTL_SECONDS + 1;

		$this->assertFalse($this->signer->verify($this->signedRequest($signedAt), $this->now));
	}

	/**
	 * @dataProvider requiredFields
	 */
	public function testMissingRequiredFieldFails(string $field): void
	{
		$this->assertFalse($this->signer->verify($this->signedRequest($this->now, [$field => '']), $this->now));
	}

	public static function requiredFields(): array
	{
		return [
			'timestamp' => ['ts'],
			'signature' => ['sig'],
			'document' => ['document_id'],
			'level' => ['publishing_level'],
		];
	}
}
