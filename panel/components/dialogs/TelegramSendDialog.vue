<script setup lang="ts">
import { computed } from "vue";

/**
 * Dialog that confirms the Telegram send: the target group, what would
 * go out (media count, the resolved text) and how the text rides along
 * – as caption on the first media or as its own message.
 *
 * Everything comes from the server's preview of the saved content, so
 * the dialog shows what will actually be posted.
 */
const props = withDefaults(
  defineProps<{
    asCaption?: boolean;
    chat?: { title?: string };
    media?: number;
    size?: string;
    text?: string;
    title?: string;
    visible?: boolean;
  }>(),
  {
    asCaption: false,
    chat: () => ({}),
    media: 0,
    size: "medium",
    text: "",
    title: "Telegram senden",
    visible: true
  }
);

const emit = defineEmits<{
  cancel: [];
  submit: [];
}>();

const group = computed(() => props.chat?.title ?? "unbekannte Gruppe");

const how = computed(() => {
  if (props.media === 0) {
    return "Keine Medien im Post – nur der Text wird gesendet.";
  }

  const media =
    props.media === 1 ? "1 Medium wird" : `${props.media} Medien werden`;

  const text = props.text
    ? `, dazu der Text${props.asCaption ? " als Bildunterschrift" : " als eigene Nachricht"}`
    : "";

  return `${media}${text}.`;
});
</script>

<template>
  <k-dialog
    :visible="visible"
    :size="size"
    :title="title"
    cancel-button="Abbrechen"
    submit-button="Senden"
    @cancel="emit('cancel')"
    @submit="emit('submit')"
  >
    <p class="k-telegram-send-group">
      An Gruppe <strong>„{{ group }}“</strong>:
    </p>
    <p class="k-telegram-send-info">{{ how }}</p>
    <div v-if="text" class="k-telegram-send-text">{{ text }}</div>
  </k-dialog>
</template>
