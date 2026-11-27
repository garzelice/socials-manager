import type { Panel, PanelComponentExtension } from "kirby-types";
import { flattenBlocks } from "~/helpers/files";
import type { PostContent } from "~/types";

/**
 * The parts of `k-toggle-field` this extension uses.
 */
interface SocialOverwriteFieldInstance {
  copy: Record<string, string>;
  source: string;
  value: unknown;
  $panel: Panel;
}

/**
 * Copies the text and the media of the blocks into the channel's own
 * fields when the overwrite toggle is switched on, so the editor starts
 * from what the post already says. `flattenBlocks()` puts the actual
 * videos into `files` (not their posters), so they survive the copy.
 */
export const socialOverwriteField: PanelComponentExtension = {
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
    value(
      this: SocialOverwriteFieldInstance,
      active: unknown,
      previous: unknown
    ): void {
      if (active !== true || previous === true) {
        return;
      }

      const changes = this.$panel.content.versions().changes;
      const { text, files } = flattenBlocks(
        (changes as PostContent)[this.source]
      );
      // the files are uuid strings, which is exactly the form
      // value the panel's file picker fields use since Kirby 6
      const values: Record<string, unknown> = { text, images: files };

      // Vue 3 tracks new properties on reactive objects,
      // so a plain assignment is enough
      for (const part in this.copy) {
        const field = this.copy[part];

        if (field !== undefined && part in values) {
          changes[field] = values[part];
        }
      }
    }
  }
};
