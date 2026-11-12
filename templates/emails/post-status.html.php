<?php

/**
 * HTML email template for post workflow status
 * notifications (`Kirby\Garzelice\PostStatusNotifications`)
 *
 * @var string $actor     name of the person who changed the status
 * @var string $post      title of the post
 * @var string $recipient name of the addressed person
 * @var string $status    new workflow status label
 * @var string $url       absolute panel URL of the post
 */
?><!doctype html>
<html lang="de">
<head>
	<meta charset="utf-8">
</head>
<body style="margin: 0; padding: 24px; background: #f4f4f4; font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1e1e1e;">
	<div style="max-width: 480px; margin: 0 auto; background: #ffffff; border-radius: 6px; padding: 24px; border: 1px solid #e4e4e4;">
		<p style="margin: 0 0 16px;">Hallo <?= $recipient ?>,</p>

		<p style="margin: 0 0 16px;">
			der Post <strong>„<?= $post ?>“</strong> hat einen neuen Status:
		</p>

		<p style="margin: 0 0 16px;">
			<span style="display: inline-block; background: #ececec; border-radius: 4px; padding: 6px 12px; font-size: 14px;">
				<span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #6b6b6b; margin-right: 6px;"></span><?= $status ?>
			</span>
		</p>

		<p style="margin: 0 0 24px; color: #6b6b6b; font-size: 13px;">
			Geändert von: <?= $actor ?>
		</p>

		<p style="margin: 0;">
			<a href="<?= $url ?>" style="display: inline-block; background: #1e1e1e; color: #ffffff; text-decoration: none; border-radius: 4px; padding: 10px 16px; font-size: 14px;">Im Panel ansehen</a>
		</p>
	</div>
</body>
</html>
