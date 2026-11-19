import {
  nextTick,
  onMounted,
  ref,
  watch,
  type WatchSource
} from "vue";

/** A template ref, as `useTemplateRef()` returns it. */
interface ElementRef {
  readonly value: HTMLElement | null;
}

/**
 * Truncation handling shared by the caption and the message text
 *
 * The preview fields provide the `text` source and the element their
 * clamped text renders into.
 */
export const useClamp = (text: WatchSource<string>, element: ElementRef) => {
  const expanded = ref(false);
  const isTruncated = ref(false);

  const measure = (): void => {
    const target = element.value;

    isTruncated.value =
      target !== null &&
      target !== undefined &&
      target.scrollHeight > target.clientHeight + 1;
  };

  watch(text, () => {
    expanded.value = false;
    nextTick(measure);
  });

  onMounted(() => nextTick(measure));

  return { expanded, isTruncated, measure };
};
