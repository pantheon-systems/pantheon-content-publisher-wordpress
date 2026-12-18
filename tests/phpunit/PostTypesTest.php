<?php

/**
 * Tests for the post types offered for publishing.
 */

namespace Pantheon\ContentPublisher\Tests;

use Pantheon\ContentPublisher\PostTypes;
use WP_UnitTestCase;

class PostTypesTest extends WP_UnitTestCase
{
	private PostTypes $postTypes;

	public function setUp(): void
	{
		parent::setUp();
		$this->postTypes = new PostTypes();
		register_post_type('cpub_private', ['public' => false]);
		register_post_type('cpub_book', ['public' => true, 'labels' => ['singular_name' => 'Book']]);
	}

	public function tearDown(): void
	{
		unregister_post_type('cpub_private');
		unregister_post_type('cpub_book');
		parent::tearDown();
	}

	public function testAvailableListsPublicTypesWithoutAttachments(): void
	{
		$names = array_column($this->postTypes->getAvailable(), 'name');

		$this->assertContains('post', $names);
		$this->assertContains('page', $names);
		$this->assertContains('cpub_book', $names);
		$this->assertNotContains('attachment', $names);
		$this->assertNotContains('cpub_private', $names);
	}

	public function testAvailableUsesSingularLabel(): void
	{
		$book = current(array_filter($this->postTypes->getAvailable(), static fn($t) => $t['name'] === 'cpub_book'));

		$this->assertSame('Book', $book['label']);
	}

	public function testIsValid(): void
	{
		$this->assertTrue($this->postTypes->isValid('post'));
		$this->assertTrue($this->postTypes->isValid('cpub_book'));
		$this->assertFalse($this->postTypes->isValid('attachment'));
		$this->assertFalse($this->postTypes->isValid('cpub_private'));
		$this->assertFalse($this->postTypes->isValid('missing'));
	}

	public function testValidatedFallsBack(): void
	{
		$this->assertSame('page', $this->postTypes->validated('page'));
		$this->assertSame('post', $this->postTypes->validated('missing'));
		$this->assertSame('page', $this->postTypes->validated('missing', 'page'));
	}
}
