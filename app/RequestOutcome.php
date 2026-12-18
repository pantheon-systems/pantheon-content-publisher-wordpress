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
 * Build with named arguments: a redirect with `url:`, an error with `message:`.
 */
final class RequestOutcome
{
	public readonly bool $isRedirect;

	/**
	 * @param string $url Redirect target; empty for an error.
	 * @param string $message Error message for wp_die().
	 * @param int $status HTTP status to send before wp_die(); 0 leaves it to wp_die().
	 * @param bool $noCache Send no-cache headers with the redirect.
	 */
	public function __construct(
		public readonly string $url = '',
		public readonly string $message = '',
		public readonly int $status = 0,
		public readonly bool $noCache = false
	) {
		$this->isRedirect = '' !== $url;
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
