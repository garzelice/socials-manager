/**
 * The download filename from a `Content-Disposition` header, with a
 * fallback in case the header is missing
 */
export const filename = (header: string | null | undefined): string => {
  const match = String(header ?? "").match(/filename="?([^";]+)"?/i);

  return match ? match[1] : "media.zip";
};

/**
 * Hands a file response to the browser as a download, using the
 * filename from its `Content-Disposition` header
 */
export const saveFile = async (response: Response): Promise<void> => {
  if (response.ok === false) {
    const data = (await response.json().catch(() => null)) as {
      message?: string;
    } | null;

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
