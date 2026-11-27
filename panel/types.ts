/**
 * The shape of the post content as the Panel sends it.
 *
 * Values are `unknown` on purpose: the Panel only promises field values,
 * and the helpers narrow them where they actually know what to expect.
 */
export interface PostContent {
  blocks?: unknown;
  instagram_caption?: unknown;
  instagram_images?: unknown;
  instagram_images_overwrite?: unknown;
  instagram_text_overwrite?: unknown;
  telegram_images?: unknown;
  telegram_images_overwrite?: unknown;
  telegram_text?: unknown;
  telegram_text_overwrite?: unknown;
  [field: string]: unknown;
}

export interface PostBlockContent {
  text?: unknown;
  image?: unknown;
  poster?: unknown;
  video?: unknown;
  src?: unknown;
  alt?: unknown;
  ratio?: unknown;
  [key: string]: unknown;
}

export interface PostBlock {
  type?: string;
  isHidden?: boolean;
  content?: PostBlockContent | null;
  [key: string]: unknown;
}

/**
 * A file reference after `firstFile()`: Kirby 6 sends plain uuid strings,
 * older content may still hold file objects.
 */
export interface FileRef {
  uuid: string;
  url?: string | null;
  filename?: string;
  text?: string;
  image?: { url?: string | null } | null;
  mime?: string;
  [key: string]: unknown;
}

/** Whether a preview slide shows an image or a video (by its poster). */
export type MediaType = "image" | "video";

/**
 * An image or a video the previews can render: the uuid is resolved into
 * item props by `$helper.items()`, the rest is derived from the value
 * itself. A video's `src` is its poster, never the video file itself.
 */
export interface ImageDef {
  uuid: string | null;
  alt: string;
  ratio: string;
  src: string | null;
  type?: MediaType;
}

/** A rendered preview slide, see `useResolvedItems()`. */
export interface Slide {
  alt: string;
  ratio: string;
  src: string | null;
  type: MediaType;
}

/** The item props of a file, as `$helper.items()` returns them. */
export interface ResolvedItem {
  text?: string;
  filename?: string;
  mime?: string;
  url?: string | null;
  image?: { url?: string | null } | null;
}

/** Identity of the account/channel a preview is rendered for. */
export interface PreviewProfile {
  handle?: string;
  name?: string;
  subtitle?: string;
  avatar?: string | null;
}

export interface WorkflowStatus {
  label: string;
  theme: string;
}
