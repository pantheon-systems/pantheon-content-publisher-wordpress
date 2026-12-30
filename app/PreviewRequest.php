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
	public readonly string $documentId;
	public readonly string $publishingLevel;
	public readonly string $pccGrant;
	public readonly string $versionId;
	public readonly int $timestamp;
	public readonly string $signature;

	/**
	 * @param array<string, mixed> $query Query parameters, slashed as WordPress stores them in $_GET.
	 */
	public function __construct(private readonly array $query)
	{
		$timestamp = filter_var($query['ts'] ?? null, FILTER_VALIDATE_INT);

		$this->documentId = $this->param('document_id');
		$this->publishingLevel = $this->param('publishing_level');
		$this->pccGrant = $this->param('pccGrant');
		$this->versionId = $this->param('versionId');
		$this->timestamp = $timestamp === false ? 0 : $timestamp;
		$this->signature = sanitize_key($this->param('sig'));
	}

	/**
	 * Read one scalar query parameter, unslashed and sanitised. Arrays and missing keys give ''.
	 */
	public function param(string $key): string
	{
		if (!isset($this->query[$key]) || !is_scalar($this->query[$key])) {
			return '';
		}

		return sanitize_text_field(wp_unslash((string) $this->query[$key]));
	}

	/**
	 * Whether the request carries the parameters of a preview URL. Presence only, not validity.
	 */
	public function hasPreviewParams(): bool
	{
		return array_key_exists('document_id', $this->query)
			&& array_key_exists('publishing_level', $this->query)
			&& array_key_exists('pccGrant', $this->query);
	}
}
