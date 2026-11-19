<script setup lang="ts">
import { computed, ref } from "vue";

interface NewsletterList {
  id: number | string;
  name: string;
  description?: string;
  subscribers?: number;
}

/**
 * Dialog that asks which lists the newsletter should go to.
 *
 * The lists come from listmonk, none of them is configured – so a new
 * list shows up here on its own, and a newsletter can never go to a
 * list by accident.
 */
const props = withDefaults(
  defineProps<{
    lists?: NewsletterList[];
    size?: string;
    submitButton?: string;
    title?: string;
    visible?: boolean;
  }>(),
  {
    lists: () => [],
    size: "medium",
    submitButton: "Senden",
    title: "An welche Listen?",
    visible: true
  }
);

const emit = defineEmits<{
  cancel: [];
  submit: [selected: string[]];
}>();

const selected = ref<string[]>([]);

const info = (list: NewsletterList): string => {
  const count =
    typeof list.subscribers === "number" ? list.subscribers : 0;

  const people =
    count === 1 ? "1 Abonnent" : `${count} Abonnenten`;

  return list.description ? `${people} · ${list.description}` : people;
};

const options = computed(() =>
  props.lists.map((list) => ({
    value: list.id,
    text: list.name,
    info: info(list)
  }))
);
</script>

<template>
  <k-dialog
    :visible="visible"
    :size="size"
    :title="title"
    cancel-button="Abbrechen"
    :submit-button="submitButton"
    @cancel="emit('cancel')"
    @submit="emit('submit', selected)"
  >
    <k-checkboxes-input
      :options="options"
      :value="selected"
      @input="selected = $event"
    />
  </k-dialog>
</template>
