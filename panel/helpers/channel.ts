import type { ImageDef, PostContent } from "~/types";
import { asFiles, asImageDefs, blockFiles, flattenBlocks } from "./files";
import { asText } from "./text";

/**
 * The text a channel works with: its own textarea when the overwrite toggle
 * is on, otherwise the text flattened out of the post's blocks.
 *
 * Mirrors what the previews show, but reads the live content, so unsaved
 * changes are included.
 */
export const channelText = (
  channel: string | undefined,
  content: PostContent
): string => {
  const blocks = flattenBlocks(content.blocks);

  if (channel === "instagram") {
    return content.instagram_text_overwrite === true
      ? asText(content.instagram_caption)
      : blocks.text;
  }

  return content.telegram_text_overwrite === true
    ? asText(content.telegram_text)
    : blocks.text;
};

/**
 * The files a channel works with, in the order they appear in the post:
 * the channel's own files field when the overwrite toggle is on, otherwise
 * the files referenced by the post's blocks.
 *
 * Returns uuid strings, which the server looks the files up by.
 */
export const channelMedia = (
  channel: string | undefined,
  content: PostContent
): string[] => {
  if (channel === "instagram") {
    return content.instagram_images_overwrite === true
      ? asFiles(content.instagram_images)
      : blockFiles(content.blocks);
  }

  return content.telegram_images_overwrite === true
    ? asFiles(content.telegram_images)
    : blockFiles(content.blocks);
};

/**
 * The slides a channel preview shows, in the order they appear in the
 * post: the channel's own files field when the overwrite toggle is on,
 * otherwise the media of the post's blocks.
 *
 * Same source as `channelMedia()`, but with everything a preview can
 * render: videos by their poster, and images that live at a web url
 * instead of a file.
 */
export const channelImages = (
  channel: string | undefined,
  content: PostContent
): ImageDef[] => {
  if (channel === "instagram") {
    return content.instagram_images_overwrite === true
      ? asImageDefs(content.instagram_images)
      : flattenBlocks(content.blocks).images;
  }

  return content.telegram_images_overwrite === true
    ? asImageDefs(content.telegram_images)
    : flattenBlocks(content.blocks).images;
};
