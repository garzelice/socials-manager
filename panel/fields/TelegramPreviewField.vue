<script setup lang="ts">
import {
  computed,
  nextTick,
  onMounted,
  ref,
  useTemplateRef,
  watch
} from "vue";
import { useChannelPreview } from "~/composables/channel-preview";
import { useClamp } from "~/composables/clamp";
import { channel as defaultChannel, labels } from "~/data";
import type { PreviewProfile } from "~/types";

const props = withDefaults(
  defineProps<{
    channel?: PreviewProfile;
    label?: string;
  }>(),
  {
    channel: () => ({})
  }
);

const time = ref("");
const textElement = useTemplateRef<HTMLElement>("text");

const { text, slides } = useChannelPreview("telegram");
const { expanded, isTruncated, measure } = useClamp(text, textElement);

const profile = computed<PreviewProfile>(() => ({
  ...defaultChannel,
  ...props.channel
}));

const initials = computed(() =>
  String(profile.value.name ?? "")
    .slice(0, 2)
    .toUpperCase()
);

const layout = computed(
  () =>
    ["one", "two", "three", "grid"][Math.min(slides.value.length, 4) - 1] ??
    "one"
);

const media = computed(() => {
  const count = slides.value.length;
  const shown = Math.min(count, 4);

  return slides.value.slice(0, shown).map((slide, index) => ({
    ...slide,
    hidden: index === shown - 1 && count > shown ? count - shown : 0,
    ratio:
      slide.ratio ||
      (count === 1
        ? "4/3"
        : count === 3 && index === 0
          ? "3/2"
          : "1/1")
  }));
});

const clock = (): string =>
  new Date().toLocaleTimeString([], {
    hour: "2-digit",
    minute: "2-digit"
  });

watch(slides, () => {
  nextTick(measure);
});

onMounted(() => {
  time.value = clock();
});
</script>

<template>
  <k-field :input="false" :label="label" class="k-telegram-preview">
    <article class="k-telegram-chat">
      <header class="k-telegram-chat-header">
        <span class="k-telegram-avatar">
          <img v-if="profile.avatar" :src="profile.avatar" alt="" />
          <span v-else>{{ initials }}</span>
        </span>
        <span class="k-telegram-identity">
          <strong class="k-telegram-name">{{ profile.name }}</strong>
          <small class="k-telegram-subtitle">{{ profile.subtitle }}</small>
        </span>
        <k-icon class="k-telegram-menu" type="dots" />
      </header>

      <div class="k-telegram-messages">
        <div
          v-if="text || slides.length"
          class="k-telegram-bubble"
          :class="{ 'k-telegram-bubble-media': slides.length }"
        >
          <div
            v-if="slides.length"
            class="k-telegram-media"
            :class="'k-telegram-media-' + layout"
          >
            <figure
              v-for="(slide, index) in media"
              :key="String(slide.src) + index"
              class="k-telegram-slide"
            >
              <k-image-frame
                v-if="slide.src"
                :src="slide.src"
                :alt="slide.alt"
                cover
                :ratio="slide.ratio"
              />
              <div v-else class="k-social-video-empty"></div>
              <span v-if="slide.type === 'video'" class="k-social-play">
                <k-icon type="play" />
              </span>
              <span v-if="slide.hidden" class="k-telegram-slide-hidden">
                +{{ slide.hidden }}
              </span>
            </figure>
          </div>

          <div class="k-telegram-body">
            <p v-if="text" class="k-telegram-text">
              <span
                ref="text"
                class="k-telegram-text-content"
                :class="{ 'k-telegram-text-clamped': isTruncated && !expanded }"
              >{{ text }}</span>
              <button
                v-if="isTruncated && !expanded"
                type="button"
                class="k-telegram-more"
                @click="expanded = true"
              >{{ $t("more") }}</button>
            </p>

            <span class="k-telegram-time">{{ time }}</span>
          </div>
        </div>

        <p v-else class="k-telegram-empty">
          <k-icon type="chat" />
          <span>{{ labels.empty }}</span>
        </p>
      </div>
    </article>
  </k-field>
</template>
