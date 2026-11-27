<?php

/**
 * Regression checks for the Telegram send of the garzelice/social plugin.
 *
 * Everything runs against a fake transport, so no Telegram bot api is
 * reachable and nothing is ever posted to a group. What is asserted is
 * the exact shape of what would go over the wire: which api method, the
 * payloads and how media and text are combined.
 *
 *     php site/plugins/garzelice-social/tests/telegram.php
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
class FakeTelegram extends \Kirby\Garzelice\Telegram
{
    /** @var array<int, array{0: string, 1: array}> */
    public array $log = [];

    public function chatTitle(): string
    {
        return 'Mauzen Festival';
    }

    protected function request(string $method, array $data = []): array
    {
        $this->log[] = [$method, $data];

        if ($method === 'getChat') {
            return ['title' => $this->chatTitle()];
        }

        return [];
    }
}

$options = [
    'botToken' => 'token',
    'chatId'   => '-1001234',
];

$page = $kirby->page('posts/was-war-da-los');

expect('a post to send the media of', is_object($page) ? $page->id() : null, 'posts/was-war-da-los');

/**
 * Missing options are named instead of failing deeper in the request.
 */
foreach ([['botToken', ['chatId' => '-1001234']], ['chatId', ['botToken' => 'token']]] as [$missing, $partial]) {
    $message = '';

    try {
        new FakeTelegram($page, $partial);
    } catch (\Throwable $e) {
        $message = $e->getMessage();
    }

    expect("names the missing option $missing", $message, 'Missing Telegram option: garzelice.telegram.' . $missing);
}

/**
 * What the preview reports for the saved post: the text flattened out of
 * the blocks, the media of the blocks in block order and the group title
 * from getChat.
 */
$preview = new FakeTelegram($page, $options);
$what    = $preview->preview();

expect('preview answers with the group title', $what['chat']['title'] ?? null, 'Mauzen Festival');
expect('preview reports the media count', $what['media'], 3);
expect('preview answers with the flattened block text', str_starts_with($what['text'] ?? '', 'Was war da los! 👀'), true);
expect('the flattened text is plain, not html', str_contains($what['text'] ?? '', '<p>') || str_contains($what['text'] ?? '', '<br>'), false);
expect('the text fits a caption', $what['asCaption'], true);

$mediaFiles = (new FakeTelegram($page, $options))->media();

expect('the media come from the blocks in order', array_map(
    fn ($file) => $file->filename(),
    $mediaFiles
), ['01.jpg', '02.jpg', '03.jpg']);

expect('all media are photos', array_map(
    fn ($file) => $file->type(),
    $mediaFiles
), ['image', 'image', 'image']);

/**
 * A send with fitting text: one media group, the text as caption on the
 * first media only, the files attached to the request.
 */
$send = new FakeTelegram($page, $options);
$sent = $send->send();

expect('send answers with the group title', $sent['chat']['title'] ?? null, 'Mauzen Festival');
expect('send reports one message', $sent['messages'], 1);
expect('send reports the media count', $sent['media'], 3);

expect('send makes one request', array_column($send->log, 0), ['getChat', 'sendMediaGroup']);

$group = $send->log[1];

expect('the group goes to the configured chat id', $group[1]['chat_id'] ?? null, '-1001234');
expect('the media ride as json', is_string($group[1]['media'] ?? null), true);

$items = json_decode($group[1]['media'] ?? '', true);

expect('one media item per file', count($items), 3);
expect('the items are photos', array_column($items, 'type'), ['photo', 'photo', 'photo']);
expect('the files are attached', array_map(
    fn ($item) => str_starts_with((string)$item['media'] ?? '', 'attach://'),
    $items
), [true, true, true]);
expect('the caption rides on the first media', $items[0]['caption'] ?? null, $what['text']);
expect('and on the first media only', array_column($items, 'caption'), [$what['text']]);

foreach (['file0', 'file1', 'file2'] as $index => $attach) {
    $file = $group[1][$attach] ?? null;

    expect("$attach is attached as a file", is_object($file) ? get_class($file) : null, 'CURLFile');
    expect("$attach is the matching image", str_ends_with(
        (string)($file?->getFilename() ?? ''),
        '0' . ($index + 1) . '.jpg'
    ), true);
}

/**
 * A send with too long text: the media group goes out without a caption
 * and the text follows as its own message.
 */
$longText = str_repeat('Sehr langer Text. ', 60);

$overflow = new class ($page, $options) extends FakeTelegram {
    public function text(): string
    {
        return str_repeat('Sehr langer Text. ', 60);
    }
};

$overflow->send();

expect('the overflow send groups the media first', array_column($overflow->log, 0), ['getChat', 'sendMediaGroup', 'sendMessage']);
expect('the overflow caption is empty', isset(json_decode($overflow->log[1][1]['media'] ?? '', true)[0]['caption']), false);
expect('the text follows as its own message', $overflow->log[2][1]['text'] ?? null, $longText);

/**
 * A post without media: only the text as message.
 */
$textOnly = new class ($page, $options) extends FakeTelegram {
    public function media(): array
    {
        return [];
    }
};

$textOnly->send();

expect('a text only send is one message', array_column($textOnly->log, 0), ['getChat', 'sendMessage']);
expect('the message carries the text', $textOnly->log[1][1]['text'] ?? null, $textOnly->text());

/**
 * A post with a single image: a photo, not a media group.
 */
$single = new class ($page, $options) extends FakeTelegram {
    public function media(): array
    {
        return [parent::media()[0]];
    }
};

$single->send();

