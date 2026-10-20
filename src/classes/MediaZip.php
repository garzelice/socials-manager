<?php

namespace Kirby\Garzelice;

use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Filesystem\F;
use Kirby\Http\Response;

/**
 * Bundles the media of a social media post into a single zip file, with the
 * entries renamed to a running number (`01.jpg`, `02.mp4`, …) in the order
 * they appear in the post.
 *
 * The order is decided by the panel (it mirrors the order the previews show,
 * including unsaved changes); the zip is built here on the server from the
 * original files.
 */
class MediaZip
{
    protected string $path;

    public function __construct(
        protected Page $page,
        protected array $files,
        protected string $channel = ''
    ) {
        // never build the zip inside `media/`, that folder is publicly served
        $this->path = sys_get_temp_dir() . '/' . uniqid('garzelice-social-', true) . '.zip';
    }

    /**
     * Removes the temporary zip file again
     */
    public function cleanup(): void
    {
        F::remove($this->path);
    }

    /**
     * Number of digits used for the renamed entries, so that `10.jpg` still
     * sorts after `09.jpg`
     */
    protected function digits(): int
    {
        return max(2, strlen((string)count($this->files)));
    }

    /**
     * The name of the zip file itself
     */
    protected function filename(): string
    {
        $suffix = in_array($this->channel, ['instagram', 'telegram'], true)
            ? '-' . $this->channel
            : '';

        return $this->page->slug() . $suffix . '.zip';
    }

    /**
     * Streams the zip file back to the browser as a download
     */
    public function response(): Response
    {
        $zip = new \ZipArchive();

        if ($zip->open($this->path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \Exception('Could not create the zip file');
        }

        foreach ($this->files as $index => $file) {
            /** @var File $file */
            $name = str_pad((string)($index + 1), $this->digits(), '0', STR_PAD_LEFT)
                . '.' . $file->extension();

            $zip->addFile($file->root(), $name);
        }

        $zip->close();

        return Response::file($this->path, [
            'headers' => [
                'Content-Disposition' =>
                    'attachment; filename="' . $this->filename() . '"',
            ],
        ]);
    }
}
