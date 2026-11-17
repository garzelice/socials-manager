<?php

/**
 * Regression checks for the newsletter's listmonk requests.
 *
 * Everything runs against a fake transport, so no listmonk instance has to be
 * reachable and nothing is ever created, sent or deleted. What is asserted is
 * the exact shape of what would go over the wire: paths, payload keys and the
 * order of the requests.
 *
 *     php site/plugins/garzelice-social/tests/campaign.php
 *
 * Exits non-zero on the first wrong assertion, so it can sit in a hook or a
 * deploy step.
 */

$root = dirname(__DIR__, 4);

$_SERVER['SERVER_NAME'] = 'garzelice.de';
$_SERVER['HTTPS']       = 'on';
$_SERVER['HTTP_HOST']   = 'garzelice.de';
$_SERVER['REQUEST_URI'] = '/panel/';
$_SERVER['SCRIPT_NAME'] = '/index.php';

require $root . '/kirby/bootstrap.php';

$kirby = new Kirby(['roots' => ['index' => $root]]);

$failures = 0;

/**
 * Reports one expectation
 */
function expect(string $name, mixed $got, mixed $want): void
{
    global $failures;

    if ($got === $want) {
        echo "ok: $name\n";
        return;
    }

    $failures++;
    echo "FAIL: $name\n";
    echo '  got:  ' . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    echo '  want: ' . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
}

/**
 * The same client, but every request is recorded instead of sent
 */
class FakeNewsletter extends \Kirby\Garzelice\Newsletter
{
    /** @var array<int, array{0: string, 1: string, 2: array}> */
    public array $log = [];

    public int $nextId = 42;

    public function lists(): array
    {
        return [
            ['id' => 7, 'name' => 'Alle', 'description' => '', 'subscribers' => 120],
            ['id' => 9, 'name' => 'Vorverkauf', 'description' => '', 'subscribers' => 33],
        ];
    }

    protected function call(string $method, string $path, array $data = []): array
    {
        $this->log[] = [$method, $path, $data];

        // a campaign gets an id on creation
        if ($method === 'POST' && $path === '/api/campaigns') {
            $id   = $this->nextId++;
            $body = ['data' => ['id' => $id]];

            return [200, json_encode($body), $body];
        }

        // the preview answers with html, not json
        if (str_ends_with($path, '/preview')) {
            return [200, '<h1>Vorschau</h1>', null];
        }

        return [200, json_encode(['data' => true]), ['data' => true]];
    }
}

$options = [
    'url'       => 'https://newsletter.garzelice.de',
    'token'     => 'token',
    'username'  => 'api',
    'fromEmail' => 'newsletter@garzelice.de',
    'fromName'  => 'Garzelice',
    'siteUrl'   => 'https://garzelice.de',
];

$page = $kirby->page('posts/was-war-da-los');

expect('a post to render the markdown of', is_object($page) ? $page->id() : null, 'posts/was-war-da-los');

$newsletter = new FakeNewsletter($page, $options);

/**
 * The link the send button opens afterwards.
 *
 * `/admin` is listmonk's own path and `/edit` is not a campaign tab, so both
 * had to be right or the button ends on a 404.
 */
expect('campaign link', $newsletter->campaignUrl(9), 'https://newsletter.garzelice.de/admin/campaigns/9');
expect('campaign link trims a trailing slash',
    (new FakeNewsletter($page, ['url' => 'https://newsletter.garzelice.de/', 'token' => 't', 'fromEmail' => 'a@b.c']))->campaignUrl(9),
    'https://newsletter.garzelice.de/admin/campaigns/9'
);

/**
 * Creating and sending: one campaign with the chosen lists. The delivery
 * only starts when the `send` option is on – by default the campaign
 * stays a draft in listmonk.
 */
$send = $newsletter->send([7, 9]);

expect('send reports the campaign id', $send['id'], 42);
expect('send reports the lists', $send['lists'], [7, 9]);
expect('send reports a draft by default', $send['sent'] ?? null, false);
expect('send opens the editor', $send['url'], 'https://newsletter.garzelice.de/admin/campaigns/42');

expect('send makes one request by default', array_column($newsletter->log, 1), [
    '/api/campaigns',
]);

$create = $newsletter->log[0];

expect('campaign is created by POST', $create[0], 'POST');
expect('content type is markdown', $create[2]['content_type'] ?? null, 'markdown');
expect('campaign type', $create[2]['type'] ?? null, 'regular');
expect('messenger', $create[2]['messenger'] ?? null, 'email');
expect('the chosen lists', $create[2]['lists'] ?? null, [7, 9]);
expect('the sender', $create[2]['from_email'] ?? null, 'Garzelice <newsletter@garzelice.de>');
expect('the subject is the post title', $create[2]['subject'] ?? null, $newsletter->title());
expect('the body is markdown, not html', str_contains($create[2]['body'] ?? '', '<mjml') ? 'mjml' : 'markdown', 'markdown');
expect('images are absolute and capped in the body', str_contains($create[2]['body'] ?? '', '<img src="https://garzelice.de/media/') && str_contains($create[2]['body'] ?? '', 'style="max-width:100%;height:auto;"'), true);