expect('a single photo goes out alone', array_column($single->log, 0), ['getChat', 'sendPhoto']);
expect('the photo is attached', get_class($single->log[1][1]['photo'] ?? null), 'CURLFile');
expect('the caption rides on the photo', $single->log[1][1]['caption'] ?? null, $single->text());

/**
 * A video block contributes its video, not its poster: to the media list,
 * to the preview counts and to the send itself.
 */
$videoPage = $kirby->page('posts/mauzen-is-coming');

expect('a post with a video block', is_object($videoPage) ? $videoPage->id() : null, 'posts/mauzen-is-coming');

$videoMedia = (new FakeTelegram($videoPage, $options))->media();

expect('a video block contributes its video', array_map(
	fn ($file) => $file->filename(),
	$videoMedia
), ['01.mp4']);
expect('the video is a video, not an image', array_map(
	fn ($file) => $file->type(),
	$videoMedia
), ['video']);

$videoPreview = (new FakeTelegram($videoPage, $options))->preview();

expect('the preview counts the video', $videoPreview['videos'] ?? null, 1);
expect('the preview counts no photo', $videoPreview['photos'] ?? null, 0);

$videoSend = new FakeTelegram($videoPage, $options);
$videoSend->send();

expect('a single video goes out alone', array_column($videoSend->log, 0), ['getChat', 'sendVideo']);
expect('the video is attached', get_class($videoSend->log[1][1]['video'] ?? null), 'CURLFile');
expect('the caption rides on the video', $videoSend->log[1][1]['caption'] ?? null, $videoSend->text());

/**
 * Photos and videos in one send: one media group with mixed item types.
 */
$mixed = new class ($videoPage, $options) extends FakeTelegram {
	public function media(): array
	{
		return [$this->page->files()->filterBy('type', 'image')->first(), ...parent::media()];
	}
};

$mixed->send();

expect('mixed media use one group', array_column($mixed->log, 0), ['getChat', 'sendMediaGroup']);

$mixedItems = json_decode($mixed->log[1][1]['media'] ?? '', true);

expect('a photo and a video keep their types', array_column($mixedItems, 'type'), ['photo', 'video']);
expect('both mixed files are attached', array_keys(array_filter(
	$mixed->log[1][1],
	fn ($value) => $value instanceof CURLFile
)), ['file0', 'file1']);

/**
 * An oversized upload is refused with a readable error before anything
 * goes out. The size is overridden on a real file, so the check does not
 * depend on the size of the fixture video.
 */
$videoFile = $videoPage->files()->filterBy('type', 'video')->first();

$oversized = new class ([
	'filename' => $videoFile->filename(),
	'parent'   => $videoPage,
]) extends \Kirby\Cms\File {
	public function size(): int
	{
		return 60 * 1024 * 1024;
	}
};

$oversizedSend = new class ($videoPage, $options, $oversized) extends FakeTelegram {
	public function __construct($page, array $options, protected \Kirby\Cms\File $file)
	{
		parent::__construct($page, $options);
	}

	public function media(): array
	{
		return [$this->file];
	}
};

$oversizedMessage = '';

try {
	$oversizedSend->send();
} catch (\Throwable $e) {
	$oversizedMessage = $e->getMessage();
}

expect('an oversized video is refused with its filename', str_contains($oversizedMessage, $videoFile->filename()), true);
expect('the refusal names the video limit', preg_match('/50\s+MB/u', $oversizedMessage), 1);
expect('the refusal happens before the upload', array_column($oversizedSend->log, 0), ['getChat']);

/**
 * The download of the same mixed media keeps the block order and the
 * file extensions, so a video never gets renamed to an image.
 */
$zip = new \Kirby\Garzelice\MediaZip($videoPage, [
	$videoPage->files()->filterBy('type', 'image')->first(),
	...$videoMedia,
], 'telegram');

$zip->response();

$zipPath = (new ReflectionProperty($zip, 'path'))->getValue($zip);
$archive = new ZipArchive();
$archive->open($zipPath);

$names = [];

for ($index = 0; $index < $archive->numFiles; $index++) {
	$names[] = $archive->getNameIndex($index);
}

$archive->close();
$zip->cleanup();

expect('the zip keeps images and videos with their extensions', $names, ['01.jpg', '02.mp4']);

/**
 * More than 10 media: one group of 10 and one of the rest, the caption
 * only on the first group.
 */
$chunked = new class ($page, $options) extends FakeTelegram {
    private array $media = [];

    public function media(): array
    {
        if ($this->media === []) {
            $this->media = array_merge(...array_fill(0, 4, parent::media()));
        }

        return $this->media;
    }
};

$chunked->send();

expect('12 media go out as two groups', array_column($chunked->log, 0), ['getChat', 'sendMediaGroup', 'sendMediaGroup']);
expect('the first group carries 10 media', count(json_decode($chunked->log[1][1]['media'] ?? '', true)), 10);
expect('the second group carries the rest', count(json_decode($chunked->log[2][1]['media'] ?? '', true)), 2);
expect('the caption rides only in the first group', isset(json_decode($chunked->log[2][1]['media'] ?? '', true)[0]['caption']), false);

/**
 * An empty post is refused before any request is made.
 */
$empty = new class ($page, $options) extends FakeTelegram {
    public function media(): array
    {
        return [];
    }

    public function text(): string
    {
        return '';
    }
};

$refused = false;
try {
    $empty->send();
} catch (\Throwable) {
    $refused = true;
}

expect('refuses an empty post', $refused, true);
expect('refuses before posting anything', count($empty->log), 0);

echo $failures === 0
    ? "\nall checks passed\n"
    : "\n$failures failed\n";

exit($failures === 0 ? 0 : 1);
