<script setup lang="ts">
/**
 * Dialog that shows the newsletter email of a post, rendered by the
 * server from the saved content
 */
withDefaults(
  defineProps<{
    html?: string;
    size?: string;
    title?: string;
    visible?: boolean;
  }>(),
  {
    html: "",
    size: "large",
    title: "Newsletter-Vorschau",
    visible: true
  }
);

const emit = defineEmits<{
  cancel: [];
}>();
</script>

<template>
  <k-dialog
    :visible="visible"
    :size="size"
    :title="title"
    :cancel-button="false"
    :submit-button="false"
    @cancel="emit('cancel')"
  >
    <iframe
      class="k-newsletter-preview-frame"
      :srcdoc="html"
      sandbox=""
      title="Newsletter-Vorschau"
    />
  </k-dialog>
</template>
