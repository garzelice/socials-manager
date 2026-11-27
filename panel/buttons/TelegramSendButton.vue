<script setup lang="ts">
import { ref, useTemplateRef } from "vue";
import { useChannelCaption } from "~/composables/channel-caption";
import { useChannelDownload } from "~/composables/channel-download";
import { usePanel } from "~/composables/panel";

/** The bits of `k-dropdown` this button uses. */
interface Dropdown {
  toggle: (target: HTMLElement) => void;
}

const props = withDefaults(
  defineProps<{
    channel?: string;
    copy?: { icon?: string; text?: string };
    disabled?: boolean;
    download?: { icon?: string; text?: string };
    icon?: string;
    page?: string;
    text?: string;
  }>(),
  {
    copy: () => ({}),
    download: () => ({})
  }
);

const panel = usePanel();
const isLoading = ref(false);
const dropdown = useTemplateRef<Dropdown>("dropdown");

const { caption, copyCaption } = useChannelCaption(() => props.channel);
const { isDownloading, uuids, downloadMedia } = useChannelDownload(
  () => props.channel,
  () => props.page
);

const toggleDropdown = (event: MouseEvent): void => {
  const target = event.currentTarget;

  if (target instanceof HTMLElement) {
    dropdown.value?.toggle(target);
  }
};

/**
 * Sends the saved post to the configured Telegram group. A preview
 * dialog shows what would go out first; the send works from the
 * saved content, so unsaved changes would be missing from it.
 */
const send = async (): Promise<void> => {
  // the post is sent from the saved content, so unsaved
  // changes would be missing from it
  if (panel.content.hasDiff() === true) {
    panel.notification.info("Bitte zuerst speichern");
    return;
  }

  isLoading.value = true;

  try {
    const preview = await panel.api.post<{
      asCaption?: boolean;
      chat?: { title?: string };
      media?: number;
      photos?: number;
      text?: string;
      videos?: number;
    }>("garzelice-social/telegram/preview", { page: props.page });

    panel.dialog.open({
      component: "k-telegram-send-dialog",
      props: {
        asCaption: preview?.asCaption === true,
        chat: preview?.chat ?? {},
        media: preview?.media ?? 0,
        photos: preview?.photos ?? 0,
        text: preview?.text ?? "",
        videos: preview?.videos ?? 0
      },
      on: {
        // the dialog stays open until the post went
        // out, so a failed send can be tried again
        // without opening the dialog again
        submit: () => confirm()
      }
    });
  } catch (error) {
    panel.notification.error(error);
  } finally {
    isLoading.value = false;
  }
};

const confirm = async (): Promise<void> => {
  isLoading.value = true;

  try {
    const data = await panel.api.post<{
      chat?: { title?: string };
      published?: boolean;
    }>("garzelice-social/telegram/send", { page: props.page });

    panel.dialog.close();

    const group = data?.chat?.title ?? "Telegram";

    panel.notification.success(`Auf „${group}“ gesendet`);

    if (data?.published === false) {
      panel.notification.info(
        "Der Post konnte nicht als Telegram veröffentlicht markiert werden"
      );
    }

    // the published toggle changed on the server, so the
    // view is reloaded to show it
    panel.reload?.();
  } catch (error) {
    panel.notification.error(error);
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <k-button-group layout="collapsed">
    <k-button
      :icon="isLoading ? 'loader' : icon"
      :text="text"
      :disabled="disabled || isLoading"
      size="sm"
      variant="filled"
      @click="send"
    />
    <k-button
      icon="dots"
      size="sm"
      variant="filled"
      @click="toggleDropdown"
    />
    <k-dropdown ref="dropdown" align-x="end">
      <k-dropdown-item
        :icon="copy.icon"
        :text="copy.text"
        :disabled="disabled || caption === ''"
        @click="copyCaption"
      />
      <k-dropdown-item
        :icon="download.icon"
        :text="download.text"
        :disabled="disabled || isDownloading || uuids.length === 0"
        @click="downloadMedia"
      />
    </k-dropdown>
  </k-button-group>
</template>
