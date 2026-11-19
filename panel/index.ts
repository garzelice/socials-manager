import ChipCell from "~/components/cells/ChipCell.vue";
import PostDateCell from "~/components/cells/PostDateCell.vue";
import UserCell from "~/components/cells/UserCell.vue";
import NewsletterListsDialog from "~/components/dialogs/NewsletterListsDialog.vue";
import NewsletterPreviewDialog from "~/components/dialogs/NewsletterPreviewDialog.vue";
import TelegramSendDialog from "~/components/dialogs/TelegramSendDialog.vue";
import InstagramPreviewField from "~/fields/InstagramPreviewField.vue";
import { postsListField } from "~/fields/posts-list";
import { socialOverwriteField } from "~/fields/social-overwrite";
import SortKeyResetField from "~/fields/SortKeyResetField.vue";
import TelegramPreviewField from "~/fields/TelegramPreviewField.vue";
import CopyTextButton from "~/buttons/CopyTextButton.vue";
import DownloadMediaButton from "~/buttons/DownloadMediaButton.vue";
import NewsletterButton from "~/buttons/NewsletterButton.vue";
import NewsletterPreviewButton from "~/buttons/NewsletterPreviewButton.vue";
import NewsletterTestButton from "~/buttons/NewsletterTestButton.vue";
import TelegramSendButton from "~/buttons/TelegramSendButton.vue";
import "~/styles/index.css";

window.panel.plugin("garzelice/social", {
  fields: {
    "instagram-preview": InstagramPreviewField,
    /** The posts table field, see `fields/posts-list.ts`. */
    "posts-list": postsListField,
    "social-overwrite": socialOverwriteField,
    /** Resets the manual sort order, see `fields/SortKeyResetField.vue`. */
    "sort-key-reset": SortKeyResetField,
    "telegram-preview": TelegramPreviewField
  },

  components: {
    "k-newsletter-lists-dialog": NewsletterListsDialog,
    "k-newsletter-preview-dialog": NewsletterPreviewDialog,
    "k-table-chip-cell": ChipCell,
    "k-table-post-date-cell": PostDateCell,
    "k-table-user-cell": UserCell,
    "k-telegram-send-dialog": TelegramSendDialog
  },

  viewButtons: {
    /**
     * Renders the newsletter email of the saved content on the server
     * and shows it in a dialog.
     */
    "newsletter-preview": NewsletterPreviewButton,
    /**
     * Asks which lists the newsletter should go to, then creates the
     * campaign.
     */
    newsletter: NewsletterButton,
    /**
     * Sends the rendered newsletter to the email address of the user
     * who is logged in.
     */
    "newsletter-test": NewsletterTestButton,
    /**
     * Copies the caption/message text of the current tab to the
     * clipboard. Reads the live content, so unsaved changes are
     * included – exactly what the preview shows.
     */
    "copy-text": CopyTextButton,
    /**
     * Downloads all media of the current tab as a single zip file,
     * renumbered in the order they appear in the post.
     */
    "download-media": DownloadMediaButton,
    /**
     * Sends the saved post to the configured Telegram group. A preview
     * dialog shows what would go out first; the send works from the
     * saved content, so unsaved changes would be missing from it.
     */
    "telegram-send": TelegramSendButton
  }
});
