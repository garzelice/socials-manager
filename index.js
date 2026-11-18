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
 * Workflow status of a post as status chip in the posts table,
 * with the color themes of the wireframe (see `workflow_status`
 * in `site/blueprints/pages/post.yml` for the options)
 */
const workflowStatus = {
  idee: { label: "Idee", theme: "purple" },
  nicht_begonnen: { label: "Nicht Begonnen", theme: "passive" },
  in_bearbeitung: { label: "In Bearbeitung", theme: "light" },
  wartet_text_feedback: { label: "Wartet auf Text-Feedback", theme: "negative" },
  wartet_auf_visuelles_feedback: {
    label: "Wartet auf Visuelles Feedback",
    theme: "negative"
  },
  freigabe_offen: { label: "Freigabe offen", theme: "notice" },
  ready_to_post: { label: "Ready to Post", theme: "warning" },
  geplant: { label: "Geplant", theme: "info" },
  veroeffentlicht: { label: "Veröffentlicht", theme: "positive" }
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
 * A file reference of a block or files field. Kirby 6 sends file
 * references as plain uuid strings (e.g. `file://abc`), older content
 * may still hold file objects. Both are normalized here, so every
 * returned object carries a `uuid` the server can look up again.
 */
const firstFile = (value) => {
  const file = Array.isArray(value) === true ? value[0] : value;

  if (typeof file === "string" && file !== "") {
    return { uuid: file };
  }

  if (file === null || typeof file !== "object") {
    return null;
  }

  const uuid =
    typeof file.uuid === "string" ? file.uuid :
    typeof file.id === "string" ? file.id : null;

  return uuid === null ? null : { ...file, uuid };
};

/**
 * A files field value (uuid strings since Kirby 6, file objects before)
 * as a list of uuids
 */
const asFiles = (value) => {
  if (Array.isArray(value) === false) {
    return [];
  }

  return value
    .map((entry) => firstFile(entry)?.uuid)
    .filter((uuid) => typeof uuid === "string");
};

/**
 * A files field value as image definitions for the previews: uuid to
 * be resolved into item props by `$helper.items()`, plus whatever can
 * be derived from the value itself
 */
const asImageDefs = (value) => {
  if (Array.isArray(value) === false) {
    return [];
  }

  return value.flatMap((entry) => {
    const file = firstFile(entry);

    if (file === null) {
      return [];
    }

    return [
      {
        uuid: file.uuid,
        alt: asText(file.text ?? file.filename),
        ratio: "",
        src: file.image?.url ?? file.url ?? null
      }
    ];
  });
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
    // since Kirby 6 the file is only a uuid, its url and text come
    // from the resolved item props (`$helper.items()`) instead
    const src = file?.image?.url || file?.url || external || null;

    if (src !== null || file !== null) {
      images.push({
        uuid: file?.uuid ?? null,
        alt: asText(block?.content?.alt) || asText(file?.text),
        ratio: asText(block?.content?.ratio),
        src
      });
    }

    if (file !== null) {
      files.push(file.uuid);
    }
  }

  return { text: text.join("\n\n"), images, files };
};

/**
 * All files a set of blocks references, in block order: the image of an
 * image block, the video of a video block.
 *
 * Video posters are left out on purpose, they are only derived from the
 * video itself and would end up in the download twice.
 *
 * Returns uuid strings, which both the server and the panel's files
 * fields understand.
 */
const blockFiles = (blocks) => {
  const files = [];

  if (Array.isArray(blocks) === false) {
    return files;
  }

  for (const block of blocks) {
    if (block?.isHidden === true) {
      continue;
    }

    const file =
      block?.type === "video"
        ? firstFile(block?.content?.video)
        : firstFile(block?.content?.image);

    if (file !== null) {
      files.push(file.uuid);
    }
  }

  return files;
};

/**
 * The text a channel works with: its own textarea when the overwrite toggle
 * is on, otherwise the text flattened out of the post's blocks.
 *
 * Mirrors what the previews show, but reads the live content, so unsaved
 * changes are included.
 */
