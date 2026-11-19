import { computed, ref, toValue, type MaybeRefOrGetter } from "vue";
import { channelMedia } from "~/helpers/channel";
import { saveFile } from "~/helpers/download";
import { useLiveContent } from "./live-content";
import { usePanel } from "./panel";

/**
 * Downloads the media of the current channel as a single zip file,
 * renumbered in the order they appear in the post.
 */
export const useChannelDownload = (
  channel: MaybeRefOrGetter<string | undefined>,
  page: MaybeRefOrGetter<string | undefined>
) => {
  const panel = usePanel();
  const content = useLiveContent();
  const isDownloading = ref(false);

  const endpoint = computed(() => {
    const base = String(panel.api.endpoint ?? "/api").replace(/\/+$/, "");

    return base + "/garzelice-social/media";
  });

  const media = computed(() =>
    channelMedia(toValue(channel), content.value)
  );

  /**
   * `channelMedia()` returns uuid strings since Kirby 6
   * (before, file objects that were reduced to their uuid)
   */
  const uuids = computed(() =>
    media.value.filter((uuid) => typeof uuid === "string")
  );

  const downloadMedia = async (): Promise<void> => {
    if (isDownloading.value === true || uuids.value.length === 0) {
      return;
    }

    isDownloading.value = true;

    try {
      await saveFile(
        await fetch(endpoint.value, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "content-type": "application/json",
            "x-csrf": panel.system.csrf,
            "x-language": panel.language.code ?? ""
          },
          body: JSON.stringify({
            page: toValue(page),
            channel: toValue(channel),
            files: uuids.value
          })
        })
      );
    } catch (error) {
      panel.notification.error(error);
    } finally {
      isDownloading.value = false;
    }
  };

  return { endpoint, isDownloading, media, uuids, downloadMedia };
};
