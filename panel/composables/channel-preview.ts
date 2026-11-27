import { computed, toValue, type MaybeRefOrGetter } from "vue";
import { channelImages, channelText } from "~/helpers/channel";
import type { ImageDef, Slide } from "~/types";
import { useLiveContent } from "./live-content";
import { useResolvedItems } from "./resolved-items";

/**
 * Everything a channel preview shows: the live text, the image
 * definitions of the channel and the slides resolved from them.
 */
export const useChannelPreview = (
  channel: MaybeRefOrGetter<string | undefined>
) => {
  const content = useLiveContent();

  const text = computed(() => channelText(toValue(channel), content.value));
  const images = computed<ImageDef[]>(() =>
    channelImages(toValue(channel), content.value)
  );
  const uuids = computed(() => [
    ...new Set(
      images.value
        .map((image) => image.uuid)
        .filter((uuid): uuid is string => typeof uuid === "string")
    )
  ]);

  const { resolveImage } = useResolvedItems(uuids);
  const slides = computed<Slide[]>(() =>
    images.value
      .map(resolveImage)
      // a video without a poster still gets a slide, so it can be
      // shown as a placeholder with a play badge
      .filter((slide) => slide.src !== null || slide.type === "video")
  );

  return { content, text, images, uuids, slides };
};
