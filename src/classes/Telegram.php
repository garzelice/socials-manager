<?php

namespace Kirby\Garzelice;

use CURLFile;
use Kirby\Cms\Block;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Filesystem\F;

/**
 * Sends a social media post to a Telegram group through the Bot API.
 *
 * The text and the media are resolved from the saved post the same way
 * the preview and the copy button resolve them: the channel's own fields
 * when the overwrite toggle is on, the blocks otherwise. Because the send
 * works from the saved content, unsaved edits can never slip out unnoticed.
 *
 * Media goes out as a photo/video (a single file) or a media group (up to
 * 10 files per request) with the files uploaded along with the request.
 * The text becomes the caption of the first media when it fits (Telegram
 * allows 1024 characters per caption), otherwise its own message below.
 *
 * Every answer of the Bot API is json with a top-level `ok` key, which
 * `request()` checks. Media requests are multipart, text requests json.
 */
class Telegram
{
	/**
	 * How many media one `sendMediaGroup` accepts at most
	 */
	public const MEDIA_GROUP_MAX = 10;

	/**
	 * Bot API upload limits per media type
	 */
	public const PHOTO_MAX = 10 * 1024 * 1024;
	public const VIDEO_MAX = 50 * 1024 * 1024;

	/**
	 * Telegram's message limits: a caption is much shorter than a message
	 */
	public const CAPTION_MAX = 1024;
	public const TEXT_MAX    = 4096;

	public function __construct(
		protected Page $page,
		protected array $options = []
	) {
		foreach (['botToken', 'chatId'] as $required) {
			if (empty($this->options[$required]) === true) {
				throw new \Exception(
					'Missing Telegram option: garzelice.telegram.' . $required
				);
			}
		}
	}

	/**
	 * The bot api token of the posting bot
	 */
	protected function botToken(): string
	{
		return (string)$this->option('botToken');
	}

	/**
	 * The id of the group this sends to
	 */
	protected function chatId(): string
	{
		return (string)$this->option('chatId');
	}

	/**
	 * The Telegram group this sends to, with its title from the api
	 *
	 * The getChat call doubles as an early check that the bot can
	 * actually see the group – if it cannot, nothing here can send to
	 * it either, and the error shows up before any media is uploaded.
	 */
	public function chat(): array
	{
		$result = $this->request('getChat', [
			'chat_id' => $this->chatId(),
		]);

		return [
			'id'    => $this->chatId(),
			'title' => (string)($result['title'] ?? $this->chatId()),
		];
	}

	/**
	 * What a send would do: the resolved text, the media count and how
	 * the text would go out. The confirm dialog of the send button shows
	 * exactly this.
	 */
	public function preview(): array
	{
		$text   = $this->text();
		$media  = $this->media();
		$videos = 0;

		foreach ($media as $file) {
			if ($this->isVideo($file) === true) {
				$videos++;
			}
		}

		return [
			'chat'      => $this->chat(),
			'text'      => $text,
			'media'     => count($media),
			'photos'    => count($media) - $videos,
			'videos'    => $videos,
			'asCaption' =>
				$media !== [] &&
				$text !== '' &&
				mb_strlen($text) <= self::CAPTION_MAX,
		];
	}

	/**
	 * Sends the post to the group and answers with what went out
	 */
	public function send(): array
	{
		$text  = $this->text();
		$media = $this->media();

		if ($text === '' && $media === []) {
			throw new \Exception('The post has no text and no media to send');
		}

		// the group title doubles as the early check that the bot can
		// see the group at all, so nothing is uploaded in vain
		$chat = $this->chat();

		// the text rides as caption on the first media when it fits,
		// otherwise it becomes its own message below the media
		$caption  = mb_strlen($text) <= self::CAPTION_MAX ? $text : '';
		$messages = 0;

		if ($media === []) {
			$this->message($text);
			$messages++;
		} else {
			foreach (array_chunk($media, self::MEDIA_GROUP_MAX) as $index => $group) {
				$this->sendGroup($group, $index === 0 ? $caption : '');
				$messages++;
			}

			if ($caption === '' && $text !== '') {
				$this->message($text);
				$messages++;
			}
		}

		return [
			'chat'     => $chat,
			'messages' => $messages,
			'media'    => count($media),
			'withText' => $text !== '',
		];
	}

