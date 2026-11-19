<script setup lang="ts">
import { ref } from "vue";
import { usePanel } from "~/composables/panel";

const props = defineProps<{
  active?: boolean;
  page?: string;
}>();

/**
 * Shown below the date settings when the post was manually sorted via
 * drag & drop (invisible `sort_key`). The link revokes the key, so the
 * post sorts by its date again.
 */
const panel = usePanel();
const done = ref(false);
const isResetting = ref(false);

const reset = async (): Promise<void> => {
  // while the form holds unsaved changes, saving later would
  // write the old sort key back (the hidden `sort_key` field
  // is part of the form), so the key can only be revoked on
  // a clean form
  if (panel.content.hasDiff() === true) {
    panel.notification.info("Bitte zuerst speichern");
    return;
  }

  isResetting.value = true;

  try {
    await panel.api.post("garzelice-social/unsort", {
      page: props.page
    });

    done.value = true;
    panel.notification.success();
  } catch (error) {
    panel.notification.error(error);
  } finally {
    isResetting.value = false;
  }
};
</script>

<template>
  <k-field v-if="active && done === false" :input="false" class="k-sort-key-reset">
    <k-text size="small">
      <k-link :to="reset">
        {{ isResetting ? "Wird zurückgesetzt …" : "Manuelle Sortierung zurücksetzen" }}
      </k-link>
    </k-text>
  </k-field>
</template>
