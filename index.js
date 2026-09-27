/**
 * Global Instagram account the preview is rendered for
 *
 * Can be overridden per section in the blueprint
 * (`account: { handle: …, avatar: … }`)
 */
const account = {
	handle: "garzelice",
	avatar: null
};

panel.plugin("garzelice/social", {
	fields: {
		"social-overwrite": {
			extends: "k-toggle-field",
			props: {
				copy: {
					type: [Object, Array],
					default: () => ({})
				}
			},
			watch: {
				value(active, previous) {
					if (active !== true || previous === true) {
						return;
					}

					const changes = this.$panel.content.versions().changes;

					for (const from in this.copy) {
						const to = this.copy[from];

						this.$set(changes, to, changes[from]);
					}
				}
			}
		}
	},
	sections: {
		"instagram-preview": {
			template: `
				<k-section :label="label" class="k-instagram-preview">
					<article class="k-instagram-post">
						<header class="k-instagram-post-header">
							<span class="k-instagram-avatar">
								<img
									v-if="profile.avatar"
									:src="profile.avatar"
									alt=""
								/>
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
								<k-image-frame
									v-for="(slide, index) in slides"
									:key="slide.src + index"
									:src="slide.src"
									:alt="slide.alt"
									cover
									ratio="4/5"
								/>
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
								v-if="caption"
								ref="caption"
								class="k-instagram-caption-text"
								:class="{ 'k-instagram-caption-clamped': isTruncated && !expanded }"
							>{{ caption }}</span>
							<button
								v-if="caption && isTruncated && !expanded"
								type="button"
								class="k-instagram-more"
								@click="expanded = true"
							>{{ $t("more") }}</button>
						</p>
					</article>
				</k-section>
			`,
			props: {
				account: {
					type: Object,
					default: () => ({})
				},
				content: {
					type: Object,
					default: () => ({})
				},
				label: String
			},
			data() {
				return {
					current: 0,
					expanded: false,
					isTruncated: false
				};
			},
			computed: {
				caption() {
					const value = this.overwrite
						? this.content.instagram_caption
						: this.content.text;

					return typeof value === "string" ? value : "";
				},
				initials() {
					return String(this.profile.handle ?? "")
						.slice(0, 2)
						.toUpperCase();
				},
				isCarousel() {
					return this.slides.length > 1;
				},
				overwrite() {
					return this.content.instagram_overwrite === true;
				},
				profile() {
					return {
						...account,
						...this.account
					};
				},
				slides() {
					const images = this.overwrite
						? this.content.instagram_images
						: this.content.images;

					if (Array.isArray(images) === false) {
						return [];
					}

					return images
						.map((image) => ({
							alt: image.text ?? image.filename ?? "",
							src: image.image?.url ?? image.url ?? null
						}))
						.filter((image) => image.src);
				}
			},
			watch: {
				caption() {
					this.expanded = false;
					this.$nextTick(this.measure);
				},
				slides() {
					this.current = 0;
					this.$nextTick(this.measure);
				}
			},
			mounted() {
				this.$nextTick(this.measure);
			},
			methods: {
				goTo(index) {
					const total = this.slides.length;

					if (total === 0) {
						return;
					}

					this.current = (index + total) % total;
				},
				measure() {
					const element = this.$refs.caption;

					this.isTruncated =
						element !== undefined &&
						element.scrollHeight > element.clientHeight + 1;
				}
			}
		}
	}
});
