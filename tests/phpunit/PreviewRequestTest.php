<?php

/**
 * Tests for reading preview query parameters.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PreviewRequest;
use WP_UnitTestCase;

/**
 * @SuppressWarnings(PHPMD.StaticAccess) -- PreviewRequest uses named constructors.
 * @SuppressWarnings(PHPMD.Superglobals) -- Tests set $_GET as a request would.
 */
class PreviewRequestTest extends WP_UnitTestCase
{
	public function testReadsAllParameters(): void
	{
		$request = PreviewRequest::fromQuery([
			'document_id' => 'doc-1',
			'publishing_level' => 'realtime',
			'pccGrant' => 'grant',
			'versionId' => 'v2',
			'ts' => '1700000000',
			'sig' => 'ABCdef123',
		]);

		$this->assertSame('doc-1', $request->documentId);
		$this->assertSame('realtime', $request->publishingLevel);
		$this->assertSame('grant', $request->pccGrant);
		$this->assertSame('v2', $request->versionId);
		$this->assertSame(1700000000, $request->timestamp);
		$this->assertSame('abcdef123', $request->signature);
		$this->assertTrue($request->hasPreviewParams());
	}

	public function testMissingParametersGiveEmptyValues(): void
	{
		$request = PreviewRequest::fromQuery([]);

		$this->assertSame('', $request->documentId);
		$this->assertSame(0, $request->timestamp);
		$this->assertSame('', $request->signature);
		$this->assertFalse($request->hasPreviewParams());
	}

	public function testPreviewParamsNeedDocumentLevelAndGrant(): void
	{
		$withoutGrant = PreviewRequest::fromQuery(['document_id' => 'a', 'publishing_level' => 'draft']);
		$allPresentButEmpty = PreviewRequest::fromQuery(['document_id' => '', 'publishing_level' => '', 'pccGrant' => '']);

		$this->assertFalse($withoutGrant->hasPreviewParams());
		$this->assertTrue($allPresentButEmpty->hasPreviewParams());
	}

	public function testArrayValuesAreIgnored(): void
	{
		$request = PreviewRequest::fromQuery(['document_id' => ['a'], 'ts' => ['1']]);

		$this->assertSame('', $request->documentId);
		$this->assertSame(0, $request->timestamp);
	}

	public function testValuesAreUnslashedAndSanitised(): void
	{
		$this->assertSame("it's", PreviewRequest::stringParam(['k' => "it\\'s"], 'k'));
		$this->assertSame('doc', PreviewRequest::stringParam(['k' => '<b>doc</b>'], 'k'));
	}

	public function testNonNumericTimestampGivesZero(): void
	{
		$this->assertSame(0, PreviewRequest::fromQuery(['ts' => '12abc'])->timestamp);
	}

	public function testFromGlobalsReadsGetSuperglobal(): void
	{
		$saved = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_GET = ['document_id' => 'doc-9', 'publishing_level' => 'draft', 'pccGrant' => 'g'];

		try {
			$request = PreviewRequest::fromGlobals();
		} finally {
			$_GET = $saved;
		}

		$this->assertSame('doc-9', $request->documentId);
		$this->assertTrue($request->hasPreviewParams());
	}
}