/**
 * With the `send` option on, the campaign is started right away.
 */
$autoSend = new FakeNewsletter($page, $options + ['send' => true]);
$running  = $autoSend->send([7, 9]);

expect('send reports the delivery as started', $running['sent'] ?? null, true);
expect('send starts the campaign with a status PUT', array_column($autoSend->log, 1), [
    '/api/campaigns',
    '/api/campaigns/42/status',
]);
expect('the status request is a PUT', $autoSend->log[1][0], 'PUT');
expect('with status running', $autoSend->log[1][2]['status'] ?? null, 'running');

/**
 * Outbound links carry listmonk's tracking marker, so clicks are counted.
 */
$tracked = $newsletter->renderer()->blocks([
    ['type' => 'markdown', 'content' => ['text' => '[Zur Seite](https://garzelice.de/veranstaltung)']],
    ['type' => 'markdown', 'content' => ['text' => 'Mail: [Schreiben](mailto:hi@garzelice.de)']],
    ['type' => 'markdown', 'content' => ['text' => '<a href="https://garzelice.de/x">Raw</a>']],
]);

expect('https links get the TrackLink marker', str_contains($tracked, '](https://garzelice.de/veranstaltung@TrackLink)'), true);
expect('raw href links get the marker too', str_contains($tracked, 'href="https://garzelice.de/x@TrackLink"'), true);
expect('mailto links stay untracked', str_contains($tracked, '](mailto:hi@garzelice.de)'), true);

$untracked = (new Kirby\Garzelice\Newsletter\Renderer(
    $page->kirby(),
    ['siteUrl' => 'https://garzelice.de', 'trackLinks' => false]
))->blocks([
    ['type' => 'markdown', 'content' => ['text' => '[Zur Seite](https://garzelice.de/veranstaltung)']],
]);

expect('trackLinks off leaves the url as it is', str_contains($untracked, '](https://garzelice.de/veranstaltung)'), true);

/**
 * A test goes to one address and leaves no draft behind.
 */
$test = new FakeNewsletter($page, $options);
$result = $test->test('ericw@example.com');

expect('test reports the address', $result['email'], 'ericw@example.com');
expect('test sequence: create, test, delete', array_column($test->log, 1), [
    '/api/campaigns',
    '/api/campaigns/42/test',
    '/api/campaigns/42',
]);
expect('test is a POST', $test->log[1][0], 'POST');
expect('test carries the address', $test->log[1][2]['subscribers'] ?? null, ['ericw@example.com']);
expect('the draft is deleted with DELETE', $test->log[2][0], 'DELETE');

/**
 * A preview is rendered by listmonk, and leaves no draft behind either.
 */
$preview = new FakeNewsletter($page, $options);
$rendered = $preview->preview();

expect('preview carries the html from listmonk', $rendered['html'], '<h1>Vorschau</h1>');
expect('preview sequence: create, preview, delete', array_column($preview->log, 1), [
    '/api/campaigns',
    '/api/campaigns/42/preview',
    '/api/campaigns/42',
]);
expect('preview is a GET', $preview->log[1][0], 'GET');

/**
 * What is refused before any request is made.
 */
$refusals = new FakeNewsletter($page, $options);

foreach ([['not-a-list'], [999], [''], []] as $listIds) {
    $refused = false;

    try {
        $refusals->createCampaign($listIds);
    } catch (\Throwable) {
        $refused = true;
    }

    expect('refuses lists ' . json_encode($listIds), $refused, true);
}

$emailRefused = false;
try {
    $refusals->test('not-an-email');
} catch (\Throwable) {
    $emailRefused = true;
}
expect('refuses a bad email address', $emailRefused, true);

expect('refuses before creating a campaign', count($refusals->log), 0);

/**
 * Missing options are named instead of failing deeper in the request.
 */
foreach ([['url', ['token' => 't', 'fromEmail' => 'a@b.c']],
          ['token', ['url' => 'https://x', 'fromEmail' => 'a@b.c']],
          ['fromEmail', ['url' => 'https://x', 'token' => 't']]] as [$missing, $partial]) {
    $message = '';

    try {
        new FakeNewsletter($page, $partial);
    } catch (\Throwable $e) {
        $message = $e->getMessage();
    }

    expect("names the missing option $missing", $message, 'Missing listmonk option: garzelice.listmonk.' . $missing);
}

echo $failures === 0
    ? "\nall checks passed\n"
    : "\n$failures failed\n";

exit($failures === 0 ? 0 : 1);
