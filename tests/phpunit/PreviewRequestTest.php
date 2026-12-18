<?php

/**
 * Tests for reading preview query parameters.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PreviewRequest;
use WP_UnitTestCase;

class PreviewRequestTest extends WP_UnitTestCase
{
	public function testReadsAllParameters(): void
	{
		$request = new PreviewRequest([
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
		$request = new PreviewRequest([]);

		$this->assertSame('', $request->documentId);
		$this->assertSame(0, $request->timestamp);
		$this->assertSame('', $request->signature);
		$this->assertFalse($request->hasPreviewParams());
	}

	public function testPreviewParamsNeedDocumentLevelAndGrant(): void
	{
		$withoutGrant = new PreviewRequest(['document_id' => 'a', 'publishing_level' => 'draft']);
		$allPresentButEmpty = new PreviewRequest(['document_id' => '', 'publishing_level' => '', 'pccGrant' => '']);

		$this->assertFalse($withoutGrant->hasPreviewParams());
		$this->assertTrue($allPresentButEmpty->hasPreviewParams());
	}

	public function testArrayValuesAreIgnored(): void
	{
		$request = new PreviewRequest(['document_id' => ['a'], 'ts' => ['1']]);

		$this->assertSame('', $request->documentId);
		$this->assertSame(0, $request->timestamp);
	}

	public function testValuesAreUnslashedAndSanitised(): void
	{
		$this->assertSame("it's", (new PreviewRequest(['k' => "it\\'s"]))->param('k'));
		$this->assertSame('doc', (new PreviewRequest(['k' => '<b>doc</b>']))->param('k'));
	}

	public function testNonNumericTimestampGivesZero(): void
	{
		$this->assertSame(0, (new PreviewRequest(['ts' => '12abc']))->timestamp);
	}
}
