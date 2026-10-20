<?php

namespace Kirby\Garzelice;

use Kirby\Cms\Block;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Toolkit\Str;

/**
 * Turns a social media post into a listmonk campaign draft.
 *
 * The composer blocks become the HTML body of the email. The rendering is done
 * here instead of reusing the site snippets, because email clients need
 * absolute image URLs, inline-friendly markup and no `<video>` elements.
 */
class Newsletter
{
    public function __construct(
        protected Page $page,
        protected array $options = []
    ) {
    }

    /**
     * Creates the draft campaign in listmonk and returns the data of the
     * campaign, including the admin URL to review and send it.
     */
    public function createCampaign(): array
    {
        $response = $this->request('POST', '/api/campaigns', [
            'name'          => $this->page->title()->value(),
            'subject'       => $this->page->title()->value(),
            'from_email'    => $this->options['fromEmail'],
            'from_name'     => $this->options['fromName'] ?? '',
            'list_ids'      => array_values((array)$this->options['listIds']),
            'type'          => 'standard',
            'template_type' => 'rich',
            'body'          => $this->html(),
            'status'        => 'draft',
        ]);

        $campaign = $response['data'] ?? null;

        if (is_array($campaign) === false) {
            throw new \Exception('listmonk did not return a campaign');
        }

        return [
            'url'     => $campaign['admin_url'] ?? null,
            'title'   => $this->page->title()->value(),
            'subject' => $campaign['subject'] ?? null,
        ];
    }

    /**
     * The rendered email body
     */
    public function html(): string
    {
        $body = [];

        foreach ($this->page->blocks()->toBlocks() as $block) {
            if ($block->isHidden() === true) {
                continue;
            }

            if ($html = $this->renderBlock($block)) {
                $body[] = $html;
            }
        }

        return implode("\n", $body);
    }

    /**
     * The base url Kirby currently generates urls with
     */
    protected function currentBase(): string
    {
        $base = (string)$this->page->kirby()->url('site');

        if ($base === '') {
            $base = (string)$this->page->kirby()->environment()->baseUri()->toString();
        }

        return rtrim($base, '/');
    }

    /**
     * Absolute base url for everything that leaves the website
     */
    protected function siteBase(): string
    {
        if (($base = (string)($this->options['siteUrl'] ?? '')) !== '') {
            return rtrim($base, '/');
        }

        return $this->currentBase();
    }

    /**
     * Makes a site url absolute on the configured public site.
     *
     * Whatever origin and base url Kirby currently works with is stripped off
     * first, so the `siteUrl` option always wins – the Panel may well be
     * reached through another host than the newsletter is sent from.
     */
    protected function absoluteUrl(string $url): string
    {
        $url  = trim($url);
        $site = $this->currentBase();

        if ($site !== '' && str_starts_with($url, $site) === true) {
            $url = substr($url, strlen($site));
        } else {
            // drop scheme and host, keep path, query and fragment
            $url = preg_replace('#^[a-z][a-z0-9+.\-]*://[^/]*#i', '', $url) ?? '';
        }

        return $this->siteBase() . '/' . ltrim($url, '/');
    }

    /**
     * Absolute URL for a file, so images work outside of the website
     */
    protected function absolute(File $file): string
    {
        return $this->absoluteUrl((string)$file->url());
    }

    /**
     * Image width, or `0` when it cannot be read – so that one broken
     * file never keeps the whole email from being created
     */
    protected function width(File $file): int
    {
        try {
            return (int)$file->width();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * A `<width>` attribute for an image, omitted when the width is unknown
     */
    protected function widthAttribute(File $file): string
    {
        if (($width = $this->width($file)) > 0) {
            return ' width="' . $width . '"';
        }

        return '';
    }

    /**
     * Only relative and http(s) urls may end up in the email, so that a
     * hand-written link can never introduce a `javascript:` or `data:` url
     */
    protected function safeUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));

        if ($scheme === '' || in_array($scheme, ['http', 'https'], true) === true) {
            return $url;
        }

