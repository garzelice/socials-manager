<script setup lang="ts">
import { computed } from "vue";

/**
 * Dialog that confirms the Telegram send: the target group, what would
 * go out (photos and videos, the resolved text) and how the text rides
 * along – as caption on the first media or as its own message.
 *
 * Everything comes from the server's preview of the saved content, so
 * the dialog shows what will actually be posted.
 */
const props = withDefaults(
  defineProps<{
    asCaption?: boolean;
    chat?: { title?: string };
    media?: number;
    photos?: number;
    size?: string;
    text?: string;
    title?: string;
    videos?: number;
    visible?: boolean;
  }>(),
  {
    asCaption: false,
    chat: () => ({}),
    media: 0,
    photos: 0,
    size: "medium",
    text: "",
    title: "Telegram senden",
    videos: 0,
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

  const parts: string[] = [];

  if (props.photos > 0) {
    parts.push(props.photos === 1 ? "1 Bild" : `${props.photos} Bilder`);
  }

  if (props.videos > 0) {
    parts.push(props.videos === 1 ? "1 Video" : `${props.videos} Videos`);
  }

  // older previews only reported a total
  if (parts.length === 0) {
    parts.push(props.media === 1 ? "1 Medium" : `${props.media} Medien`);
  }

  const media = parts.join(" und ");
  const verb = props.media === 1 ? "wird" : "werden";
  const text = props.text
    ? `, dazu der Text${props.asCaption ? " als Beschriftung" : " als eigene Nachricht"}`
    : "";

  return `${media} ${verb}${text}.`;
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
