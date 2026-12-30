<?php

/**
 * Replaces WordPress HTTP requests (wp_remote_*) with canned responses.
 */

namespace Pantheon\ContentPublisher\Tests;

trait FakeHttp
{
	/** @var array<int, array{url: string, args: array}> Requests made since fakeHttp() was called. */
	protected array $httpRequests = [];

	/**
	 * Answer every HTTP request with $responder($url, $args), which returns a response array or WP_Error.
	 *
	 * @param callable(string, array): (array|\WP_Error) $responder
	 */
	protected function fakeHttp(callable $responder): void
	{
		add_filter('pre_http_request', function ($pre, $args, $url) use ($responder) {
			$this->httpRequests[] = ['url' => $url, 'args' => $args];
			$response = $responder($url, $args);

			// Streamed downloads (download_url) read the body from the file WordPress asked for.
			if (is_array($response) && !empty($args['stream']) && !empty($args['filename'])) {
				file_put_contents($args['filename'], $response['body']);
			}

			return $response;
		}, 10, 3);
	}

	/**
	 * A wp_remote_* style response.
	 */
	protected static function httpResponse(int $status, string $body = ''): array
	{
		$raw = new \WpOrg\Requests\Response();
		$raw->status_code = $status;
		$raw->body = $body;

		return [
			'headers' => [],
			'body' => $body,
			'response' => ['code' => $status, 'message' => get_status_header_desc($status)],
			'cookies' => [],
			'filename' => null,
			'http_response' => new \WP_HTTP_Requests_Response($raw),
		];
	}
}
