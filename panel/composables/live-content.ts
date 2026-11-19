import { computed, type ComputedRef } from "vue";
import type { PostContent } from "~/types";
import { usePanel } from "./panel";

/**
 * The live content of the post: the changes version includes unsaved
 * edits, so the previews and actions show exactly what a click on
 * publish would send out
 */
export const useLiveContent = (): ComputedRef<PostContent> => {
  const panel = usePanel();

  return computed(
    () => (panel.content.versions()?.changes ?? {}) as PostContent
  );
};
