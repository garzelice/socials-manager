import { reactive, watch, type WatchSource } from "vue";
import type { ImageDef, MediaType, ResolvedItem, Slide } from "~/types";
import { useHelper, usePanel } from "./panel";

/**
 * Resolves the file uuids of a channel's images into Panel item props.
 *
 * Since Kirby 6 the panel content holds plain file uuids, so their urls
 * and texts have to be requested. `$helper.items()` batches the request
 * for all uuids of this tick into one call.
 */
export const useResolvedItems = (uuids: WatchSource<string[]>) => {
  const panel = usePanel();
  const helper = useHelper();
  const resolved = reactive<Record<string, ResolvedItem | null>>({});

  const resolveItems = async (ids: string[]): Promise<void> => {
    const missing = ids.filter((uuid) => resolved[uuid] === undefined);

    if (missing.length === 0) {
      return;
    }

    try {
      const items = (await helper.items("items/files", missing)) as (
        | ResolvedItem
        | undefined
      )[];

      for (const [index, uuid] of missing.entries()) {
        resolved[uuid] = items[index] ?? null;
      }
    } catch (error) {
      panel.notification.error(error);
    }
  };

  watch(uuids, resolveItems, { immediate: true });

  /**
   * One media definition plus its resolved item props as a slide:
   * the url and the alt text come from the item when the definition
   * cannot derive them itself. A video is always shown through a
   * poster/thumbnail – an item's `url` would point at the video file.
   */
  const resolveImage = (image: ImageDef): Slide => {
    const item = typeof image.uuid === "string" ? resolved[image.uuid] : null;
    const isVideo =
      image.type === "video" ||
      (typeof item?.mime === "string" && item.mime.startsWith("video/"));
    const type: MediaType = isVideo === true ? "video" : "image";

    return {
      alt: image.alt || (item?.text ?? item?.filename ?? ""),
      ratio: image.ratio,
      src: isVideo === true
        ? image.src ?? item?.image?.url ?? null
        : image.src ?? item?.image?.url ?? item?.url ?? null,
      type
    };
  };

  return { resolved, resolveImage };
};
