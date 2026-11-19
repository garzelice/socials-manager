<script setup lang="ts">
import { ref } from "vue";
import { usePanel } from "~/composables/panel";

interface NewsletterList {
  id: number | string;
  name: string;
  description?: string;
  subscribers?: number;
}

const props = defineProps<{
  disabled?: boolean;
  icon?: string;
  page?: string;
  text?: string;
}>();

const panel = usePanel();
const isSending = ref(false);

/**
 * Asks which lists the newsletter should go to, then creates the
 * campaign. The lists are read from listmonk on every click; whether
 * the delivery starts right away is decided by the `send` option,
 * so the dialog is labelled accordingly.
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
    const { lists, send: sendNow } = await panel.api.post<{
      lists?: NewsletterList[];
      send?: boolean;
    }>("garzelice-social/newsletter/lists", { page: props.page });

    if (lists?.length === 0) {
      panel.notification.error("listmonk hat keine aktive Liste");
      return;
    }

    panel.dialog.open({
      component: "k-newsletter-lists-dialog",
      props: {
        lists,
        submitButton: sendNow === true ? "Senden" : "Erstellen"
      },
      on: {
        // the dialog stays open until the campaign
        // went out, so a failed send can be tried
        // again without picking the lists again
        submit: (selected: string[]) => confirm(selected)
      }
    });
  } catch (error) {
    panel.notification.error(error);
  } finally {
    isSending.value = false;
  }
};

const confirm = async (selected: string[]): Promise<void> => {
  if (selected?.length === 0) {
    panel.notification.info("Bitte mindestens eine Liste auswählen");
    return;
  }

  isSending.value = true;

  try {
    const data = await panel.api.post<{
      url?: string;
      sent?: boolean;
      lists?: unknown[];
    }>("garzelice-social/newsletter", {
      page: props.page,
      lists: selected
    });

    panel.dialog.close();

    if (data?.url) {
      window.open(data.url, "_blank", "noopener");

      const lists = data.lists ?? [];

      panel.notification.success(
        data.sent === true
          ? `Newsletter an ${lists.length} ${lists.length === 1
            ? "Liste"
            : "Listen"
          } gesendet`
          : "Entwurf in listmonk erstellt"
      );
    } else {
      panel.notification.error(
        "listmonk hat keine Kampagne zurückgegeben"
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
