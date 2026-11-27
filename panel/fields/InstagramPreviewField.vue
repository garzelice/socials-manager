<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from "vue";
import { useChannelPreview } from "~/composables/channel-preview";
import { useClamp } from "~/composables/clamp";
import { account as defaultAccount } from "~/data";
import type { PreviewProfile } from "~/types";

const props = withDefaults(
  defineProps<{
    account?: PreviewProfile;
    label?: string;
  }>(),
  {
    account: () => ({})
  }
);

const current = ref(0);
const textElement = useTemplateRef<HTMLElement>("text");

const { text, slides } = useChannelPreview("instagram");
const { expanded, isTruncated, measure } = useClamp(text, textElement);

const profile = computed<PreviewProfile>(() => ({
  ...defaultAccount,
  ...props.account
}));

const initials = computed(() =>
  String(profile.value.handle ?? "")
    .slice(0, 2)
    .toUpperCase()
);

const isCarousel = computed(() => slides.value.length > 1);

const goTo = (index: number): void => {
  const total = slides.value.length;

  if (total === 0) {
    return;
  }

  current.value = (index + total) % total;
};

watch(slides, () => {
  current.value = 0;
  nextTick(measure);
});
</script>

<template>
  <k-field :input="false" :label="label" class="k-instagram-preview">
    <article class="k-instagram-post">
      <header class="k-instagram-post-header">
        <span class="k-instagram-avatar">
          <img v-if="profile.avatar" :src="profile.avatar" alt="" />
          <span v-else>{{ initials }}</span>
        </span>
        <strong class="k-instagram-handle">{{ profile.handle }}</strong>
        <k-icon class="k-instagram-menu" type="dots" />
      </header>

      <div v-if="slides.length" class="k-instagram-carousel">
        <div
          class="k-instagram-slides"
          :style="{ transform: 'translateX(-' + current * 100 + '%)' }"
        >
          <figure
            v-for="(slide, index) in slides"
            :key="String(slide.src) + index"
            class="k-instagram-slide"
          >
            <k-image-frame
              v-if="slide.src"
              :src="slide.src"
              :alt="slide.alt"
              cover
              :ratio="slide.ratio || '4/5'"
            />
            <div v-else class="k-social-video-empty"></div>
            <span v-if="slide.type === 'video'" class="k-social-play">
              <k-icon type="play" />
            </span>
          </figure>
        </div>

        <template v-if="isCarousel">
          <button
            class="k-instagram-nav k-instagram-nav-before"
            type="button"
            :aria-label="$t('prev')"
            @click="goTo(current - 1)"
          >
            <k-icon type="angle-left" />
          </button>
          <button
            class="k-instagram-nav k-instagram-nav-after"
            type="button"
            :aria-label="$t('next')"
            @click="goTo(current + 1)"
          >
            <k-icon type="angle-right" />
          </button>
          <div class="k-instagram-dots">
            <button
              v-for="(slide, index) in slides"
              :key="'dot-' + index"
              type="button"
              :aria-label="(index + 1) + ' / ' + slides.length"
              class="k-instagram-dot"
              :class="{ 'k-instagram-dot-active': index === current }"
              @click="goTo(index)"
            />
          </div>
        </template>
      </div>

      <div v-else class="k-instagram-empty">
        <k-icon type="image" />
        <span>{{ $t("field.files.empty") }}</span>
      </div>

      <div class="k-instagram-actions">
        <span class="k-instagram-actions-group">
          <k-icon type="heart" />
          <k-icon type="chat" />
          <k-icon type="share" />
        </span>
        <k-icon type="book" />
      </div>

      <p class="k-instagram-caption">
        <strong class="k-instagram-handle">{{ profile.handle }}</strong>
        <span
          v-if="text"
          ref="text"
          class="k-instagram-caption-text"
          :class="{ 'k-instagram-caption-clamped': isTruncated && !expanded }"
        >{{ text }}</span>
        <button
          v-if="text && isTruncated && !expanded"
          type="button"
          class="k-instagram-more"
          @click="expanded = true"
        >{{ $t("more") }}</button>
      </p>
    </article>
  </k-field>
</template>
