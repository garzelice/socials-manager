<script setup lang="ts">
import { computed } from "vue";

const props = defineProps<{
  column?: unknown;
  disabled?: boolean;
  field?: unknown;
  row?: Record<string, unknown>;
  value?: string;
}>();

/**
 * Table cell for the "Termin" column of the posts table: the date label
 * of the post, with a sub line when the date is only a rough period
 * (`dateLabel` joins the period with an en dash, fixed dates never
 * contain one).
 *
 * The column type is `post-date` (not `date`) on purpose: Kirby prefers
 * `<type>-field-preview` over `<type>-cell` components, and the built-in
 * `k-date-field-preview` would re-parse the already formatted label.
 */
const isFuzzy = computed(() => String(props.value ?? "").includes("–"));
</script>

<template>
  <span class="k-post-date" :data-fuzzy="isFuzzy">
    <span class="k-post-date-main">{{ value }}</span>
  </span>
</template>
