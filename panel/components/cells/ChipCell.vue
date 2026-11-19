<script setup lang="ts">
import { computed } from "vue";
import { workflowStatus } from "~/data";

/**
 * Table cell for the "Status" column of the posts table:
 * a themed tag with a status dot (see the wireframe)
 */
const props = defineProps<{
  column?: unknown;
  disabled?: boolean;
  field?: unknown;
  row?: Record<string, unknown>;
  value?: string;
}>();

const status = computed(
  () =>
    workflowStatus[props.value ?? ""] ?? {
      label: props.value ?? "",
      theme: "light"
    }
);
</script>

<template>
  <k-tag :theme="status.theme" element="span" class="k-post-chip">
    <span class="k-post-chip-dot" />
    {{ status.label }}
  </k-tag>
</template>
