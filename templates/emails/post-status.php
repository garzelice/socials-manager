<?php

/**
 * Plain-text email template for post workflow status
 * notifications (`Kirby\Garzelice\PostStatusNotifications`)
 *
 * @var string $actor     name of the person who changed the status
 * @var string $post      title of the post
 * @var string $recipient name of the addressed person
 * @var string $status    new workflow status label
 * @var string $url       absolute panel URL of the post
 */
?>Hallo <?= $recipient ?>,

der Post „<?= $post ?>“ hat einen neuen Status:

    <?= $status ?>

Geändert von: <?= $actor ?>

Im Panel ansehen:
<?= $url ?>
