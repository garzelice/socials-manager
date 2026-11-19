<script setup lang="ts">
import { useChannelDownload } from "~/composables/channel-download";

const props = defineProps<{
  channel?: string;
  disabled?: boolean;
  icon?: string;
  page?: string;
  text?: string;
}>();

const { isDownloading, uuids, downloadMedia } = useChannelDownload(
  () => props.channel,
  () => props.page
);
</script>

<template>
  <k-button
    :icon="isDownloading ? 'loader' : icon"
    :text="text"
    :disabled="disabled || isDownloading || uuids.length === 0"
    size="sm"
    variant="filled"
    @click="downloadMedia"
  />
</template>
