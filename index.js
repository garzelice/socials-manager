/**
 * Global Instagram account the preview is rendered for
 *
 * Can be overridden per section in the blueprint
 * (`account: { handle: …, avatar: … }`)
 */
const account = {
	handle: "mauzen.festival",
	avatar: null
};

/**
 * Global Telegram channel the preview is rendered for
 *
 * Can be overridden per section in the blueprint
 * (`channel: { name: …, avatar: … }`)
 */
const channel = {
	name: "Mauzen Festival",
	subtitle: "3 subscribers",
	avatar: null
};

/**
 * Static texts the previews need, which the Panel has no translation for
 */
const labels = {
	composer: "Nachricht schreiben",
	empty: "Noch keine Nachricht"
};

/**
 * Turns Panel file objects into previewable images
 */
const normalizeImages = (images) => {
	if (Array.isArray(images) === false) {
		return [];
	}

	return images
		.filter((image) => image !== null && image !== undefined)
		.map((image) => ({
			alt: image.text ?? image.filename ?? "",
			src: image.image?.url ?? image.url ?? null
		}))
		.filter((image) => image.src);
};

const asText = (value) => (typeof value === "string" ? value : "");

const entities = {
	amp: "&",
	apos: "'",
	gt: ">",
	hellip: "…",
	lt: "<",
	mdash: "—",
	nbsp: " ",
	ndash: "–",
	quot: '"'
};

const decodeEntities = (value) =>
	value.replace(/&(#x?[0-9a-f]+|[a-z]+);/gi, (entity, code) => {
		if (code[0] === "#") {
			const point =
				code[1] === "x" || code[1] === "X"
					? parseInt(code.slice(2), 16)
					: parseInt(code.slice(1), 10);

			return Number.isNaN(point) === false && point <= 0x10ffff
				? String.fromCodePoint(point)
				: entity;
		}

		return entities[code.toLowerCase()] ?? entity;
	});

/**
 * The writer and list fields of the textual blocks store HTML, while
 * Instagram and Telegram only accept plain text
 */
const htmlToText = (value) => {
	const html = asText(value);

	if (html === "") {
		return "";
	}

	return decodeEntities(
		html
			// whitespace between tags is never content
			.replace(/>\s+</g, "><")
			.replace(/<br\s*\/?>/gi, "\n")
			// every item of a list starts a new line
			.replace(/<li[^>]*>/gi, "\n")
			.replace(/<\/(?:p|div|h[1-6]|blockquote|pre)>/gi, "\n\n")
			.replace(/<[^>]*>/g, "")
	)
		.replace(/^[^\S\n]+/gm, "")
		.replace(/[^\S\n]+$/gm, "")
		.replace(/\n{3,}/g, "\n\n")
		.trim();
};

/**
 * Text of a block, with the items of a list block kept on their own lines
 */
const blockText = (block) => {
	const value = block?.content?.text;

	// the panel sends the items of a list as an array …
	if (Array.isArray(value) === true) {
		return value
			.map((line) => asText(line).trim())
			.filter((line) => line !== "")
			.join("\n");
	}

	// … and everything else as html
	return htmlToText(value);
};

/**
 * First file of a files field value, which the Panel always sends as
 * an array, no matter if the field allows only a single file
 */
const firstFile = (value) => {
	const file = Array.isArray(value) === true ? value[0] : value;

	if (file === null || typeof file !== "object") {
		return null;
	}

	return typeof file.uuid === "string" || typeof file.id === "string"
		? file
		: null;
};

/**
 * Flattens blocks into what the previews and the overwrite toggle need:
 * one caption, previewable images and the original files
 *
 * Blocks without a text of their own, image captions and the video
 * itself only contribute their poster image
 */
const flattenBlocks = (blocks) => {
	const text = [];
	const images = [];
	const files = [];

	if (Array.isArray(blocks) === false) {
		return { text: "", images, files };
	}

	for (const block of blocks) {
		if (block?.isHidden === true) {
			continue;
		}

		const part = blockText(block);

		if (part !== "") {
			text.push(part);
		}

		// image blocks carry a file, video blocks their poster
		const file =
			firstFile(block?.content?.image) ?? firstFile(block?.content?.poster);
		// images can point to a web url instead, videos never can
		const external =
			block?.type === "video" ? "" : asText(block?.content?.src);
		const src = file?.image?.url || file?.url || external || null;

		if (src !== null) {
			images.push({
				alt: asText(block?.content?.alt) || asText(file?.text),
				ratio: asText(block?.content?.ratio),
				src
			});
		}

		if (file !== null) {
			files.push(file);
		}
	}

	return { text: text.join("\n\n"), images, files };
};

