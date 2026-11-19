<script setup lang="ts">
import { computed } from "vue";

/**
 * Table cell for the "Zuständig" column of the posts table:
 * initials avatar and the name of the responsible person, plus
 * the review person on a second line when one is set
 */
const props = defineProps<{
  column?: unknown;
  disabled?: boolean;
  field?: unknown;
  row?: {
    reviewer?: string;
    [key: string]: unknown;
  };
  value?: string;
}>();

/**
 * "Niemand" comes from `PostPage::assignee()` for
 * posts without a responsible person
 */
const unassigned = computed(() => props.value === "Niemand");

const initials = computed(() => {
  if (unassigned.value === true) {
    return "–";
  }

  return String(props.value ?? "")
    .split(" ")
    .filter((part) => part !== "")
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join("");
});

/**
 * `reviewer` is added to the row by `PostsListField::row()`
 */
const reviewer = computed(() => props.row?.reviewer ?? "");
</script>

<template>
  <span class="k-post-user-group">
    <span
      class="k-post-user"
      :data-empty="unassigned"
      :title="'Hauptverantwortlich: ' + value"
    >
      <span class="k-post-user-avatar">{{ initials }}</span>
      <span class="k-post-user-name">{{ value }}</span>
    </span>
    <span
      v-if="reviewer"
      class="k-post-user k-post-user--review"
      :title="'Review: ' + reviewer"
    >
      <span class="k-post-user-avatar k-post-user-avatar--review">
        <k-icon type="preview" />
      </span>
      <span class="k-post-user-name">{{ reviewer }}</span>
    </span>
  </span>
</template>