	/**
	 * The text of the post: its own textarea when the overwrite toggle
	 * is on, otherwise the text flattened out of the blocks
	 */
	public function text(): string
	{
		if ($this->page->telegram_text_overwrite()->toBool() === true) {
			return trim((string)$this->page->telegram_text()->value());
		}

		$parts = [];

		foreach ($this->blocks() as $block) {
			$part = $this->blockText($block);

			if ($part !== '') {
				$parts[] = $part;
			}
		}

		return implode("\n\n", $parts);
	}

	/**
	 * The media of the post: its own files field when the overwrite
	 * toggle is on, otherwise the files referenced by the blocks in
	 * block order (image blocks their image, video blocks their video)
	 */
	public function media(): array
	{
		if ($this->page->telegram_images_overwrite()->toBool() === true) {
			return array_values(
				$this->page->telegram_images()->toFiles()->values()
			);
		}

		$media = [];

		foreach ($this->blocks() as $block) {
			$field = $block->type() === 'video'
				? $block->content()->video()
				: $block->content()->image();

			$file = $this->firstFile($field);

			if ($file !== null) {
				$media[] = $file;
			}
		}

		return $media;
	}

	/**
	 * An option of this connection
	 */
	public function option(string $key, mixed $default = null): mixed
	{
		return $this->options[$key] ?? $default;
	}

	/**
	 * The blocks of the post, without the hidden ones
	 *
	 * @return array<Block>
	 */
	protected function blocks(): array
	{
		$blocks = [];

		foreach ($this->page->blocks()->toBlocks() as $block) {
			if ($block->isHidden() === true) {
				continue;
			}

			$blocks[] = $block;
		}

		return $blocks;
	}

	/**
	 * The plain text of a single block
	 *
	 * Mirrors what the panel previews show: writer html as plain text,
	 * the items of a list block kept on their own lines.
	 */
	protected function blockText(Block $block): string
	{
		$value = $block->content()->get('text')->value();

		if (is_array($value) === true) {
			return implode("\n", array_filter(
				array_map(fn ($line) => trim((string)$line), $value)
			));
		}

		return $this->htmlToText((string)$value);
	}

	/**
	 * The writer and list fields of the textual blocks store html, while
	 * Telegram only accepts plain text
	 */
	protected function htmlToText(string $html): string
	{
		if (trim($html) === '') {
			return '';
		}

		// whitespace between tags is never content
		$html = preg_replace('/>\s+</', '><', $html) ?? $html;
		$html = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
		// every item of a list starts a new line
		$html = preg_replace('/<li[^>]*>/i', "\n", $html) ?? $html;
		$html = preg_replace('/<\/(?:p|div|h[1-6]|blockquote|pre)>/i', "\n\n", $html) ?? $html;
		$html = strip_tags($html);

		$text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		$text = preg_replace('/^[^\S\n]+/m', '', $text) ?? $text;
		$text = preg_replace('/[^\S\n]+$/m', '', $text) ?? $text;
		$text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

		return trim($text);
	}

	/**
	 * The first file of a block field: since Kirby 6 a uuid string in a
	 * list, older content may still hold a file object
	 */
	protected function firstFile($field): File|null
	{
		$value = $field->value();
		$uuid  = is_array($value) === true ? ($value[0] ?? null) : $value;

		if (is_string($uuid) === false || trim($uuid) === '') {
			return null;
		}

		return $this->page->kirby()->file($uuid);
	}

	/**
	 * A plain text message
	 */
	protected function message(string $text): void
	{
		if (mb_strlen($text) > self::TEXT_MAX) {
			throw new \Exception(sprintf(
				'The text is %s characters long, but Telegram accepts at most %s per message',
				mb_strlen($text),
				self::TEXT_MAX
			));
		}

		$this->request('sendMessage', [
			'chat_id' => $this->chatId(),
			'text'    => $text,
		]);
	}

