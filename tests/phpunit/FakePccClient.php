<?php

/**
 * PCC client that answers from canned responses instead of calling the PCC API.
 */

namespace Pantheon\ContentPublisher\Tests;

use PccPhpSdk\core\PccClient;
use PccPhpSdk\core\PccClientConfig;
use PccPhpSdk\core\Query\QueryInterface;

class FakePccClient extends PccClient
{
	public PccClientConfig $config;

	/** @var array<int, array<string, mixed>> Decoded request bodies, in order. */
	public array $requests = [];

	/** @var callable(array<string, mixed>): string */
	private $responder;

	/**
	 * @param callable(array<string, mixed>): string $responder Takes the decoded request body, returns JSON.
	 */
	public function __construct(PccClientConfig $config, callable $responder)
	{
		parent::__construct($config);
		$this->config = $config;
		$this->responder = $responder;
	}

	public function executeQuery(QueryInterface $query): mixed
	{
		$body = json_decode($query->toRequestBody(), true);
		$this->requests[] = $body;

		return ($this->responder)($body);
	}
}
