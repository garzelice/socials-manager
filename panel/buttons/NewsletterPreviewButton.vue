<script setup lang="ts">
import { ref } from "vue";
import { usePanel } from "~/composables/panel";

const props = defineProps<{
  disabled?: boolean;
  icon?: string;
  page?: string;
  text?: string;
}>();

const panel = usePanel();
const isLoading = ref(false);

/**
 * Renders the newsletter email of the saved content on the server
 * and shows it in a dialog.
 */
const preview = async (): Promise<void> => {
  // the email is rendered on the server from the saved
  // content, so unsaved changes would be missing from it
  if (panel.content.hasDiff() === true) {
    panel.notification.info("Bitte zuerst speichern");
    return;
  }

  isLoading.value = true;

  try {
    const data = await panel.api.post<{ html?: unknown; title?: string }>(
      "garzelice-social/newsletter/preview",
      { page: props.page }
    );

    const html = data?.html;

    if (typeof html !== "string") {
      throw new Error("Kein HTML zurückgegeben");
    }

    panel.dialog.open({
      component: "k-newsletter-preview-dialog",
      props: {
        html: `
                Hallo
                ${html}
                `,
        title: `Newsletter-Vorschau: ${data.title ?? ""}`.trim()
      }
    });
  } catch (error) {
    panel.notification.error(error);
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <k-button
    :icon="isLoading ? 'loader' : icon"
    :text="text"
    :disabled="disabled || isLoading"
    size="sm"
    variant="filled"
    @click="preview"
  />
</template>
