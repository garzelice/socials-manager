# Kirby Socials Manager

A Kirby CMS Panel plugin for managing social media posts.

## Platforms

- Instagram
- Telegram
- Newsletter (Listmonk)
- Kirby of course, and thus RSS feeds etc.

## Features

With this plugin, you can plan social media posts, have a review process, write comments about it, and compose the post itself. You can also overwrite the post for specific platforms, and then automatically distribute to certain platforms, or copy/download captions and media for others.

## Development

Node is only needed when the Panel code changes (Node.js 24 or newer, the
version kirbyup 4 is built for):

```sh
cd site/plugins/garzelice-social
pnpm install          # once
pnpm run dev          # runs the Panel from a dev server with hot reload
pnpm run build        # writes index.js and index.css
pnpm run typecheck    # vue-tsc over panel/
```

## Tests

```
php site/plugins/garzelice-social/tests/campaign.php
php site/plugins/garzelice-social/tests/telegram.php
```

A plain PHP script with no framework behind it (there is no test runner in this
project) that runs the client against a fake transport: no listmonk instance has
to be reachable and no campaign is created, sent or deleted. It asserts the
exact shape of what would go over the wire – paths, payload keys, request order –
and the campaign link the send button opens. The Telegram script also checks
that a video block sends its video (not its poster), that mixed photo/video
groups keep their types, and that the zip export keeps `.jpg` / `.mp4`
extensions. Both scripts exit non-zero on the first wrong check, so they can
sit in a deploy step.