const channelText = (channel, content) => {
  const blocks = flattenBlocks(content.blocks);

  if (channel === "instagram") {
    return content.instagram_text_overwrite === true
      ? asText(content.instagram_caption)
      : blocks.text;
  }

  return content.telegram_text_overwrite === true
    ? asText(content.telegram_text)
    : blocks.text;
};

/**
 * The files a channel works with, in the order they appear in the post:
 * the channel's own files field when the overwrite toggle is on, otherwise
 * the files referenced by the post's blocks.
 *
 * Returns uuid strings, which the server looks the files up by.
 */
const channelMedia = (channel, content) => {
  if (channel === "instagram") {
    return content.instagram_images_overwrite === true
      ? asFiles(content.instagram_images)
      : blockFiles(content.blocks);
  }

  return content.telegram_images_overwrite === true
    ? asFiles(content.telegram_images)
    : blockFiles(content.blocks);
};

/**
 * The live content of the post: the changes version includes unsaved
 * edits, so the previews and actions show exactly what a click on
 * publish would send out
 */
const liveContent = {
  computed: {
    content() {
      return this.$panel.content.versions()?.changes ?? {};
    }
  }
};

/**
 * The caption/message text of the current channel plus copying it to
 * the clipboard. The channel comes from the `channel` prop.
 */
const channelCaption = {
  mixins: [liveContent],
  props: {
    channel: String
  },
  computed: {
    caption() {
      return channelText(this.channel, this.content);
    }
  },
  methods: {
    copyCaption() {
      if (this.caption === "") {
        return;
      }

      this.$helper.clipboard.write(this.caption);
      this.$panel.notification.success("Text kopiert");
    }
  }
};

/**
 * Downloads the media of the current channel as a single zip file,
 * renumbered in the order they appear in the post. Needs the `page`
 * and `channel` props.
 */
const channelDownload = {
  mixins: [liveContent],
  props: {
    channel: String,
    page: String
  },
  data() {
    return {
      isDownloading: false
    };
  },
  computed: {
    endpoint() {
      const base = String(this.$panel.api.endpoint ?? "/api").replace(
        /\/+$/,
        ""
      );

      return base + "/garzelice-social/media";
    },
    media() {
      return channelMedia(this.channel, this.content);
    },
    /**
     * `channelMedia()` returns uuid strings since Kirby 6
     * (before, file objects that were reduced to their uuid)
     */
    uuids() {
      return this.media.filter((uuid) => typeof uuid === "string");
    }
  },
  methods: {
    async downloadMedia() {
      if (this.isDownloading === true || this.uuids.length === 0) {
        return;
      }

      this.isDownloading = true;

      try {
        await saveFile(
          await fetch(this.endpoint, {
            method: "POST",
            credentials: "same-origin",
            headers: {
              "content-type": "application/json",
              "x-csrf": this.$panel.system.csrf,
              "x-language": this.$panel.language.code
            },
            body: JSON.stringify({
              page: this.page,
              channel: this.channel,
              files: this.uuids
            })
          })
        );
      } catch (error) {
        this.$panel.notification.error(error);
      } finally {
        this.isDownloading = false;
      }
    }
  }
};

/**
 * The download filename from a `Content-Disposition` header, with a
 * fallback in case the header is missing
 */
const filename = (header) => {
  const match = String(header ?? "").match(/filename="?([^";]+)"?/i);

  return match ? match[1] : "media.zip";
};

/**
 * Hands a file response to the browser as a download, using the
 * filename from its `Content-Disposition` header
 */
const saveFile = async (response) => {
  if (response.ok === false) {
    const data = await response.json().catch(() => null);

    throw new Error(data?.message ?? "Download fehlgeschlagen");
  }

  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");

  link.href = url;
  link.download = filename(response.headers.get("content-disposition"));

  document.body.append(link);
  link.click();
  link.remove();

  // give the browser a moment to start the download
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
};

