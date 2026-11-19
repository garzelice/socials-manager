<script setup lang="ts">
import { useChannelCaption } from "~/composables/channel-caption";

const props = defineProps<{
  channel?: string;
  disabled?: boolean;
  icon?: string;
  text?: string;
}>();

const { caption, copyCaption } = useChannelCaption(() => props.channel);
</script>

<template>
  <k-button
    :icon="icon"
    :text="text"
    :disabled="disabled || caption === ''"
    size="sm"
    variant="filled"
    @click="copyCaption"
  />
</template>
