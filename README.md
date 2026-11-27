# garzelice/social

Panel buttons for the social media tabs of a post (copying the text for
Instagram and Telegram, downloading the media), a direct send of a post to a
Telegram group, and a newsletter that turns the blocks of a post into a
[listmonk](https://listmonk.app) campaign.

## Instagram and Telegram

On the `instagram` tab, **Caption kopieren** and **Medien laden** sit next to
each other: copy the text, download the media (renumbered `01.jpg`, `02.mp4`,
… in the order they appear in the post). On the `telegram` tab both actions
live in the menu of **Telegram senden**, so sending stays the tab's single
primary action. The text and media are resolved the same way the previews do,
from the live content – unsaved changes included. The zip itself is built on
the server from the original files.

Both channels work with images **and** videos. A video block contributes its
video to the download, the overwrite fields and the Telegram send; only the
previews show its poster, with a play badge, so a video cannot be mistaken
for a still image. The overwrite fields keep their `*_images` names for
compatibility with existing content, but they accept any media file.

## Newsletter

The newsletter is **markdown**. The blocks of a post are converted to markdown
and handed to listmonk with `content_type: "markdown"`. listmonk renders that
markdown into the HTML email clients display, and its campaign template wraps
it – so the design of the email lives in listmonk, not in this plugin.

Nothing here runs a compiler on the server. The Panel code is bundled by
[kirbyup](https://kirbyup.getkirby.com) from `panel/` into `index.js` and
`index.css`, and both are committed – the server needs neither Node.js nor a
build step, which is why the same buttons work on shared hosting.

Node is only needed when the Panel code changes (Node.js 24 or newer, the
version kirbyup 4 is built for):

```sh
cd site/plugins/garzelice-social
npm install          # once
npm run dev          # runs the Panel from a dev server with hot reload
npm run build        # writes index.js and index.css
npm run typecheck    # vue-tsc over panel/
```

The bundle has to live in the plugin root because Kirby loads exactly one
`index.js` and one `index.css` per plugin. `panel/` is source and never reaches
the browser; `index.dev.*` files are created by the dev server and are
gitignored.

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

## Telegram send

**Telegram senden** on the `telegram` tab of a post posts it straight into a
Telegram group through the [Bot API](https://core.telegram.org/bots/api) – no
compiling, no intermediaries, the group sees the post as the preview shows it.

A send works from the **saved content**, exactly like the newsletter buttons.
With unsaved changes the button answers *Bitte zuerst speichern*. On success
the post's *Telegram veröffentlicht* toggle is set, so the workflow reflects
what already went out.

### Setup

1. Create a bot with [@BotFather](https://t.me/BotFather) and copy its token.
2. Add the bot to the group (as member, or as admin if the group restricts
   posting).
3. Post a message in the group, then read the group's id from
   `https://api.telegram.org/bot<token>/getUpdates` – a group id is a
   negative number (supergroups start with `-100`).
4. Put the token in `site/config/env.php` and the id in
   `site/config/config.php`:

```php
// site/config/config.php
"garzelice" => [
    "telegram" => [
        "chatId" => "-1001234567890",   // the group, see above
    ],
],
```

```php
// site/config/env.php
"garzelice" => [
    "telegram" => [
        "botToken" => "...",            // from @BotFather
    ],
],
```

Both options are required. A missing one is reported as *Missing Telegram
option: garzelice.telegram.\<name\>*. The button also needs a post with text
or media – an empty post is refused before any request is made.

### What goes out

The text and the media are resolved the same way the preview and the copy
button resolve them: the channel's own `telegram_text` / `telegram_images`
fields when the overwrite toggle is on, the flattened blocks otherwise. A
video block sends its video, an image block its image – the poster of a video
is never sent. Switching the overwrite toggle on copies the real media of
the blocks, so videos survive the copy into the files field.

- **No media** → the text as a `sendMessage`.
- **One media** → a `sendPhoto` or `sendVideo`.
- **Several media** → a `sendMediaGroup`, up to 10 files per request; more
  media are split into sequential groups.
- **Text with media** → the text rides as caption on the first media when it
  fits (Telegram allows 1024 characters per caption), otherwise it follows as
  its own message below the media.

Files are uploaded with the request itself. Telegram's upload limits apply:
10 MB for photos, 50 MB for videos – an oversized file is refused with a
readable error before anything is posted. Very large videos also mean a slow
request, because the file travels through this server to the bot api.

Before the actual send, the confirm dialog shows the target group (its title
comes from a `getChat` call, which doubles as the check that the bot can see
the group), the resolved text and how many photos and videos would go out.
Every answer of the Bot API is checked for its top-level `ok`; a refusal is
reported with Telegram's own description, so a bot that was not added to the
group fails loudly instead of silently.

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
