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

    return [
      {
        uuid: file.uuid,
        alt: asText(file.text ?? file.filename),
        ratio: "",
        src: file.image?.url ?? file.url ?? null
      }
    ];
  });
};

/**
 * Flattens blocks into what the previews and the overwrite toggle need:
 * one caption, previewable images and the original files
 *
 * Blocks without a text of their own, image captions and the video
 * itself only contribute their poster image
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

    // image blocks carry a file, video blocks their poster
    const file =
      firstFile(block?.content?.image) ?? firstFile(block?.content?.poster);
    // images can point to a web url instead, videos never can
    const external =
      block?.type === "video" ? "" : asText(block?.content?.src);
    // since Kirby 6 the file is only a uuid, its url and text come
    // from the resolved item props (`$helper.items()`) instead
    const src = file?.image?.url || file?.url || external || null;

    if (src !== null || file !== null) {
      images.push({
        uuid: file?.uuid ?? null,
        alt: asText(block?.content?.alt) || asText(file?.text),
        ratio: asText(block?.content?.ratio),
        src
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
