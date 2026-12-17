<?php

namespace Pantheon\ContentPublisher;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * What a front-end request handler decided: redirect, or stop with an error.
 *
 * Handlers return one of these instead of redirecting or dying themselves,
 * which keeps the decision testable; send() does the output and exits.
 */
final class RequestOutcome
{
	private function __construct(
		public readonly bool $isRedirect,
		public readonly string $url,
		public readonly string $message,
		public readonly int $status,
		public readonly bool $noCache
	) {
	}

	public static function redirect(string $url, bool $noCache = false): self
	{
		return new self(true, $url, '', 0, $noCache);
	}

	/**
	 * @param int $status HTTP status to send before wp_die(); 0 leaves it to wp_die().
	 */
	public static function error(string $message, int $status = 0): self
	{
		return new self(false, '', $message, $status, false);
	}

	/**
	 * Redirect, or stop with the error message.
	 *
	 * @SuppressWarnings(PHPMD.ExitExpression) -- exit after output is required by WordPress.
	 */
	public function send(): never
	{
		if ($this->isRedirect) {
			if ($this->noCache) {
				nocache_headers();
			}
			wp_redirect($this->url);
			exit;
		}

		if ($this->status) {
			status_header($this->status);
		}
		wp_die(esc_html($this->message));
		exit;
	}
}
