<?php

namespace Kirby\Garzelice;

use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Exception\InvalidArgumentException;

/**
 * Drag & drop ordering for the posts table
 *
 * The table sorts by the invisible `sortKey()` of each post: the
 * `sort_key` content value when the post was dragged in the table,
 * otherwise the post date. The key is a timestamp, so a dropped
 * post gets a key right between its two new neighbours. Newest
 * dates come first, posts without a date at the very bottom.
 */
class PostOrder
{
	/**
	 * All posts that are not published yet, in their current order
	 * (the same selection as the `posts` field on the Posts page)
	 */
	public static function open(Page $posts): Pages
	{
		return $posts
			->childrenAndDrafts()
			->filter(fn (Page $post): bool =>
				// `isListable()` mirrors the list field's collector, so
				// the drop index from the Panel matches this list even
				// if a post is hidden or inaccessible
				$post->isListable() &&
				$post->intendedTemplate()->name() === 'post' &&
				$post->workflow_status()->value() !== 'veroeffentlicht'
			)
			->sort(
				fn (Page $post): float => $post->sortKeyValue(),
				'desc',
				SORT_NUMERIC
			);
	}

	/**
	 * Moves the post to the given position in the open list and
	 * stores a new sort key between its neighbours. Returns the key.
	 */
	public static function move(Page $page, int $index): float
	{
		$posts = $page->parent();

		if ($posts === null) {
			throw new InvalidArgumentException('The post has no parent page');
		}

		$open = static::open($posts);
		$ids  = $open->keys();
		$from = array_search($page->id(), $ids, true);

		// the given page might be an outdated object (e.g. a previous
		// call in the same request already updated it), and outdated
		// content is immutable; work with the current one from the list
		$page = $open->get($page->id()) ?? $page;

		if ($from === false) {
			throw new InvalidArgumentException('The post is not part of the open posts');
		}

		// move the post within the list of ids and rebuild the
		// collection in the dropped order
		array_splice($ids, $from, 1);
		$index = max(0, min($index, count($ids)));
		array_splice($ids, $index, 0, [$page->id()]);

		$pages = [];

		foreach ($ids as $id) {
			$pages[$id] = $open->get($id);
		}

		$prev = $index > 0 ? $pages[$ids[$index - 1]] : null;
		$next = $index < count($ids) - 1 ? $pages[$ids[$index + 1]] : null;

		$prevKey = $prev?->sortKeyValue();
		$nextKey = $next?->sortKeyValue();

		// no space left between the neighbours:
		// spread the whole list out again
		if (
			$prev !== null &&
			$next !== null &&
			abs($prevKey - $nextKey) < 0.00001
		) {
			return static::reseed($ids, $pages, $page->id());
		}

		// keys are ordered newest first, so a drop at the top needs
		// a key above the current first post and a drop at the bottom
		// one below the current last post
		$key = match (true) {
			$prev !== null && $next !== null => ($prevKey + $nextKey) / 2,
			$next !== null                  => $nextKey + 3600,
			$prev !== null                  => $prevKey - 3600,
			default                         => (float)time(),
		};

		$page->update(['sort_key' => sprintf('%.6F', $key)], null, false);

		return $key;
	}

	/**
	 * Reassigns sort keys for the whole list, an hour apart, so
	 * there is room to drop posts between them again. Keys go down
	 * from the first post because the table sorts newest first.
	 *
	 * @param list<string> $ids
	 * @param array<string, Page> $pages
	 */
	protected static function reseed(array $ids, array $pages, string $current): float
	{
		$base = $pages[$ids[0]]->sortKeyValue();
		$key  = $base;

		foreach ($ids as $position => $id) {
			$value = $base - ($position * 3600);

			$pages[$id]->update(
				['sort_key' => sprintf('%.6F', $value)],
				null,
				false
			);

			if ($id === $current) {
				$key = $value;
			}
		}

		return $key;
	}
}
