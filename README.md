# garzelice/social

Panel buttons for the composer tab of a post (copying the text for Instagram
and Telegram, downloading the media), and a newsletter that turns the blocks
of a post into a [listmonk](https://listmonk.app) campaign.

## Newsletter

The newsletter is **markdown**. The blocks of a post are converted to markdown
and handed to listmonk with `content_type: "markdown"`. listmonk renders that
markdown into the HTML email clients display, and its campaign template wraps
it – so the design of the email lives in listmonk, not in this plugin.

Nothing here runs a compiler. The server needs neither Node.js nor any other
build step, which is why the same buttons work on shared hosting.

### Buttons

On the `composer` tab of a post:

- **Email-Vorschau** renders the saved content and shows the result in a
  dialog
- **Testmail senden** sends the newsletter to the address of the user who is
  logged in, so it can be checked in a real inbox
- **Newsletter senden** asks which lists the newsletter should go to, then
  creates the campaign and opens it in listmonk. Whether it also starts the
  delivery right away is decided by the `send` option below – by default it
  stays a draft and is sent from listmonk.

All three need the content to be saved first, the server always works with the
stored version of the post.

### Which lists

There is **no hardcoded list id anywhere**. Clicking *Newsletter senden* reads
every active list from listmonk (`GET /api/lists?status=active&per_page=all`)
and shows them as a series of checkboxes, with the number of subscribers
behind each name. A list that is created in listmonk tomorrow shows up here
tomorrow, without a code change.

The chosen lists are sent as `lists: [id, …]` when the campaign is created.
At least one has to be ticked; the campaign is not created otherwise.

⚠️ Double check the ticked lists before sending. listmonk accepts any list id
that exists, and sends to exactly those lists.

### Preview

The preview is rendered **by listmonk**, not here. listmonk compiles markdown
with its own engine (goldmark) and wraps it in the campaign template, so a
local rendering would show something different than what the email will be.

listmonk can only preview a campaign that exists, and a campaign always needs
a list. So the preview creates a draft campaign on the first list, asks
listmonk for the rendered HTML (`GET /api/campaigns/{id}/preview`) and deletes
the draft again. Nothing is sent to that list.

### Testmail

**Testmail senden** sends a real campaign test (`POST
/api/campaigns/{id}/test`) to the address of whoever is logged in. The
recipient does not have to be a subscriber, and nobody else receives anything.

listmonk can only test campaigns that exist, so – like the preview – a draft
campaign is created for the moment and deleted again afterwards. The draft is
tied to the first list only because listmonk insists on a list; the test goes
to the given address alone.

### Sending campaigns

**Newsletter senden** always creates the campaign: `POST /api/campaigns` with
the rendered markdown and the ticked lists. Whether it is also sent right away
depends on the `send` option – with `send: true`, a second request,
`PUT /api/campaigns/{id}/status` with `{"status": "running"}`, queues the
delivery. By default the campaign stays a draft, and it is reviewed and sent
in listmonk.

Either way, the button opens the editor of the new campaign at
`{url}/admin/campaigns/{id}`, where the actual delivery can be watched. `/admin`
is listmonk's own path (`uriAdmin = "/admin"` in `handlers.go`, not
configurable) – the same kind of fixed segment as the `/api` the requests use,
appended to the configured `url`.

### Tracking clicks and opens

With the default `trackLinks: true`, every outbound `http(s)` link of the
campaign gets listmonk's `@TrackLink` marker (`Renderer::trackLinks()`), which
listmonk turns into a tracked redirect after the markdown conversion. The
counts show up in the campaign's link analytics. Three things to know:

- Clicks are counted **aggregated** by default. Per-subscriber click data needs
  `privacy.individual_tracking = true` in listmonk's `config.toml`.
- `mailto:`, `tel:` and fragment links are never marked.
- Tracking has to be enabled on the listmonk instance: `TrackLink` returns the
  plain url when listmonk's config has `privacy.disable_tracking = true`.

Opens are tracked separately by the `{{ TrackView }}` pixel, which belongs
once in the campaign template (for example in the footer) at
*Campaigns -> Templates* in the listmonk UI – a one-time change there, not
something the renderer sends along.

### Markdown in the content