/**
 * Truncation handling shared by the caption and the message text
 *
 * The preview fields provide a `text` computed and render a
 * `ref="text"` element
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

/**
 * Dialog that shows the newsletter email of a post, rendered by the
 * server from the saved content
 */
const newsletterPreviewDialog = {
  props: {
    html: {
      type: String,
      default: ""
    },
    size: {
      type: String,
      default: "large"
    },
    title: {
      type: String,
      default: "Newsletter-Vorschau"
    },
    visible: {
      type: Boolean,
      default: true
    }
  },
  emits: ["cancel"],
  template: `
		<k-dialog
			:visible="visible"
			:size="size"
			:title="title"
			:cancel-button="false"
			:submit-button="false"
			@cancel="$emit('cancel')"
		>
			<iframe
				class="k-newsletter-preview-frame"
				:srcdoc="html"
				sandbox
				title="Newsletter-Vorschau"
			/>
		</k-dialog>
	`
};

/**
 * Dialog that asks which lists the newsletter should go to.
 *
 * The lists come from listmonk, none of them is configured – so a new list
 * shows up here on its own, and a newsletter can never go to a list by
 * accident.
 */
const newsletterListsDialog = {
  props: {
    lists: {
      type: Array,
      default: () => []
    },
    size: {
      type: String,
      default: "medium"
    },
    submitButton: {
      type: String,
      default: "Senden"
    },
    title: {
      type: String,
      default: "An welche Listen?"
    },
    visible: {
      type: Boolean,
      default: true
    }
  },
  emits: ["cancel", "submit"],
  data() {
    return {
      selected: []
    };
  },
  computed: {
    options() {
      return this.lists.map((list) => ({
        value: list.id,
        text: list.name,
        info: this.info(list)
      }));
    }
  },
  template: `
		<k-dialog
			:visible="visible"
			:size="size"
			:title="title"
			cancel-button="Abbrechen"
			:submit-button="submitButton"
			@cancel="$emit('cancel')"
			@submit="$emit('submit', selected)"
		>
			<k-checkboxes-input
				:options="options"
				:value="selected"
				@input="selected = $event"
			/>
		</k-dialog>
	`,
  methods: {
    info(list) {
      const count =
        typeof list.subscribers === "number" ? list.subscribers : 0;

      const people =
        count === 1 ? "1 Abonnent" : `${count} Abonnenten`;

      return list.description ? `${people} · ${list.description}` : people;
    }
  }
};

/**
 * Dialog that confirms the Telegram send: the target group, what would
 * go out (media count, the resolved text) and how the text rides along
 * – as caption on the first media or as its own message.
 *
 * Everything comes from the server's preview of the saved content, so
 * the dialog shows what will actually be posted.
 */
const telegramSendDialog = {
  props: {
    asCaption: {
      type: Boolean,
      default: false
    },
    chat: {
      type: Object,
      default: () => ({})
    },
    media: {
      type: Number,
      default: 0
    },
    size: {
      type: String,
      default: "medium"
    },
    text: {
      type: String,
      default: ""
    },
    title: {
      type: String,
      default: "Telegram senden"
    },
    visible: {
      type: Boolean,
      default: true
    }
  },
  emits: ["cancel", "submit"],
  computed: {
    group() {
      return this.chat?.title ?? "unbekannte Gruppe";
    },
    how() {
      if (this.media === 0) {
        return "Keine Medien im Post – nur der Text wird gesendet.";
      }

      const media =
        this.media === 1 ? "1 Medium wird" : `${this.media} Medien werden`;

      const text = this.text
        ? `, dazu der Text${this.asCaption ? " als Bildunterschrift" : " als eigene Nachricht"}`
        : "";

      return `${media}${text}.`;
    }
  },
  template: `
    <k-dialog
      :visible="visible"
      :size="size"
      :title="title"
      cancel-button="Abbrechen"
      submit-button="Senden"
      @cancel="$emit('cancel')"
      @submit="$emit('submit')"
    >
      <p class="k-telegram-send-group">
        An Gruppe <strong>„{{ group }}“</strong>:
      </p>
      <p class="k-telegram-send-info">{{ how }}</p>
      <div v-if="text" class="k-telegram-send-text">{{ text }}</div>
    </k-dialog>
  `
};