        return null;
    }

    protected function renderBlock(Block $block): string
    {
        // one broken block must not keep the whole newsletter from working
        try {
            return $this->block($block);
        } catch (\Throwable $e) {
            if ($this->page->kirby()->option('debug') === true) {
                return '<p>Block error: ' . Str::esc($e->getMessage(), 'html')
                    . ' in block type: ' . Str::esc($block->type(), 'html') . '</p>';
            }

            return '';
        }
    }

    protected function block(Block $block): string
    {
        return match ($block->type()) {
            'heading' => $this->renderHeading($block),
            'image'   => $this->renderImage($block),
            'list'    => $this->renderList($block),
            'video'   => $this->renderVideo($block),
            default   => $this->renderText($block),
        };
    }

    protected function renderHeading(Block $block): string
    {
        $text = trim((string)$block->text()->value());

        if ($text === '') {
            return '';
        }

        // the level comes from a select with h1–h6; never let an unexpected
        // value become part of the tag itself
        $level = (string)$block->level()->or('h2')->value();

        if (preg_match('/^h[1-6]$/', $level) !== 1) {
            $level = 'h2';
        }

        return "<{$level}>{$text}</{$level}>";
    }

    protected function renderImage(Block $block): string
    {
        $file = $block->image()->toFile();

        if ($file === null) {
            // an image from an external url
            if ($src = $this->safeUrl((string)$block->src()->value())) {
                return $this->figure(
                    '<img src="' . Str::esc($src, 'html') . '" alt="">',
                    $block
                );
            }

            return '';
        }

        $alt = (string)$block->alt()->or($file->alt())->value();
        $img = '<img src="' . Str::esc($this->absolute($file), 'html')
            . '" alt="' . Str::esc($alt, 'html') . '"'
            . $this->widthAttribute($file) . '>';

        if ($link = $this->safeUrl((string)$block->link()->toUrl())) {
            $img = '<a href="' . Str::esc($link, 'html') . '">' . $img . '</a>';
        }

        return $this->figure($img, $block);
    }

    protected function renderList(Block $block): string
    {
        $value = $block->text()->value();

        // the list field stores sanitized html (`<ul><li>…</li></ul>`)
        if (is_string($value) === true) {
            return trim($value);
        }

        // defensive fallback: some form states hand the items over as an array
        if (is_array($value) === true) {
            $items = [];

            foreach ($value as $item) {
                $item = trim((string)$item);

                if ($item !== '') {
                    $items[] = '<li>' . Str::esc($item, 'html') . '</li>';
                }
            }

            if ($items === []) {
                return '';
            }

            return '<ul>' . implode('', $items) . '</ul>';
        }

        return '';
    }

    protected function renderText(Block $block): string
    {
        $text = trim((string)$block->text()->value());

        if ($text === '') {
            return '';
        }

        // the writer field of text and heading blocks already stores html
        if (str_contains($text, '<') === true) {
            return $text;
        }

        return '<p>' . Str::esc($text, 'html') . '</p>';
    }

    /**
     * Videos cannot play inside emails, so the newsletter shows the poster
     * and links to the published post instead.
     */
    protected function renderVideo(Block $block): string
    {
        $poster = $block->poster()->toFile();

        if ($poster === null) {
            return '';
        }

        $label = $this->page->title()->value();

        $img = '<img src="' . Str::esc($this->absolute($poster), 'html')
            . '" alt="' . Str::esc($label, 'html') . '"'
            . $this->widthAttribute($poster) . '>';

        // the video itself cannot play inside an email, so the poster
        // links to the published post instead
        $url = $this->safeUrl($this->absoluteUrl((string)$this->page->url()));

        if ($url === null) {
            return $this->figure($img, $block);
        }

        return $this->figure(
            '<a href="' . Str::esc($url, 'html') . '">' . $img . '</a>',
            $block
        );
    }

    /**
     * The caption is a writer field, so it already is html
     */
    protected function figure(string $content, Block $block): string
    {
        $caption = (string)$block->caption()->value();

        if (trim($caption) !== '') {
            return '<figure>' . $content . '<figcaption>' . $caption . '</figcaption></figure>';
        }

        return '<figure>' . $content . '</figure>';
    }

    /**
     * Calls the listmonk API
     */
    protected function request(string $method, string $path, array $data = []): array
    {
        $url   = rtrim((string)$this->options['url'], '/') . $path;
        $token = (string)$this->options['token'];

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Token ' . $token,
                'Content-Type: application/json',
            ],
        ]);

        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_error($ch);

        curl_close($ch);

        if ($body === false) {
            throw new \Exception('listmonk request failed: ' . $error);
        }

        $decoded = json_decode((string)$body, true);

        if ($status >= 400) {
            $message = $decoded['error'] ?? $decoded['message'] ?? $body;

            throw new \Exception('listmonk responded with ' . $status . ': ' . $message);
        }

        return is_array($decoded) ? $decoded : [];
    }
}