The text of a block is stored as HTML by the writer field. That HTML is
converted to markdown by [`league/html-to-markdown`](https://github.com/thephpleague/html-to-markdown),
which is a pure PHP library – `vendor/` is committed to this repository, so it
ships with a `git pull` and needs no build step on the server.

Every URL is made absolute **before** the conversion, while it is still an
attribute that can be rewritten. Afterwards there is no HTML left to fix, and
an email client cannot load a relative URL. See *Options* below for the base
url.

Only relative and `http(s)`, `mailto` and `tel` URLs survive. A link to
`javascript:` or `data:` loses its target and keeps its text as plain text.

The conversion happens per block, so a block that fails to convert is skipped
instead of breaking the whole newsletter.

### What listmonk does with the markdown

listmonk renders the body with goldmark, which is CommonMark plus a few
extensions that are **enabled** on the listmonk side:

- **Table** – pipe tables work
- **Strikethrough** – `~~like this~~` works
- **TaskList** – `- [ ]` and `- [x]` work
- **Typographer** – double quotes are rendered as `"`, so straight quotes in
  the content become typographic ones
- **WithUnsafe** – raw HTML in the markdown is passed through, not escaped

Because *WithUnsafe* is on, any HTML that survives the conversion would be
rendered by listmonk. The converter only leaves HTML behind for tags it has no
markdown equivalent for, such as the `<span>` of a bold word.

### Options

Everything that shapes the newsletter is in `site/config/config.php`:

```php
"garzelice" => [
    "newsletter" => [
        // absolute base for images and links inside the newsletter
        "siteUrl" => "https://garzelice.de",
        // the content field to render, if it is not called `blocks`
        "field"   => "blocks",
    ],
    "listmonk" => [ … ],
],
```

The design of the email is **not** an option here. Colors, fonts, the header,
the footer and the address in the imprint all live in the campaign template of
listmonk, which is edited in listmonk itself.

`siteUrl` is the base for every image and link of the email. It falls back to
`garzelice.listmonk.siteUrl`, then to the url Kirby currently uses – the Panel
may well be reached through another host than the newsletter is sent from.

The listmonk connection lives under `garzelice.listmonk`:

```php
"listmonk" => [
    "url"       => "https://newsletter.garzelice.de",
    "token"     => "...",              // in site/config/env.php
    "username"  => "api",
    "fromEmail" => "newsletter@garzelice.de",
    "fromName"  => "Garzelice",
    "siteUrl"   => "https://garzelice.de",
    "send"      => false,
],
```

`token` belongs in `site/config/env.php`, which is ignored by git. Everything
else can stay in `config.php`.

- **url** – the instance, without `/api`, which is added by the client
- **token** – an API key from *listmonk -> Settings -> Users & permissions ->
  API keys*
- **username** – the API user the key belongs to, listmonk usually calls it
  `api`. Requests are sent as HTTP Basic with this as the username and the
  token as the password
- **fromEmail** – the `From` address of the campaign
- **fromName** – the name in front of that address. Optional; it is quoted
  automatically if it contains a comma or quotes
- **send** – whether **Newsletter senden** starts the delivery right away.
  Optional, default `false`: the campaign is only created as a draft and
  opened in listmonk, where it is reviewed and sent. With `true` it goes
  out as soon as the dialog is confirmed.
- **trackLinks** – whether links in the newsletter get listmonk's
  `@TrackLink` marker, so listmonk counts clicks on them. Optional,
  default `true`.

All three of `url`, `token` and `fromEmail` are required. A missing one is
reported as *Missing listmonk option: garzelice.listmonk.\<name\>* instead of
failing somewhere in the request.

### Rendering other content

The renderer is not limited to posts. It turns the blocks of any page into
markdown:

```php
$renderer = new Kirby\Garzelice\Newsletter\Renderer($kirby);

$renderer->page($page);                  // the markdown of any page with blocks
$renderer->blocks($renderer->pageBlocks($page));
$renderer->html('<p>some <strong>writer</strong> html</p>');
```

The newsletter client takes any page as well:

```php
$newsletter = new Kirby\Garzelice\Newsletter($page, [
    'url'       => '…',
    'token'     => '…',
    'fromEmail' => '…',
]);

$newsletter->lists();          // every active list, for a checkbox dialog
$newsletter->markdown();       // the markdown of the page
$newsletter->preview();        // rendered by listmonk, as html
$newsletter->test($email);     // one campaign test, draft cleaned up
$newsletter->send([7, 9]);     // campaign on those lists; sends right away
                               // only with the `send` option, else a draft
```

The blocks of a page are taken from the `blocks` field, or – for pages that
name their content differently – from the field with the most blocks.

### Adding a block type

Each block type is one `match` arm in
`site/plugins/garzelice-social/src/classes/Newsletter/Renderer.php`:

```php
public function block(Block $block): string
{
    return match ($block->type()) {
        'heading' => $this->heading($block),
        'image'   => $this->image($block),
        // …
        default   => $this->html($block->text()->value()),
    };
}
```

Unknown block types fall back to the conversion of a text block, so a block
type this does not know yet still shows up in the newsletter instead of
breaking it.

Worth knowing when writing one:

- `$this->html()` converts writer HTML to markdown, after making every url
  absolute. Use it for any field the writer field stores.
- `$this->imgTag()` emits a raw `<img>` tag with inline styles, so an image
  can never overflow the email – listmonk renders markdown with goldmark in
  unsafe mode, which passes the tag through into the email.
- `$this->withCaption()` appends the caption of an image or video block.
- Markdown has no video, so a video block becomes a link – with the poster as
  the clickable image when there is one.

## Tests

```
php site/plugins/garzelice-social/tests/campaign.php
```

A plain PHP script with no framework behind it (there is no test runner in this
project) that runs the client against a fake transport: no listmonk instance has
to be reachable and no campaign is created, sent or deleted. It asserts the
exact shape of what would go over the wire – paths, payload keys, request order –
and the campaign link the send button opens. It exits non-zero on the first wrong
check, so it can sit in a deploy step.
