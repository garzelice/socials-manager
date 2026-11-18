<?php

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Cms\User;
use Kirby\Garzelice\PostOrder;
use Kirby\Garzelice\PostStatusNotifications;
use Kirby\Http\Response;

require_once __DIR__ . '/src/bootstrap.php';

/**
 * The tab the Panel currently shows for a page.
 *
 * Kirby navigates to `…/?tab=name` when a tab is opened and computes the view
 * props (including the view buttons) for that request, so the query tells us
 * which tab is active. Without a `tab` param the first tab of the blueprint is
 * the active one.
 */
function garzelice_social_tab(Page $page): string
{
    $blueprint = $page->blueprint();
    $tab       = $page->kirby()->request()->get('tab');

    if ($tab !== null && $blueprint->tab($tab) !== null) {
        return $tab;
    }

    // Kirby 5 returned the first tab as an array, Kirby 6 as
    // `Kirby\Blueprint\Tab` object with a `name()` method
    return $blueprint->tab()?->name() ?? '';
}

/**
 * The config of the "copy the caption/message text" action. Shared by
 * the standalone button on the instagram tab and the menu of the
 * telegram button, so the label exists only once.
 */
function garzelice_social_copy_action(string $channel): array
{
    return [
        'icon'    => 'copy',
        'text'    => $channel === 'instagram'
            ? 'Caption kopieren'
            : 'Text kopieren',
        'channel' => $channel,
    ];
}

/**
 * The config of the "download the media" action, shared the same way
 */
function garzelice_social_download_action(Page $page, string $channel): array
{
    return [
        'icon'    => 'download',
        'text'    => 'Medien laden',
        'channel' => $channel,
        'page'    => $page->id(),
    ];
}

/**
 * View buttons for the social media post: different ones per tab.
 *
 * A button definition may return `null` to not render a button at all, which
 * is how the buttons are kept off the tabs they don't belong to.
 */
function garzelice_social_buttons(): array
{
    return [
        'newsletter-preview' => function (Page $page) {
            if ($page->intendedTemplate()->name() !== 'post') {
                return null;
            }

            if (garzelice_social_tab($page) !== 'composer') {
                return null;
            }

            return [
                'component' => 'k-newsletter-preview-view-button',
                'icon'      => 'preview',
                'text'      => 'Email-Vorschau',
                'page'      => $page->id(),
            ];
        },

        'newsletter' => function (Page $page) {
            if ($page->intendedTemplate()->name() !== 'post') {
                return null;
            }

            if (garzelice_social_tab($page) !== 'composer') {
                return null;
            }

            return [
                'component' => 'k-newsletter-view-button',
                'icon'      => 'email',
                'text'      => 'Newsletter senden',
                'page'      => $page->id(),
            ];
        },

        'newsletter-test' => function (Page $page) {
            if ($page->intendedTemplate()->name() !== 'post') {
                return null;
            }

            if (garzelice_social_tab($page) !== 'composer') {
                return null;
            }

            return [
                'component' => 'k-newsletter-test-view-button',
                'icon'      => 'bolt',
                'text'      => 'Testmail senden',
                'page'      => $page->id(),
            ];
        },

        'copy-text' => function (Page $page) {
            if ($page->intendedTemplate()->name() !== 'post') {
                return null;
            }

            $channel = garzelice_social_tab($page);

            if ($channel !== 'instagram') {
                return null;
            }

            return [
                'component' => 'k-copy-text-view-button',
                ...garzelice_social_copy_action($channel),
            ];
        },

        'download-media' => function (Page $page) {
            if ($page->intendedTemplate()->name() !== 'post') {
                return null;
            }

            $channel = garzelice_social_tab($page);

            if ($channel !== 'instagram') {
                return null;
            }

            return [
                'component' => 'k-download-media-view-button',
                ...garzelice_social_download_action($page, $channel),
            ];
        },

        'telegram-send' => function (Page $page) {
            if ($page->intendedTemplate()->name() !== 'post') {
                return null;
            }

            if (garzelice_social_tab($page) !== 'telegram') {
                return null;
            }

            return [
                'component' => 'k-telegram-send-view-button',
                'icon'      => 'plane',
                'text'      => 'Telegram senden',
                'page'      => $page->id(),
                'channel'   => 'telegram',
                'copy'      => garzelice_social_copy_action('telegram'),
                'download'  => garzelice_social_download_action($page, 'telegram'),
            ];
        },
    ];
}

