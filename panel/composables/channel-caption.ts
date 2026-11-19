import { computed, toValue, type MaybeRefOrGetter } from "vue";
import { channelText } from "~/helpers/channel";
import { useLiveContent } from "./live-content";
import { useHelper, usePanel } from "./panel";

/**
 * The caption/message text of the current channel plus copying it to
 * the clipboard.
 */
export const useChannelCaption = (
  channel: MaybeRefOrGetter<string | undefined>
) => {
  const panel = usePanel();
  const helper = useHelper();
  const content = useLiveContent();

  const caption = computed(() => channelText(toValue(channel), content.value));

  const copyCaption = (): void => {
    if (caption.value === "") {
      return;
    }

    helper.clipboard.write(caption.value);
    panel.notification.success("Text kopiert");
  };

  return { caption, copyCaption };
};
