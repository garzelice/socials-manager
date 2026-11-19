import type { PostBlock } from "~/types";

export const asText = (value: unknown): string =>
  typeof value === "string" ? value : "";

const entities: Record<string, string> = {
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

export const decodeEntities = (value: string): string =>
  value.replace(/&(#x?[0-9a-f]+|[a-z]+);/gi, (entity: string, code: string) => {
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
export const htmlToText = (value: unknown): string => {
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
export const blockText = (block: PostBlock | null | undefined): string => {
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
