<?php

namespace Kirby\Garzelice\Newsletter;

use Kirby\Cms\App;
use Kirby\Cms\Block;
use Kirby\Cms\Blocks;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use League\HTMLToMarkdown\HtmlConverter;

/**
 * Turns the blocks of a page into markdown.
 *
 * The markdown is the body of the listmonk campaign, which renders it into
 * the HTML email clients can display. Everything that may end up in a
 * newsletter goes through this class: the blocks of a social media post, or
 * the blocks of any other page.
 *
 * Markdown is as far as the text goes. There is no layout, no design and
 * no compiler here – the campaign template of listmonk provides all of
 * that, which is why the newsletter works on a server without Node.js.
 *
 * Images are the one exception: markdown cannot express image sizing, so
 * every image is emitted as a raw `<img>` tag with the inline styles that
 * keep it inside the email. listmonk renders the campaign body with
 * goldmark in unsafe mode, which passes such html through untouched, and
 * inline styles survive in almost every mail client, unlike a `<style>`
 * block in the campaign template.
 *
 * The text of a block is stored as html by the writer field. That html is
 * converted, but only after every url inside it has been made absolute:
 * there is no html left afterwards to rewrite, and an email cannot load a
 * relative url.
 */
class Renderer
{
    protected array $options = [];

    protected HtmlConverter $markdown;

    public function __construct(
        protected App $kirby,
        array $options = []
    ) {
        $this->options = array_replace_recursive(
            $this->defaults(),
            (array)$kirby->option('garzelice.newsletter', []),
            $options
        );

        // the newsletter is sent to the public site, so images and links
        // need its base url – whatever host the Panel runs on
        if (empty($this->options['siteUrl']) === true) {
            $this->options['siteUrl'] = (string)$kirby->option('garzelice.listmonk.siteUrl', '');
        }

        $this->markdown = new HtmlConverter([
            // `## Heading` instead of underlining with `===`
            'header_style'    => 'atx',
            'suppress_errors' => true,
            // keep the text of tags that have no markdown equivalent,
            // such as the `<span>` of a bold word in the writer field
            'strip_tags'      => true,
            // an unsafe link lost its href above, so its text stays as
            // plain text instead of becoming an empty link
            'strip_placeholder_links' => true,
            'use_autolinks'   => false,
        ]);
    }

    /**
     * The markdown of a page, as it is sent to listmonk
     */
    public function page(Page $page): string
    {
        return $this->blocks($this->pageBlocks($page));
    }

    /**
     * The markdown of all blocks, in order
     */
    public function blocks(Blocks|array $blocks): string
    {
        if (is_array($blocks) === true) {
            $blocks = Blocks::factory($blocks);
        }

        $parts = [];

        foreach ($blocks as $block) {
            if ($block->isHidden() === true) {
                continue;
            }

            // one broken block must not keep the whole newsletter from
            // being created
            try {
                $markdown = $this->block($block);
            } catch (\Throwable) {
                continue;
            }

            if ($markdown !== '') {
                $parts[] = $markdown;
            }
        }

        return trim($this->trackLinks($this->images(implode("\n\n", $parts)))) . "\n";
    }

    /**
     * Appends listmonk's tracking marker to every outbound link
     *
     * A url with `@TrackLink` appended becomes a tracked redirect in the
     * email, which is how listmonk counts clicks. The marker is appended
     * only to http(s) urls: mailto:, tel: and fragment links would be
     * corrupted by it, and listmonk's own rewrite would not match them
     * anyway. listmonk runs that rewrite on the converted body, so the
     * marker works in markdown links and raw `<a>` tags alike.
     */
    protected function trackLinks(string $markdown): string
    {
        if ($this->option('trackLinks', true) !== true) {
            return $markdown;
        }

        $mark = static fn (string $url): string =>
            str_ends_with($url, '@TrackLink') ? $url : $url . '@TrackLink';

        // markdown links: [text](https://…)
        $markdown = preg_replace_callback(
            '/\]\((https?:\/\/[^)\s]+)\)/',
            fn (array $match): string => '](' . $mark($match[1]) . ')',
            $markdown
        ) ?? $markdown;

        // raw html links, such as the link around a linked image
        return preg_replace_callback(
            '/(href=")(https?:\/\/[^"]+)(")/',
            fn (array $match): string => $match[1] . $mark($match[2]) . $match[3],
            $markdown
        ) ?? $markdown;
    }