	/**
	 * Sends a group of media, or a single photo/video on its own
	 *
	 * The files are uploaded with the request; the caption rides on the
	 * first media of the group.
	 */
	protected function sendGroup(array $files, string $caption = ''): void
	{
		if (count($files) === 1) {
			$file = $files[0];

			$data = [
				'chat_id' => $this->chatId(),
			];

			if ($caption !== '') {
				$data['caption'] = $caption;
			}

			$data[$this->isVideo($file) === true ? 'video' : 'photo']
				= $this->curlFile($file);

			$this->request(
				$this->isVideo($file) === true ? 'sendVideo' : 'sendPhoto',
				$data
			);

			return;
		}

		$items = [];
		$data  = ['chat_id' => $this->chatId()];

		foreach ($files as $index => $file) {
			$attach = 'file' . $index;

			$item = [
				'type'  => $this->isVideo($file) === true ? 'video' : 'photo',
				'media' => 'attach://' . $attach,
			];

			if ($caption !== '' && $index === 0) {
				$item['caption'] = $caption;
			}

			$items[]        = $item;
			$data[$attach]  = $this->curlFile($file);
		}

		$data['media'] = json_encode($items);

		$this->request('sendMediaGroup', $data);
	}

	/**
	 * Whether a file is a video – everything else rides as photo
	 */
	protected function isVideo(File $file): bool
	{
		return $file->type() === 'video';
	}

	/**
	 * The file as a curl upload
	 *
	 * The Bot API refuses oversized uploads, so the size is checked
	 * here where the error can still name the file.
	 */
	protected function curlFile(File $file): CURLFile
	{
		$max = $this->isVideo($file) === true ? self::VIDEO_MAX : self::PHOTO_MAX;

		if ($file->size() > $max) {
			throw new \Exception(sprintf(
				'%s is %s, but Telegram accepts at most %s for %s uploads',
				$file->filename(),
				$file->niceSize(),
				// File::niceSize() takes a locale, not a byte count; the
				// limit is a number and is formatted as one directly
				F::niceSize($max, false),
				$this->isVideo($file) === true ? 'video' : 'photo'
			));
		}

		return new CURLFile($file->root(), $file->mime(), $file->filename());
	}

	/**
	 * Calls the Bot API and answers with its `result`
	 */
	protected function request(string $method, array $data = []): array
	{
		$url = rtrim((string)$this->option('apiUrl', 'https://api.telegram.org'), '/')
			. '/bot' . $this->botToken()
			. '/' . $method;

		$multipart = false;

		foreach ($data as $value) {
			if ($value instanceof CURLFile) {
				$multipart = true;
				break;
			}
		}

		$ch = curl_init($url);

		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST           => true,
			// media uploads can take a while, messages never do
			CURLOPT_TIMEOUT        => $multipart === true ? 300 : 30,
			CURLOPT_POSTFIELDS     => $multipart === true
				? $data
				: json_encode($data),
			// curl sets the multipart headers with the boundary itself
			CURLOPT_HTTPHEADER     => $multipart === true
				? []
				: ['Content-Type: application/json'],
		]);

		$body   = curl_exec($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$error  = curl_error($ch);

		curl_close($ch);

		if ($body === false) {
			throw new \Exception('Telegram request failed: ' . $error);
		}

		$decoded = json_decode((string)$body, true);

		if (($decoded['ok'] ?? null) !== true) {
			throw new \Exception($this->errorMessage($status, $decoded, $body));
		}

		return is_array($decoded['result'] ?? null) === true
			? $decoded['result']
			: [];
	}

	/**
	 * A readable message out of a Bot API error response
	 */
	protected function errorMessage(int $status, mixed $decoded, string $body): string
	{
		$description = $decoded['description'] ?? null;

		if (empty($description) === false) {
			return 'Telegram responded with ' . $status . ': ' . $description;
		}

		return 'Telegram responded with ' . $status . ': ' . substr($body, 0, 300);
	}
}
