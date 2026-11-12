<?php

namespace Kirby\Garzelice;

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Cms\User;
use Kirby\Toolkit\Dir;
use Throwable;

/**
 * Notification emails for workflow status changes of social posts
 *
 * - the review person hears about every status that waits on
 *   feedback or approval (`wartet_text_feedback`,
 *   `wartet_auf_visuelles_feedback`, `freigabe_offen`)
 * - the responsible person hears when the post is ready to post
 *   (`ready_to_post`)
 */
class PostStatusNotifications
{
	/**
	 * Workflow statuses that notify the review person
	 * (see the `workflow_status` options in post.yml)
	 */
	public const REVIEW = [
		'wartet_text_feedback',
		'wartet_auf_visuelles_feedback',
		'freigabe_offen',
	];

	/**
	 * Workflow statuses that notify the responsible person
	 */
	public const RESPONSIBLE = [
		'ready_to_post',
	];

	/**
	 * German labels of the workflow statuses, shared with the
	 * `workflowStatus` map in index.js
	 */
	public const LABELS = [
		'idee'                          => 'Idee',
		'nicht_begonnen'                => 'Nicht Begonnen',
		'in_bearbeitung'                => 'In Bearbeitung',
		'wartet_text_feedback'          => 'Wartet auf Text-Feedback',
		'wartet_auf_visuelles_feedback' => 'Wartet auf Visuelles Feedback',
		'freigabe_offen'                => 'Freigabe offen',
		'ready_to_post'                 => 'Ready to Post',
		'geplant'                       => 'Geplant',
		'veroeffentlicht'               => 'Veröffentlicht',
	];

	/**
	 * Entry point for the `page.update:after` hook
	 */
	public static function dispatch(Page $newPage, Page $oldPage): void
	{
		if ($newPage->intendedTemplate()->name() !== 'post') {
			return;
		}

		$status = $newPage->workflow_status()->value();

		// the hook fires on every save, so only actual changes
		// of the workflow status may trigger a notification
		if ($status === $oldPage->workflow_status()->value()) {
			return;
		}

		if (in_array($status, self::REVIEW, true) === true) {
			self::notify(
				$newPage,
				$newPage->content()->get('user_review')->toUsers()->first(),
				$status
			);
		}

		if (in_array($status, self::RESPONSIBLE, true) === true) {
			self::notify(
				$newPage,
				$newPage->content()->get('user_responsible')->toUsers()->first(),
				$status
			);
		}
	}

	/**
	 * Sends the notification email to a single user; does nothing
	 * without a user, without an email address, or when the user
	 * made the change themselves
	 */
	protected static function notify(
		Page $page,
		User|null $user,
		string $status
	): void {
		if (
			$user === null ||
			$user->email() === '' ||
			$user->email() === null
		) {
			return;
		}

		$kirby = App::instance();
		$actor = $kirby->user();

		// nobody needs an email about a change they just made
		if ($actor?->email() === $user->email()) {
			return;
		}

		$label = self::LABELS[$status] ?? $status;

		try {
			$kirby->email([
				'from'     => self::from(),
				'fromName' => self::fromName(),
				'to'       => $user->email(),
				'subject'  => '„' . $page->title()->value() . '“: ' . $label,
				'template' => 'post-status',
				'data'     => [
					'actor'     => $actor?->nameOrEmail()->toString(),
					'post'      => $page->title()->value(),
					'recipient' => $user->nameOrEmail()->toString(),
					'status'    => $label,
					'url'       => $page->panel()->url(),
				],
			]);
		} catch (Throwable $e) {
			// a failed notification must never break saving the post
			self::log($kirby, $e->getMessage());
		}
	}

	/**
	 * Sender address of the notification emails, from the
	 * `garzelice.notifications` option with the listmonk sender
	 * as fallback
	 */
	protected static function from(): string|null
	{
		$kirby = App::instance();

		return $kirby->option('garzelice.notifications.from') ??
			$kirby->option('garzelice.listmonk.fromEmail');
	}

	/**
	 * Sender name of the notification emails
	 */
	protected static function fromName(): string
	{
		$kirby = App::instance();

		return $kirby->option('garzelice.notifications.fromName') ??
			$kirby->option('garzelice.listmonk.fromName', 'Garzelice');
	}

	/**
	 * Failed emails are logged instead of thrown, so a broken SMTP
	 * connection cannot block saving posts
	 */
	protected static function log(App $kirby, string $message): void
	{
		$root = $kirby->root('logs') . '/garzelice-social';

		try {
			Dir::make($root);
			file_put_contents(
				$root . '/notifications.log',
				date('c') . ' ' . $message . PHP_EOL,
				FILE_APPEND
			);
		} catch (Throwable) {
			// without a writable log there is nothing left to do
		}
	}
}
