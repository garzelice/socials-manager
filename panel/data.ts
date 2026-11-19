import type { PreviewProfile, WorkflowStatus } from "~/types";

/**
 * Global Instagram account the preview is rendered for
 *
 * Can be overridden per section in the blueprint
 * (`account: { handle: …, avatar: … }`)
 */
export const account: PreviewProfile = {
  handle: "mauzen.festival",
  avatar: null
};

/**
 * Global Telegram channel the preview is rendered for
 *
 * Can be overridden per section in the blueprint
 * (`channel: { name: …, avatar: … }`)
 */
export const channel: PreviewProfile = {
  name: "Mauzen Festival",
  subtitle: "3 subscribers",
  avatar: null
};

/**
 * Static texts the previews need, which the Panel has no translation for
 */
export const labels = {
  composer: "Nachricht schreiben",
  empty: "Noch keine Nachricht"
};

/**
 * Workflow status of a post as status chip in the posts table,
 * with the color themes of the wireframe (see `workflow_status`
 * in `site/blueprints/pages/post.yml` for the options)
 */
export const workflowStatus: Record<string, WorkflowStatus> = {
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