/**
 * Truncation handling shared by the caption and the message text
 *
 * Sections provide a `text` computed and render a `ref="text"` element
 */
const clamp = {
	data() {
		return {
			expanded: false,
			isTruncated: false
		};
	},
	watch: {
		text() {
			this.expanded = false;
			this.$nextTick(this.measure);
		}
	},
	mounted() {
		this.$nextTick(this.measure);
	},
	methods: {
		measure() {
			const element = this.$refs.text;

			this.isTruncated =
				element !== undefined &&
				element.scrollHeight > element.clientHeight + 1;
		}
	}
};

panel.plugin("garzelice/social", {
	fields: {
		"social-overwrite": {
			extends: "k-toggle-field",
			props: {
				copy: {
					type: [Object, Array],
					default: () => ({})
				},
				source: {
					type: String,
					default: "blocks"
				}
			},
			watch: {
				value(active, previous) {
					if (active !== true || previous === true) {
						return;
					}

					const changes = this.$panel.content.versions().changes;
					const { text, files } = flattenBlocks(changes[this.source]);
					const source = { text, images: files };

					for (const part in this.copy) {
						if (part in source) {
							this.$set(changes, this.copy[part], source[part]);
						}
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
									:ratio="slide.ratio || '4/5'"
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
				</k-section>
			`,
			mixins: [clamp],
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
					current: 0
				};
			},
			computed: {
				text() {
					return this.source.text;
				},
				initials() {
					return String(this.profile.handle ?? "")
						.slice(0, 2)
						.toUpperCase();
				},
				isCarousel() {
					return this.slides.length > 1;
				},
				profile() {
					return {
						...account,
						...this.account
					};
				},
				slides() {
					return this.source.images;
				},
				source() {
					const blocks = flattenBlocks(this.content.blocks);

					return {
						text:
							this.content.instagram_text_overwrite === true
								? asText(this.content.instagram_caption)
								: blocks.text,
						images:
							this.content.instagram_images_overwrite === true
								? normalizeImages(this.content.instagram_images)
								: blocks.images
					};
				}
			},
			watch: {
				slides() {
					this.current = 0;
					this.$nextTick(this.measure);
				}
			},
			methods: {
				goTo(index) {
					const total = this.slides.length;

					if (total === 0) {
						return;
					}

					this.current = (index + total) % total;
				}
			}
		},
		"telegram-preview": {
			template: `
				<k-section :label="label" class="k-telegram-preview">
					<article class="k-telegram-chat">
						<header class="k-telegram-chat-header">
							<span class="k-telegram-avatar">
								<img
									v-if="profile.avatar"
									:src="profile.avatar"
									alt=""
								/>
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
										:key="slide.src + index"
										class="k-telegram-slide"
									>
										<k-image-frame
											:src="slide.src"
											:alt="slide.alt"
											cover
											:ratio="slide.ratio"
										/>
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
				</k-section>
			`,
			mixins: [clamp],
			props: {
				channel: {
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
					time: ""
				};
			},
			computed: {
				text() {
					return this.source.text;
				},
				initials() {
					return String(this.profile.name ?? "")
						.slice(0, 2)
						.toUpperCase();
				},
				labels() {
					return labels;
				},
				layout() {
					return ["one", "two", "three", "grid"][
						Math.min(this.slides.length, 4) - 1
					] ?? "one";
				},
				media() {
					const count = this.slides.length;
					const shown = Math.min(count, 4);

					return this.slides.slice(0, shown).map((slide, index) => ({
						...slide,
						hidden:
							index === shown - 1 && count > shown ? count - shown : 0,
						ratio:
							slide.ratio ||
							(count === 1
								? "4/3"
								: count === 3 && index === 0
									? "3/2"
									: "1/1")
					}));
				},
				profile() {
					return {
						...channel,
						...this.channel
					};
				},
				slides() {
					return this.source.images;
				},
				source() {
					const blocks = flattenBlocks(this.content.blocks);

					return {
						text:
							this.content.telegram_text_overwrite === true
								? asText(this.content.telegram_text)
								: blocks.text,
						images:
							this.content.telegram_images_overwrite === true
								? normalizeImages(this.content.telegram_images)
								: blocks.images
					};
				}
			},
			watch: {
				slides() {
					this.$nextTick(this.measure);
				}
			},
			mounted() {
				this.time = this.clock();
			},
			methods: {
				clock() {
					return new Date().toLocaleTimeString([], {
						hour: "2-digit",
						minute: "2-digit"
					});
				}
			}
		}
	}
});
