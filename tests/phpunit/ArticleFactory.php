<?php

/**
 * Builds PCC Article objects for tests.
 */

namespace Pantheon\ContentPublisher\Tests;

use PccPhpSdk\api\Response\Article;

final class ArticleFactory
{
	/**
	 * @param array<string, mixed> $overrides
	 */
	public static function make(array $overrides = []): Article
	{
		$article = new Article();
		$article->id = $overrides['id'] ?? 'doc-1';
		$article->slug = $overrides['slug'] ?? 'hello-world';
		$article->title = $overrides['title'] ?? 'Original Title';
		$article->content = $overrides['content'] ?? '<p>Body</p>';
		$article->tags = $overrides['tags'] ?? [];
		$article->metadata = array_key_exists('metadata', $overrides) ? $overrides['metadata'] : [];

		return $article;
	}
}
