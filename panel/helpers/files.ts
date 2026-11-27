import type { FileRef, ImageDef, PostBlock } from "~/types";
import { asText, blockText } from "./text";

/**
 * A file reference of a block or files field. Kirby 6 sends file
 * references as plain uuid strings (e.g. `file://abc`), older content
 * may still hold file objects. Both are normalized here, so every
 * returned object carries a `uuid` the server can look up again.
 */
export const firstFile = (value: unknown): FileRef | null => {
  const file = Array.isArray(value) === true ? value[0] : value;

  if (typeof file === "string" && file !== "") {
    return { uuid: file };
  }

  if (file === null || typeof file !== "object") {
    return null;
  }

  const candidate = file as Record<string, unknown>;
  const uuid =
    typeof candidate.uuid === "string" ? candidate.uuid :
    typeof candidate.id === "string" ? candidate.id : null;

  return uuid === null ? null : { ...candidate, uuid } as FileRef;
};

/**
 * A files field value (uuid strings since Kirby 6, file objects before)
 * as a list of uuids
 */
export const asFiles = (value: unknown): string[] => {
  if (Array.isArray(value) === false) {
    return [];
  }

  return value
    .map((entry) => firstFile(entry)?.uuid)
    .filter((uuid): uuid is string => typeof uuid === "string");
};

/**
 * A files field value as image definitions for the previews: uuid to
 * be resolved into item props by `$helper.items()`, plus whatever can
 * be derived from the value itself
 */
export const asImageDefs = (value: unknown): ImageDef[] => {
  if (Array.isArray(value) === false) {
    return [];
  }

  return value.flatMap((entry) => {
    const file = firstFile(entry);

    if (file === null) {
      return [];
    }

    // a video file's own url points at the video, not an image the
    // preview could show; its poster/thumbnail comes from `image`
    const isVideo =
      typeof file.mime === "string" && file.mime.startsWith("video/");

    return [
      {
        uuid: file.uuid,
        alt: asText(file.text ?? file.filename),
        ratio: "",
        src: isVideo
          ? file.image?.url ?? null
          : file.image?.url ?? file.url ?? null,
        type: isVideo === true ? "video" : undefined
      }
    ];
  });
};

/**
 * Flattens blocks into what the previews and the overwrite toggle need:
 * one caption, previewable slides and the actual media files
 *
 * A video block contributes its poster to the previews (which show a play
 * badge over it), but its video to `files` – export, overwrite and the
 * Telegram send work with the video, never with its poster.
 */
export const flattenBlocks = (
  blocks: unknown
): { text: string; images: ImageDef[]; files: string[] } => {
  const text: string[] = [];
  const images: ImageDef[] = [];
  const files: string[] = [];

  if (Array.isArray(blocks) === false) {
    return { text: "", images, files };
  }

  for (const block of blocks as PostBlock[]) {
    if (block?.isHidden === true) {
      continue;
    }

    const part = blockText(block);

    if (part !== "") {
      text.push(part);
    }

    const isVideo = block?.type === "video";
    const file = firstFile(
      isVideo ? block?.content?.video : block?.content?.image
    );
    const poster = isVideo ? firstFile(block?.content?.poster) : null;
    // images can point to a web url instead, videos never can
    const external = isVideo ? "" : asText(block?.content?.src);

    // a video is shown through its poster; a poster-less video still
    // gets a slide so the preview can show a placeholder with a play badge
    const previewFile = isVideo ? (poster ?? file) : file;
    // since Kirby 6 the file is only a uuid, its url and text come
    // from the resolved item props (`$helper.items()`) instead
    const src = isVideo
      ? poster?.image?.url || poster?.url || null
      : file?.image?.url || file?.url || external || null;

    if (src !== null || previewFile !== null) {
      images.push({
        uuid: previewFile?.uuid ?? null,
        alt: asText(block?.content?.alt) || asText(previewFile?.text),
        ratio: asText(block?.content?.ratio),
        src,
        type: isVideo ? "video" : "image"
      });
    }

    if (file !== null) {
      files.push(file.uuid);
    }
  }

  return { text: text.join("\n\n"), images, files };
};

/**
 * All files a set of blocks references, in block order: the image of an
 * image block, the video of a video block.
 *
 * Video posters are left out on purpose, they are only derived from the
 * video itself and would end up in the download twice.
 *
 * Returns uuid strings, which both the server and the panel's files
 * fields understand.
 */
export const blockFiles = (blocks: unknown): string[] => {
  const files: string[] = [];

  if (Array.isArray(blocks) === false) {
    return files;
  }

  for (const block of blocks as PostBlock[]) {
    if (block?.isHidden === true) {
      continue;
    }

    const file =
      block?.type === "video"
        ? firstFile(block?.content?.video)
        : firstFile(block?.content?.image);

    if (file !== null) {
      files.push(file.uuid);
    }
  }

  return files;
};