    /**
     * Replaces every markdown image that is left with a styled `<img>` tag
     *
     * The image, video and gallery blocks already emit raw html. Images
     * typed inside a text or markdown block only become markdown images
     * when the writer html is converted – those are turned into tags here,
     * after all blocks are done. A link around an image is kept.
     */
    protected function images(string $markdown): string
    {
        // a linked image, so the link survives around the tag
        $markdown = preg_replace_callback(
            '/\[!\[([^\]]*)\]\(([^)]+)\)\]\(([^)]+)\)/',
            fn (array $match): string =>
                '<a href="' . $this->esc($match[3]) . '">'
                . $this->imgTag($match[2], $match[1])
                . '</a>',
            $markdown
        ) ?? $markdown;

        // every other image that still looks like markdown
        return preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)]+)\)/',
            fn (array $match): string => $this->imgTag($match[2], $match[1]),
            $markdown
        ) ?? $markdown;
    }

    /**
     * The blocks of any page: the field given in the options (default:
     * `blocks`), or – for pages that name their content differently –
     * the field with the most blocks
     */
    public function pageBlocks(Page $page): Blocks
    {
        $content = $page->content();
        $name    = (string)$this->option('field', 'blocks');
        $field   = $content->get($name);

        if ($field->exists() === true) {
            return $field->toBlocks();
        }

        $found = new Blocks();

        foreach ($content->fields() as $candidate) {
            if ($candidate->key() === $name) {
                continue;
            }

            // not every field can be parsed as blocks
            try {
                $blocks = $candidate->toBlocks();
            } catch (\Throwable) {
                continue;
            }

            if ($blocks->count() > $found->count()) {
                $found = $blocks;
            }
        }

        return $found;
    }

    /**
     * The markdown of a single block
     *
     * Unknown block types are rendered like a text block, so a block type
     * this does not know yet still shows up in the newsletter.
     */
    public function block(Block $block): string
    {
        return match ($block->type()) {
            'heading'  => $this->heading($block),
            'image'    => $this->image($block),
            'video'    => $this->video($block),
            'quote'    => $this->quote($block),
            'code'     => $this->code($block),
            'gallery'  => $this->gallery($block),
            'line'     => '---',
            'markdown' => trim((string)$block->text()->value()),
            // the list field stores html (`<ul><li>…</li></ul>`), just
            // like the text of a text block
            default    => $this->html($block->text()->value()),
        };
    }

    /**
     * A block of text, stored as html by the writer field
     */
    public function html(mixed $html): string
    {
        if (is_array($html) === true) {
            $html = implode("\n", array_filter(array_map('strval', $html)));
        }

        $html = trim((string)$html);

        if ($html === '') {
            return '';
        }

        return trim($this->markdown->convert($this->links($html)));
    }

    /**
     * A heading block
     */
    protected function heading(Block $block): string
    {
        $level = (string)$block->level()->value();

        if (in_array($level, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) === false) {
            $level = 'h2';
        }

        $text = $this->html($block->text()->value());

        if ($text === '') {
            return '';
        }

        // a heading has to stay on one line, so the hashes only go in
        // front of the whole thing
        $text = trim((string)preg_replace('/\s*\n+\s*/u', ' ', $text));

        return str_repeat('#', (int)substr($level, 1)) . ' ' . $text;
    }

    /**
     * An image block: a file of the page or an image from the web,
     * optionally linked and captioned
     */
    protected function image(Block $block): string
    {
        $alt = trim((string)$block->alt()->value());
        $src = null;

        if ($file = $block->image()->toFile()) {
            $image = $this->file($file);
            $src   = $image['src'];

            if ($alt === '') {
                $alt = $image['alt'];
            }
        } else {
            // an image from an external url
            $src = $this->safeUrl((string)$block->src()->value());
        }

        if ($src === null) {
            return '';
        }

        $tag = $this->imgTag($src, $alt);

        if (($href = $this->link((string)$block->link()->toUrl())) !== null) {
            $tag = '<a href="' . $this->esc($href) . '">' . $tag . '</a>';
        }

        return $this->withCaption($tag, $block);
    }

    /**
     * A video block
     *
     * Markdown cannot embed a video, so it becomes a link. The poster of
     * the video makes that link clickable when there is one.
     */
    protected function video(Block $block): string
    {
        if ($file = $block->video()->toFile()) {
            $url = $this->absolute($file);
        } else {
            $url = $this->safeUrl((string)$block->url()->value());
        }

        if ($url === null) {
            return '';
        }

        if ($poster = $block->poster()->toFile()) {
            $image    = $this->file($poster);
            $markdown = '<a href="' . $this->esc($url) . '">'
                . $this->imgTag($image['src'], $image['alt'])
                . '</a>';
        } else {
            $markdown = '[Video ansehen](' . $url . ')';
        }

        return $this->withCaption($markdown, $block);
    }

    /**
     * A quote block
     */
    protected function quote(Block $block): string
    {
        $text = $this->html($block->text()->value());

        if ($text === '') {
            return '';
        }

        if ($citation = $this->html($block->citation()->value())) {
            $text .= "\n\n— " . $citation;
        }

        // every line of the quote carries the marker, blank lines too
        return implode("\n", array_map(
            fn (string $line): string => $line === '' ? '>' : '> ' . $line,
            explode("\n", $text)
        ));
    }

    /**
     * A code block
     */
    protected function code(Block $block): string
    {
        $code = trim((string)$block->code()->value());

        if ($code === '') {
            return '';
        }

        // only characters a language name may consist of, so that the
        // closing fence can never be broken out of
        $language = (string)preg_replace(
            '/[^a-z0-9#+\-.]/i',
            '',
            (string)$block->language()->value()
        );

        return '```' . $language . "\n" . $code . "\n```";
    }

    /**
     * A gallery block
     */
    protected function gallery(Block $block): string
    {
        $parts = [];

        foreach ($block->images()->toFiles() as $file) {
            $image   = $this->file($file);
            $parts[] = $this->imgTag($image['src'], $image['alt']);
        }

        return implode("\n\n", $parts);
    }

    /**
     * Appends the caption of a block below its markdown
     */
    protected function withCaption(string $markdown, Block $block): string
    {
        if ($caption = $this->html($block->caption()->value())) {
            $markdown .= "\n\n" . $caption;
        }

        return $markdown;
    }

    /**
     * An option of the renderer
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return A::get($this->options, $key, $default);
    }

    /**
     * A raw `<img>` tag for the email, with the styles that keep an image
     * inside its container
     *
     * Markdown cannot express image sizing, so every image of the
     * newsletter is emitted as html. listmonk renders the campaign body
     * with goldmark in unsafe mode, which passes the tag through into the
     * email, and the inline styles survive in almost every mail client,
     * unlike a `<style>` block in the campaign template.
     */
    public function imgTag(string $src, string $alt): string
    {
        // just like the markdown alt text, whitespace is collapsed
        $alt = trim((string)preg_replace('/\s+/u', ' ', $alt));

        return '<img src="' . $this->esc($src) . '" alt="' . $this->esc($alt) . '"'
            . ' style="max-width:100%;height:auto;" />';
    }

    /**
     * Escapes a value for html
     */
    public function esc(mixed $value): string
    {
        return Str::esc((string)$value, 'html');
    }

    /**
     * The base url Kirby currently generates urls with
     */
    public function currentBase(): string
    {
        $base = (string)$this->kirby->url('site');

        if ($base === '') {
            $base = (string)$this->kirby->environment()->baseUri()->toString();
        }

        return rtrim($base, '/');
    }

    /**
     * Absolute base url for everything that leaves the website
     */
    public function siteBase(): string
    {
        if (($base = (string)$this->option('siteUrl', '')) !== '') {
            return rtrim($base, '/');
        }

        return $this->currentBase();
    }

    /**
     * Makes a site url absolute on the configured public site.
     *
     * Whatever origin and base url Kirby currently works with is stripped
     * off first, so the `siteUrl` option always wins – the Panel may well
     * be reached through another host than the newsletter is sent from.
     */
    public function absoluteUrl(string $url): string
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
    public function absolute(File $file): string
    {
        return $this->absoluteUrl((string)$file->url());
    }

    /**
     * Only relative and http(s) urls may end up in the email, so that a
     * hand-written link can never introduce a `javascript:` or `data:` url
     */
    public function safeUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));

        if ($scheme === '' || in_array($scheme, ['http', 'https', 'mailto', 'tel'], true) === true) {
            return $url;
        }

        return null;
    }

    /**
     * Makes a link usable in an email: relative urls become absolute on the
     * public site, everything else is only checked
     */
    public function link(string $url): ?string
    {
        if (($url = $this->safeUrl($url)) === null) {
            return null;
        }

        // fragment links stay as they are
        if (str_starts_with($url, '#') === true) {
            return $url;
        }

        // everything with a scheme (http(s), mailto, tel) is left alone
        if (str_starts_with($url, '//') === true
            || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url) === 1
        ) {
            return $url;
        }

        return $this->absoluteUrl($url);
    }

    /**
     * Rewrites every link and image of a html fragment for the email
     *
     * This runs before the html is converted to markdown, while the urls
     * are still attributes that can be rewritten.
     */
    public function links(string $html): string
    {
        return preg_replace_callback(
            '#(href|src)=(["\'])(.*?)\2#i',
            function (array $match): string {
                $value = html_entity_decode($match[3]);
                $url   = $this->link($value);

                if ($url === null) {
                    // unsafe urls are dropped completely
                    return '';
                }

                return $match[1] . '=' . $match[2] . $this->esc($url) . $match[2];
            },
            $html
        ) ?? $html;
    }

    /**
     * Everything an image needs to know about a file
     */
    public function file(File $file): array
    {
        return [
            'alt' => (string)$file->alt()->value(),
            'src' => $this->absolute($file),
        ];
    }

    protected function defaults(): array
    {
        return [
            // absolute base for images and links of the newsletter
            'siteUrl' => '',
            // the content field to render, if it is not called `blocks`
            'field'   => 'blocks',
            // mark outbound links with listmonk's @TrackLink, so clicks
            // are counted
            'trackLinks' => true,
        ];
    }
}
