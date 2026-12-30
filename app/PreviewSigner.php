<?php

namespace Pantheon\ContentPublisher;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Signs and verifies preview URLs.
 *
 * Preview links are public, so nonces can't be used. The signature is an HMAC
 * over the preview parameters with a site secret that rotates every 15 minutes.
 */
final class PreviewSigner
{
	public const TTL_SECONDS = 900;

	/**
	 * Signature for a preview URL created at $timestamp.
	 */
	public function sign(int $timestamp, string $documentId, string $versionId, string $publishingLevel): string
	{
		$base = implode('|', [(string) $timestamp, $documentId, $versionId, $publishingLevel]);

		return hash_hmac('sha256', $base, $this->secretForTimestamp($timestamp));
	}

	/**
	 * Whether the request's signature is valid and less than 15 minutes old.
	 */
	public function verify(PreviewRequest $request, ?int $now = null): bool
	{
		if (
			!$request->timestamp
			|| !$request->signature
			|| !$request->documentId
			|| !$request->publishingLevel
		) {
			return false;
		}

		if (abs(($now ?? time()) - $request->timestamp) > self::TTL_SECONDS) {
			return false;
		}

		$expected = $this->sign(
			$request->timestamp,
			$request->documentId,
			$request->versionId,
			$request->publishingLevel
		);

		return hash_equals($expected, $request->signature);
	}

	private function secretForTimestamp(int $timestamp): string
	{
		$bucket = (int) floor($timestamp / self::TTL_SECONDS);

		return hash_hmac('sha256', 'pcc_preview|' . site_url() . '|' . $bucket, wp_salt('nonce'));
	}
}