panel.plugin("garzelice/social", {
  fields: {
    /**
     * The posts table field; the PHP side drops the built-in web
     * status flag and moves the workflow chip first. Dropping a row
     * stores an invisible sort key between the new neighbours
     * instead of changing the page position, so the list can stay
     * filtered and still sort by date by default.
     */
    "posts-list": {
      extends: "k-pagelist-field",
      methods: {
        async onChange(event) {
          const type = event.added ? "added" : event.moved ? "moved" : null;

          if (type === null || this.isSortable !== true) {
            return;
          }

          const element = event[type].element;
          const index =
            event[type].newIndex + (this.state.pagination.offset ?? 0);

          await this.request(() =>
            this.$api.post("garzelice-social/sort", {
              page: element.id,
              index
            })
          );
        }
      }
    },
    /**
     * Shown below the date settings when the post was manually
     * sorted via drag & drop (invisible `sort_key`). The link
     * revokes the key, so the post sorts by its date again.
     */
    "sort-key-reset": {
      props: {
        active: Boolean,
        page: String
      },
      data() {
        return {
          done: false,
          isResetting: false
        };
      },
      template: `
				<k-field v-if="active && done === false" :input="false" class="k-sort-key-reset">
					<k-text size="small">
					  <k-link :to="reset">
							{{ isResetting ? "Wird zurückgesetzt …" : "Manuelle Sortierung zurücksetzen" }}
						</k-link>
					</k-text>
				</k-field>
			`,
      methods: {
        async reset() {
          // while the form holds unsaved changes, saving later would
          // write the old sort key back (the hidden `sort_key` field
          // is part of the form), so the key can only be revoked on
          // a clean form
          if (this.$panel.content.hasDiff() === true) {
            this.$panel.notification.info("Bitte zuerst speichern");
            return;
          }

          this.isResetting = true;

          try {
            await this.$api.post("garzelice-social/unsort", {
              page: this.page
            });

            this.done = true;
            this.$panel.notification.success();
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isResetting = false;
          }
        }
      }
    },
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
          // the files are uuid strings, which is exactly the form
          // value the panel's file picker fields use since Kirby 6
          const source = { text, images: files };

          // Vue 3 tracks new properties on reactive objects,
          // so a plain assignment is enough
          for (const part in this.copy) {
            if (part in source) {
              changes[this.copy[part]] = source[part];
            }
          }
        }
      }
    },

    "instagram-preview": {
      template: `
				<k-field :input="false" :label="label" class="k-instagram-preview">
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
				</k-field>
			`,
      mixins: [clamp],
      props: {
        account: {
          type: Object,
          default: () => ({})
        },
        label: String
      },
      data() {
        return {
          current: 0,
          // resolved panel item props per file uuid, see `resolveItems()`
          resolved: {}
        };
      },
      computed: {
        /**
         * The live content of the post: the changes version
         * includes unsaved edits, so the preview shows exactly
         * what a click on publish would send out
         */
        content() {
          return this.$panel.content.versions()?.changes ?? {};
        },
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
          return this.source.images
            .map((image) => this.resolveImage(image))
            .filter((slide) => slide.src);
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
                ? asImageDefs(this.content.instagram_images)
                : blocks.images
          };
        },
        uuids() {
          return [
            ...new Set(
              this.source.images
                .map((image) => image.uuid)
                .filter((uuid) => typeof uuid === "string")
            )
          ];
        }
      },
      watch: {
        slides() {
          this.current = 0;
          this.$nextTick(this.measure);
        },
        uuids: {
          immediate: true,
          handler: "resolveItems"
        }
      },
      methods: {
        goTo(index) {
          const total = this.slides.length;

          if (total === 0) {
            return;
          }

          this.current = (index + total) % total;
        },
        /**
         * Since Kirby 6 the panel content holds plain file uuids,
         * so their urls and texts have to be requested. `$helper.items()`
         * batches the request for all uuids of this tick into one call.
         */
        async resolveItems(uuids) {
          const missing = uuids.filter(
            (uuid) => this.resolved[uuid] === undefined
          );

          if (missing.length === 0) {
            return;
          }

          try {
            const items = await this.$helper.items("items/files", missing);

            for (const [index, uuid] of missing.entries()) {
              this.resolved[uuid] = items[index] ?? null;
            }
          } catch (error) {
            this.$panel.notification.error(error);
          }
        },
        /**
         * One image definition plus its resolved item props as a slide:
         * the url and the alt text come from the item when the image
         * definition cannot derive them itself
         */
        resolveImage(image) {
          const item =
            typeof image.uuid === "string" ? this.resolved[image.uuid] : null;

          return {
            alt: image.alt || (item?.text ?? item?.filename ?? ""),
            ratio: image.ratio,
            src: image.src ?? (item?.image?.url ?? item?.url ?? null)
          };
        }
      }
    },
    "telegram-preview": {
      template: `
				<k-field :input="false" :label="label" class="k-telegram-preview">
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
				</k-field>
			`,
      mixins: [clamp],
      props: {
        channel: {
          type: Object,
          default: () => ({})
        },
        label: String
      },
      data() {
        return {
          time: "",
          // resolved panel item props per file uuid, see `resolveItems()`
          resolved: {}
        };
      },
      computed: {
        /**
         * The live content of the post: the changes version
         * includes unsaved edits, so the preview shows exactly
         * what a click on publish would send out
         */
        content() {
          return this.$panel.content.versions()?.changes ?? {};
        },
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
          return this.source.images
            .map((image) => this.resolveImage(image))
            .filter((slide) => slide.src);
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
                ? asImageDefs(this.content.telegram_images)
                : blocks.images
          };
        },
        uuids() {
          return [
            ...new Set(
              this.source.images
                .map((image) => image.uuid)
                .filter((uuid) => typeof uuid === "string")
            )
          ];
        }
      },
      watch: {
        slides() {
          this.$nextTick(this.measure);
        },
        uuids: {
          immediate: true,
          handler: "resolveItems"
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
        },
        /**
         * Since Kirby 6 the panel content holds plain file uuids,
         * so their urls and texts have to be requested. `$helper.items()`
         * batches the request for all uuids of this tick into one call.
         */
        async resolveItems(uuids) {
          const missing = uuids.filter(
            (uuid) => this.resolved[uuid] === undefined
          );

          if (missing.length === 0) {
            return;
          }

          try {
            const items = await this.$helper.items("items/files", missing);

            for (const [index, uuid] of missing.entries()) {
              this.resolved[uuid] = items[index] ?? null;
            }
          } catch (error) {
            this.$panel.notification.error(error);
          }
        },
        /**
         * One image definition plus its resolved item props as a slide:
         * the url and the alt text come from the item when the image
         * definition cannot derive them itself
         */
        resolveImage(image) {
          const item =
            typeof image.uuid === "string" ? this.resolved[image.uuid] : null;

          return {
            alt: image.alt || (item?.text ?? item?.filename ?? ""),
            ratio: image.ratio,
            src: image.src ?? (item?.image?.url ?? item?.url ?? null)
          };
        }
      }
    }
  },

  components: {
    /**
     * Table cell for the "Status" column of the posts table:
     * a themed tag with a status dot (see the wireframe)
     */
    "k-table-chip-cell": {
      props: ["column", "disabled", "field", "row", "value"],
      computed: {
        status() {
          return (
            workflowStatus[this.value] ?? {
              label: this.value,
              theme: "light"
            }
          );
        }
      },
      template: `
				<k-tag :theme="status.theme" element="span" class="k-post-chip">
					<span class="k-post-chip-dot" />
					{{ status.label }}
				</k-tag>
			`
    },

    /**
     * Table cell for the "Zuständig" column of the posts table:
     * initials avatar and the name of the responsible person, plus
     * the review person on a second line when one is set
     */
    "k-table-user-cell": {
      props: ["column", "disabled", "field", "row", "value"],
      computed: {
        /**
         * "Niemand" comes from `PostPage::assignee()` for
         * posts without a responsible person
         */
        unassigned() {
          return this.value === "Niemand";
        },
        initials() {
          if (this.unassigned === true) {
            return "–";
          }

          return String(this.value ?? "")
            .split(" ")
            .filter((part) => part !== "")
            .slice(0, 2)
            .map((part) => part[0].toUpperCase())
            .join("");
        },
        /**
         * `reviewer` is added to the row by `PostsListField::row()`
         */
        reviewer() {
          return this.row?.reviewer ?? "";
        }
      },
      template: `
				<span class="k-post-user-group">
					<span class="k-post-user" :data-empty="unassigned" :title="'Hauptverantwortlich: ' + value">
						<span class="k-post-user-avatar">{{ initials }}</span>
						<span class="k-post-user-name">{{ value }}</span>
					</span>
					<span v-if="reviewer" class="k-post-user k-post-user--review" :title="'Review: ' + reviewer">
						<span class="k-post-user-avatar k-post-user-avatar--review">
							<k-icon type="preview" />
						</span>
						<span class="k-post-user-name">{{ reviewer }}</span>
					</span>
				</span>
			`
    },

    /**
     * Table cell for the "Termin" column of the posts table: the
     * date label of the post, with a sub line when the date is
     * only a rough period (`dateLabel` joins the period with an
     * en dash, fixed dates never contain one)
     *
     * The column type is `post-date` (not `date`) on purpose:
     * Kirby prefers `<type>-field-preview` over `<type>-cell`
     * components, and the built-in `k-date-field-preview` would
     * re-parse the already formatted label.
     */
    "k-table-post-date-cell": {
      props: ["column", "disabled", "field", "row", "value"],
      computed: {
        isFuzzy() {
          return String(this.value ?? "").includes("–");
        }
      },
      template: `
				<span class="k-post-date" :data-fuzzy="isFuzzy">
					<span class="k-post-date-main">{{ value }}</span>
				</span>
			`
    },

    "k-newsletter-preview-dialog": newsletterPreviewDialog,
    "k-newsletter-lists-dialog": newsletterListsDialog,
    "k-telegram-send-dialog": telegramSendDialog
  },

  viewButtons: {
    /**
     * Renders the newsletter email of the saved content on the server
     * and shows it in a dialog.
     */
    "newsletter-preview": {
      props: {
        disabled: Boolean,
        icon: String,
        page: String,
        text: String
      },
      data() {
        return {
          isLoading: false
        };
      },
      template: `
				<k-button
					:icon="isLoading ? 'loader' : icon"
					:text="text"
					:disabled="disabled || isLoading"
					size="sm"
					variant="filled"
					@click="preview"
				/>
			`,
      methods: {
        async preview() {
          // the email is rendered on the server from the saved
          // content, so unsaved changes would be missing from it
          if (this.$panel.content.hasDiff() === true) {
            this.$panel.notification.info("Bitte zuerst speichern");
            return;
          }

          this.isLoading = true;

          try {
            const data = await this.$panel.api.post(
              "garzelice-social/newsletter/preview",
              { page: this.page }
            );

            if (typeof data?.html !== "string") {
              throw new Error("Kein HTML zurückgegeben");
            }

            this.$panel.dialog.open({
              component: "k-newsletter-preview-dialog",
              props: {
                html: `
                Hallo
                ${data.html}
                `,
                title: `Newsletter-Vorschau: ${data.title ?? ""}`.trim()
              }
            });
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isLoading = false;
          }
        }
      }
    },

    /**
     * Asks which lists the newsletter should go to, then creates the
     * campaign. The lists are read from listmonk on every click; whether
     * the delivery starts right away is decided by the `send` option,
     * so the dialog is labelled accordingly.
     */
    newsletter: {
      props: {
        disabled: Boolean,
        icon: String,
        page: String,
        text: String
      },
      data() {
        return {
          isSending: false
        };
      },
      template: `
				<k-button
					:icon="isSending ? 'loader' : icon"
					:text="text"
					:disabled="disabled || isSending"
					size="sm"
					variant="filled"
					@click="send"
				/>
			`,
      methods: {
        async send() {
          // the email is rendered on the server from the saved
          // content, so unsaved changes would be missing from it
          if (this.$panel.content.hasDiff() === true) {
            this.$panel.notification.info("Bitte zuerst speichern");
            return;
          }

          this.isSending = true;

          try {
            const { lists, send } = await this.$panel.api.post(
              "garzelice-social/newsletter/lists",
              { page: this.page }
            );

            if (lists?.length === 0) {
              this.$panel.notification.error(
                "listmonk hat keine aktive Liste"
              );
              return;
            }

            this.$panel.dialog.open({
              component: "k-newsletter-lists-dialog",
              props: {
                lists,
                submitButton: send === true ? "Senden" : "Erstellen"
              },
              on: {
                // the dialog stays open until the campaign
                // went out, so a failed send can be tried
                // again without picking the lists again
                submit: (selected) => this.confirm(selected)
              }
            });
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isSending = false;
          }
        },

        async confirm(selected) {
          if (selected?.length === 0) {
            this.$panel.notification.info(
              "Bitte mindestens eine Liste auswählen"
            );
            return;
          }

          this.isSending = true;

          try {
            const data = await this.$panel.api.post(
              "garzelice-social/newsletter",
              { page: this.page, lists: selected }
            );

            this.$panel.dialog.close();

            if (data?.url) {
              window.open(data.url, "_blank", "noopener");

              this.$panel.notification.success(
                data.sent === true
                  ? `Newsletter an ${data.lists.length} ${data.lists.length === 1
                    ? "Liste"
                    : "Listen"
                  } gesendet`
                  : "Entwurf in listmonk erstellt"
              );
            } else {
              this.$panel.notification.error(
                "listmonk hat keine Kampagne zurückgegeben"
              );
            }
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isSending = false;
          }
        }
      }
    },

    /**
     * Sends the rendered newsletter to the email address of the user who
     * is logged in. listmonk only tests existing campaigns, so a draft
     * is created for the moment and removed again. Checks the email
     * in a real inbox before the campaign goes out.
     */
    "newsletter-test": {
      props: {
        disabled: Boolean,
        icon: String,
        page: String,
        text: String
      },
      data() {
        return {
          isSending: false
        };
      },
      template: `
				<k-button
					:icon="isSending ? 'loader' : icon"
					:text="text"
					:disabled="disabled || isSending"
					size="sm"
					variant="filled"
					@click="send"
				/>
			`,
      methods: {
        async send() {
          // the email is rendered on the server from the saved
          // content, so unsaved changes would be missing from it
          if (this.$panel.content.hasDiff() === true) {
            this.$panel.notification.info("Bitte zuerst speichern");
            return;
          }

          this.isSending = true;

          try {
            const data = await this.$panel.api.post(
              "garzelice-social/newsletter/test",
              { page: this.page }
            );

            if (data?.email) {
              this.$panel.notification.success(
                `Testmail an ${data.email} gesendet`
              );
            } else {
              this.$panel.notification.error(
                "listmonk hat die Testmail nicht angenommen"
              );
            }
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isSending = false;
          }
        }
      }
    },

    /**
     * Copies the caption/message text of the current tab to the
     * clipboard. Reads the live content, so unsaved changes are
     * included – exactly what the preview shows.
     */
    "copy-text": {
      mixins: [channelCaption],
      props: {
        disabled: Boolean,
        icon: String,
        text: String
      },
      template: `
				<k-button
					:icon="icon"
					:text="text"
					:disabled="disabled || caption === ''"
					size="sm"
					variant="filled"
					@click="copyCaption"
				/>
			`
    },

    /**
     * Downloads all media of the current tab as a single zip file,
     * renumbered in the order they appear in the post.
     */
    "download-media": {
      mixins: [channelDownload],
      props: {
        disabled: Boolean,
        icon: String,
        text: String
      },
      template: `
				<k-button
					:icon="isDownloading ? 'loader' : icon"
					:text="text"
					:disabled="disabled || isDownloading || uuids.length === 0"
					size="sm"
					variant="filled"
					@click="downloadMedia"
				/>
			`
    },

    /**
     * Sends the saved post to the configured Telegram group. A preview
     * dialog shows what would go out first; the send works from the
     * saved content, so unsaved changes would be missing from it.
     */
    "telegram-send": {
      mixins: [channelCaption, channelDownload],
      props: {
        copy: {
          type: Object,
          default: () => ({})
        },
        disabled: Boolean,
        download: {
          type: Object,
          default: () => ({})
        },
        icon: String,
        text: String
      },
      data() {
        return {
          isLoading: false
        };
      },
      template: `
				<k-button-group layout="collapsed">
  				<k-button
  					:icon="isLoading ? 'loader' : icon"
  					:text="text"
  					:disabled="disabled || isLoading"
  					size="sm"
  					variant="filled"
  					@click="send"
  				/>
						<k-button
							icon="dots"
							size="sm"
							variant="filled"
							@click="$refs.dropdown.toggle($event.currentTarget)"
						/>
						<k-dropdown ref="dropdown" align-x="end">
							<k-dropdown-item
								:icon="copy.icon"
								:text="copy.text"
								:disabled="disabled || caption === ''"
								@click="copyCaption"
							/>
							<k-dropdown-item
								:icon="download.icon"
								:text="download.text"
								:disabled="disabled || isDownloading || uuids.length === 0"
								@click="downloadMedia"
							/>
						</k-dropdown>
					</k-button-group>
			`,
      methods: {
        async send() {
          // the post is sent from the saved content, so unsaved
          // changes would be missing from it
          if (this.$panel.content.hasDiff() === true) {
            this.$panel.notification.info("Bitte zuerst speichern");
            return;
          }

          this.isLoading = true;

          try {
            const preview = await this.$panel.api.post(
              "garzelice-social/telegram/preview",
              { page: this.page }
            );

            this.$panel.dialog.open({
              component: "k-telegram-send-dialog",
              props: {
                asCaption: preview?.asCaption === true,
                chat: preview?.chat ?? {},
                media: preview?.media ?? 0,
                text: preview?.text ?? ""
              },
              on: {
                // the dialog stays open until the post went
                // out, so a failed send can be tried again
                // without opening the dialog again
                submit: () => this.confirm()
              }
            });
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isLoading = false;
          }
        },

        async confirm() {
          this.isLoading = true;

          try {
            const data = await this.$panel.api.post(
              "garzelice-social/telegram/send",
              { page: this.page }
            );

            this.$panel.dialog.close();

            const group = data?.chat?.title ?? "Telegram";

            this.$panel.notification.success(
              `Auf „${group}“ gesendet`
            );

            if (data?.published === false) {
              this.$panel.notification.info(
                "Der Post konnte nicht als Telegram veröffentlicht markiert werden"
              );
            }

            // the published toggle changed on the server, so the
            // view is reloaded to show it
            this.$panel.reload?.();
          } catch (error) {
            this.$panel.notification.error(error);
          } finally {
            this.isLoading = false;
          }
        }
      }
    }
  }
});