/**
 * The listmonk connection for the newsletter buttons of a post.
 *
 * The options come from `garzelice.listmonk`, so a missing option is
 * reported as such instead of failing somewhere in the request.
 */
function garzelice_newsletter(Page $page): \Kirby\Garzelice\Newsletter
{
    return new \Kirby\Garzelice\Newsletter(
        $page,
        (array)App::instance()->option('garzelice.listmonk', [])
    );
}

/**
 * The Telegram group connection for the send button on the telegram
 * tab of a post.
 *
 * The options come from `garzelice.telegram`, so a missing option is
 * reported as such instead of failing somewhere in the request.
 */
function garzelice_telegram(Page $page): \Kirby\Garzelice\Telegram
{
    return new \Kirby\Garzelice\Telegram(
        $page,
        (array)App::instance()->option('garzelice.telegram', [])
    );
}

Kirby::plugin('garzelice/social', [
    'fields' => [
        'posts-list' => 'Kirby\Garzelice\PostsListField',
        'social-overwrite' => 'Kirby\Garzelice\SocialOverwriteField',
        'instagram-preview' => 'Kirby\Garzelice\InstagramPreviewField',
        'telegram-preview' => 'Kirby\Garzelice\TelegramPreviewField',
        'sort-key-reset' => 'Kirby\Garzelice\SortKeyResetField'
    ],

    'areas' => [
        'social' => fn () => [
            'buttons' => garzelice_social_buttons(),
        ],
    ],

    'hooks' => [
        'page.update:after' => function ($newPage, $oldPage) {
            PostStatusNotifications::dispatch($newPage, $oldPage);
        },
    ],

    'templates' => [
        // email templates for the workflow status notifications
        // (text + html), see `templates/emails/post-status.php`
        'emails/post-status'      => __DIR__ . '/templates/emails/post-status.php',
        'emails/post-status.html' => __DIR__ . '/templates/emails/post-status.html.php',
    ],

    'api' => [
        'routes' => [
            [
                'pattern' => 'garzelice-social/sort',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));
                    $index = $input['index'] ?? null;

                    if (
                        $page === null ||
                        $page->intendedTemplate()->name() !== 'post' ||
                        $page->parent()?->id() !== 'posts' ||
                        is_numeric($index) === false ||
                        (int)$index < 0
                    ) {
                        return Response::json(['message' => 'Invalid request'], 400);
                    }

                    try {
                        return Response::json([
                            'page'    => $page->id(),
                            'sortKey' => PostOrder::move($page, (int)$index),
                        ]);
                    } catch (\Kirby\Exception\PermissionException $e) {
                        return Response::json(['message' => $e->getMessage()], 403);
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 400);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/unsort',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if (
                        $page === null ||
                        $page->intendedTemplate()->name() !== 'post' ||
                        $page->parent()?->id() !== 'posts'
                    ) {
                        return Response::json(['message' => 'Invalid request'], 400);
                    }

                    try {
                        // `null` removes the field from the content, so
                        // the post sorts by its date again
                        $page->update(['sort_key' => null]);

                        return Response::json([
                            'page'    => $page->id(),
                            'sortKey' => null,
                        ]);
                    } catch (\Kirby\Exception\PermissionException $e) {
                        return Response::json(['message' => $e->getMessage()], 403);
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 400);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/media',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));
                    $files = $input['files'] ?? [];
                    $channel = (string)($input['channel'] ?? '');

                    if ($page === null || $page->intendedTemplate()->name() !== 'post') {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    if (in_array($channel, ['instagram', 'telegram'], true) === false) {
                        return Response::json(['message' => 'Invalid channel'], 400);
                    }

                    if (is_array($files) === false || count($files) === 0) {
                        return Response::json(['message' => 'No files'], 400);
                    }

                    // only accept files that actually belong to this post, in
                    // the order the panel sent them; the panel identifies
                    // files by their uuid
                    $media = [];

                    foreach ($files as $uuid) {
                        if (is_string($uuid) === false) {
                            continue;
                        }

                        $file = $kirby->file(trim($uuid));

                        if ($file === null || $file->parent()?->id() !== $page->id()) {
                            continue;
                        }

                        $media[] = $file;
                    }

                    if (count($media) === 0) {
                        return Response::json(['message' => 'No files'], 400);
                    }

                    $zip = new \Kirby\Garzelice\MediaZip(
                        $page,
                        $media,
                        channel: $channel
                    );

                    try {
                        return $zip->response();
                    } finally {
                        $zip->cleanup();
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/newsletter/preview',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if ($page === null) {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    try {
                        // listmonk renders the markdown with its own
                        // engine and wraps it in the campaign template,
                        // so the preview comes from listmonk and shows
                        // what the email will actually look like
                        return Response::json(garzelice_newsletter($page)->preview());
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 502);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/newsletter/lists',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if ($page === null || $page->intendedTemplate()->name() !== 'post') {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    try {
                        return Response::json([
                            'lists' => garzelice_newsletter($page)->lists(),
                            // whether the send button starts the delivery
                            // right away, so the dialog can be labelled
                            'send'  => garzelice_newsletter($page)->option('send', false) === true,
                        ]);
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 502);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/newsletter',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if ($page === null || $page->intendedTemplate()->name() !== 'post') {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    // the lists are chosen in the panel, never configured:
                    // a hardcoded list would send the newsletter to the
                    // wrong people one day
                    $lists = $input['lists'] ?? [];

                    if (is_array($lists) === false || $lists === []) {
                        return Response::json(['message' => 'No list chosen'], 400);
                    }

                    try {
                        return Response::json(garzelice_newsletter($page)->send($lists));
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 502);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/newsletter/test',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if ($page === null || $page->intendedTemplate()->name() !== 'post') {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    // the test goes to whoever is logged in, so there is
                    // nothing to pick and no way to send it somewhere else
                    $email = $kirby->user()?->email();

                    if (empty($email) === true) {
                        return Response::json(['message' => 'No email address for the current user'], 400);
                    }

                    try {
                        return Response::json(garzelice_newsletter($page)->test($email));
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 502);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/telegram/preview',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if ($page === null || $page->intendedTemplate()->name() !== 'post') {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    try {
                        return Response::json(garzelice_telegram($page)->preview());
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 502);
                    }
                },
            ],

            [
                'pattern' => 'garzelice-social/telegram/send',
                'method'  => 'POST',
                'action'  => function () {
                    $kirby = App::instance();
                    $input = $kirby->request()->body()->toArray();
                    $page  = $kirby->page(trim((string)($input['page'] ?? ''), '/'));

                    if ($page === null || $page->intendedTemplate()->name() !== 'post') {
                        return Response::json(['message' => 'Invalid page'], 400);
                    }

                    try {
                        $sent = garzelice_telegram($page)->send();

                        // the post went out, so the published toggle
                        // follows. A failed toggle is not worth failing
                        // over – the post is in the group either way
                        $published = true;

                        try {
                            $page->update(['telegram_published' => true]);
                        } catch (\Throwable) {
                            $published = false;
                        }

                        return Response::json($sent + ['published' => $published]);
                    } catch (\Throwable $e) {
                        return Response::json(['message' => $e->getMessage()], 502);
                    }
                },
            ],
        ],
    ],
]);
