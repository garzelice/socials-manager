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
const isSending = ref(false);

/**
 * Sends the rendered newsletter to the email address of the user who
 * is logged in. listmonk only tests existing campaigns, so a draft
 * is created for the moment and removed again. Checks the email
 * in a real inbox before the campaign goes out.
 */
const send = async (): Promise<void> => {
  // the email is rendered on the server from the saved
  // content, so unsaved changes would be missing from it
  if (panel.content.hasDiff() === true) {
    panel.notification.info("Bitte zuerst speichern");
    return;
  }

  isSending.value = true;

  try {
    const data = await panel.api.post<{ email?: string }>(
      "garzelice-social/newsletter/test",
      { page: props.page }
    );

    if (data?.email) {
      panel.notification.success(
        `Testmail an ${data.email} gesendet`
      );
    } else {
      panel.notification.error(
        "listmonk hat die Testmail nicht angenommen"
      );
    }
  } catch (error) {
    panel.notification.error(error);
  } finally {
    isSending.value = false;
  }
};
</script>

<template>
  <k-button
    :icon="isSending ? 'loader' : icon"
    :text="text"
    :disabled="disabled || isSending"
    size="sm"
    variant="filled"
    @click="send"
  />
</template>
