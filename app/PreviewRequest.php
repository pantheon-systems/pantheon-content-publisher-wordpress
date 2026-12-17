<?php

namespace Pantheon\ContentPublisher;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Query parameters of a preview URL, read and sanitised in one place.
 */
final class PreviewRequest
{
	public function __construct(
		public readonly string $documentId,
		public readonly string $publishingLevel,
		public readonly string $pccGrant,
		public readonly string $versionId,
		public readonly int $timestamp,
		public readonly string $signature,
		private readonly bool $hasPreviewParams
	) {
	}

	/**
	 * Build from the current request's query string.
	 *
	 * @SuppressWarnings(PHPMD.Superglobals) -- Reading $_GET is this method's purpose.
	 */
	public static function fromGlobals(): self
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preview links are public; verified by PreviewSigner.
		return self::fromQuery($_GET);
	}

	/**
	 * Build from a query array, as WordPress stores it in $_GET (slashed).
	 *
	 * @param array<string, mixed> $query
	 */
	public static function fromQuery(array $query): self
	{
		$timestamp = filter_var($query['ts'] ?? null, FILTER_VALIDATE_INT);

		return new self(
			self::stringParam($query, 'document_id'),
			self::stringParam($query, 'publishing_level'),
			self::stringParam($query, 'pccGrant'),
			self::stringParam($query, 'versionId'),
			$timestamp === false ? 0 : $timestamp,
			sanitize_key(self::stringParam($query, 'sig')),
			array_key_exists('document_id', $query)
				&& array_key_exists('publishing_level', $query)
				&& array_key_exists('pccGrant', $query)
		);
	}

	/**
	 * Read one scalar query parameter, unslashed and sanitised. Arrays and missing keys give ''.
	 *
	 * @param array<string, mixed> $query
	 */
	public static function stringParam(array $query, string $key): string
	{
		if (!isset($query[$key]) || !is_scalar($query[$key])) {
			return '';
		}

		return sanitize_text_field(wp_unslash((string) $query[$key]));
	}

	/**
	 * Whether the request carries the parameters of a preview URL. Presence only, not validity.
	 */
	public function hasPreviewParams(): bool
	{
		return $this->hasPreviewParams;
	}
}
