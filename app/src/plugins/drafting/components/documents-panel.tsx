import { FileText, Images, Loader2, RotateCcw, Upload, X } from "lucide-react";
import { useRef, useState } from "react";
import { Pane } from "@/components/ui/pane";
import { formatFileSize } from "@/lib/format-file-size";
import {
  type DocumentUpload,
  type DraftingDocument,
  MAX_FILES_PER_SELECTION,
} from "../hooks/use-drafting-documents";
import type { DraftingDocumentCategory } from "../types";
import { ConfirmRemovalDialog } from "./confirm-removal-dialog";
import {
  DocumentStatusBadge,
  DocumentUploadBadge,
} from "./document-status-badge";

export interface DocumentsPanelProps {
  /** Controls wording and appearance; context documents remain the default. */
  category?: DraftingDocumentCategory;
  /** Files attached to this category of the drafting session. */
  selected: DraftingDocument[];
  /** File extensions the backend accepts, without a leading dot. */
  extensions: string[];
  /** Uploads in flight or failed, rendered as slots before the documents. */
  uploads: DocumentUpload[];
  /** Removes a document from the list. */
  onRemove: (id: string) => void | Promise<void>;
  /** Re-runs the extraction of a failed document. */
  onRetry: (id: string) => void | Promise<void>;
  /** Handles files chosen from the upload control. */
  onUpload: (files: FileList | null) => void | Promise<void>;
  /** Drops a failed upload slot. */
  onDismissUpload: (id: string) => void;
  /** Closes the panel; uploads and removals persist immediately. */
  onClose: () => void;
  isSaving?: boolean;
  /** TRUE while the initial document list is being fetched. */
  isLoading?: boolean;
  /** Failure of the initial document fetch, shown instead of the list. */
  loadError?: string | null;
  /** Why the last file selection was refused, shown under the control. */
  selectionError?: string | null;
}

/**
 * Lists the accepted extensions for the pane description, e.g. "PDF or TXT
 * files, ".
 *
 * Returns an empty string when the backend sent no list, so the description
 * only mentions the file count.
 */
function formatExtensions(extensions: string[]): string {
  if (extensions.length === 0) {
    return "";
  }
  const labels = extensions.map((extension) => extension.toUpperCase());
  const last = labels.pop();
  return `${labels.length > 0 ? `${labels.join(", ")} or ${last}` : last} files, `;
}

/**
 * Shared context-documents and publishable-assets pane.
 *
 * Composes the shared Pane chrome with an upload control and the list of
 * attached documents. Presentational only; the document list and mutations
 * live in useDraftingDocuments.
 */
export function DocumentsPanel({
  category = "context",
  selected,
  extensions,
  uploads,
  onRemove,
  onRetry,
  onUpload,
  onDismissUpload,
  onClose,
  isSaving = false,
  isLoading = false,
  loadError = null,
  selectionError = null,
}: DocumentsPanelProps) {
  const isPublishable = category === "publishable";
  // Tile classes shared by upload slots and documents; failures tint red.
  const tileClassName = (failed: boolean) =>
    `flex items-stretch justify-between gap-3 rounded-md border px-3 py-2 ${failed ? "border-red-200 bg-red-50" : "border-blue-100 bg-blue-50"}`;
  const fileInputRef = useRef<HTMLInputElement>(null);
  // Document awaiting removal confirmation; NULL keeps the dialog closed.
  const [pendingRemoval, setPendingRemoval] = useState<DraftingDocument | null>(
    null,
  );

  return (
    <Pane
      icon={isPublishable ? <Images size={18} /> : <FileText size={18} />}
      title={isPublishable ? "Publishable assets" : "Context documents"}
      description={`${
        isPublishable
          ? "Provide images and documents the assistant may include or link in the generated content."
          : "Attach documents that should guide the next draft."
      } ${formatExtensions(extensions)}up to ${MAX_FILES_PER_SELECTION} files at a time.`}
      onCancel={onClose}
      cancelLabel="Close"
      isSaving={isSaving}
    >
      <div className="space-y-4 text-sm text-gray-700">
        {/* Upload control. The accepted formats and the selection limit
            are in the pane description, so the control stays compact. */}
        <div className="text-center">
          <button
            type="button"
            className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-lg bg-blue-600 px-3 text-sm font-medium text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
            onClick={() => fileInputRef.current?.click()}
            disabled={isSaving || isLoading}
          >
            <Upload size={15} />
            Choose files to upload
          </button>
        </div>
        <input
          ref={fileInputRef}
          type="file"
          multiple
          className="sr-only"
          aria-label={
            isPublishable
              ? "Upload publishable assets"
              : "Upload context documents"
          }
          disabled={isSaving || isLoading}
          accept={extensions.map((extension) => `.${extension}`).join(",")}
          onChange={(event) => {
            void Promise.resolve(onUpload(event.target.files)).catch(() => {});
            event.target.value = "";
          }}
        />

        {/* A refused selection explains the limit; the next selection
            clears it. */}
        {selectionError && (
          <p
            role="alert"
            className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"
          >
            {selectionError}
          </p>
        )}

        {/* Documents are fetched after boot; block interaction until the
            list request settles, and surface its failure in place. */}
        {isLoading && (
          <p className="flex items-center gap-2 rounded-md border border-gray-200 bg-white px-3 py-2 text-xs text-gray-600">
            <Loader2 size={14} className="animate-spin" />
            {isPublishable ? "Loading publishable assets" : "Loading documents"}
          </p>
        )}
        {!isLoading && loadError && (
          <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
            {loadError}
          </p>
        )}

        {/* Upload slots first, so failed uploads stay in view, then the
            attached documents, two per row. The list scrolls once it grows
            past 550px. */}
        {!isLoading &&
        !loadError &&
        (selected.length > 0 || uploads.length > 0) ? (
          <div className="grid max-h-[550px] gap-2 overflow-y-auto md:grid-cols-2">
            {/* Upload slots: progress bar while running, error when
                failed. The remove cross only appears on failed slots. */}
            {uploads.map((upload) => (
              <div
                key={upload.id}
                className={tileClassName(upload.status === "error")}
              >
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                  <p className="truncate text-xs font-medium text-gray-900">
                    {upload.title}
                  </p>
                  <p className="text-xs text-gray-500">
                    {formatFileSize(upload.size)}
                  </p>
                  {upload.status === "uploading" ? (
                    // Indeterminate bar: fetch exposes no upload progress.
                    <div
                      role="progressbar"
                      aria-label={`Uploading ${upload.title}`}
                      aria-valuetext="Uploading and saving document"
                      className="h-1 w-full overflow-hidden rounded-full bg-blue-100"
                    >
                      <div className="h-full w-1/3 animate-upload-progress rounded-full bg-blue-500" />
                    </div>
                  ) : (
                    <p role="alert" className="text-xs text-red-700">
                      Could not save: {upload.error}
                    </p>
                  )}
                  {/* mt-auto keeps the badge at the bottom, so an upload
                      slot and a document tile line their badges up.
                      Wrapping it in an output element means screen readers
                      announce the phase. */}
                  {upload.status === "uploading" && (
                    <output className="mt-auto flex items-center gap-2 pt-2">
                      <DocumentUploadBadge phase="uploading" />
                    </output>
                  )}
                </div>
                {upload.status === "error" && (
                  <button
                    type="button"
                    className="shrink-0 cursor-pointer self-start rounded-md p-1 text-gray-400 hover:bg-white hover:text-gray-600"
                    aria-label={`Dismiss ${upload.title}`}
                    onClick={() => onDismissUpload(upload.id)}
                  >
                    <X size={14} />
                  </button>
                )}
              </div>
            ))}

            {selected.map((document) => (
              <div
                key={document.id}
                className={tileClassName(document.status === "error")}
              >
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                  <p className="truncate text-xs font-medium text-gray-900">
                    {document.title}
                  </p>
                  <p className="text-xs text-gray-500">
                    {document.meta.type.toUpperCase()} -{" "}
                    {formatFileSize(document.meta.size)}
                  </p>
                  {/* A document is only listed once the server has the
                      file, so the transfer badge is always "uploaded"
                      here, whatever the extraction does next. */}
                  <div className="mt-auto flex flex-wrap items-center gap-2 pt-2">
                    <DocumentUploadBadge phase="uploaded" />
                    <DocumentStatusBadge status={document.status} />
                    {document.status === "error" && (
                      <button
                        type="button"
                        className="inline-flex cursor-pointer items-center gap-1 text-[11px] font-medium text-blue-700 hover:underline disabled:cursor-not-allowed disabled:opacity-50"
                        aria-label={`Retry ${document.title}`}
                        onClick={() => void onRetry(document.id)}
                        disabled={isSaving}
                      >
                        <RotateCcw size={10} />
                        Retry
                      </button>
                    )}
                  </div>
                </div>
                <button
                  type="button"
                  className="shrink-0 cursor-pointer self-start rounded-md p-1 text-gray-400 hover:bg-white hover:text-gray-600 disabled:cursor-not-allowed disabled:opacity-50"
                  aria-label={`Remove ${document.title}`}
                  onClick={() => setPendingRemoval(document)}
                  disabled={isSaving}
                >
                  <X size={14} />
                </button>
              </div>
            ))}
          </div>
        ) : null}
        {!isLoading &&
          !loadError &&
          selected.length === 0 &&
          uploads.length === 0 && (
            <p className="rounded-md border border-gray-200 bg-white px-3 py-2 text-xs text-gray-600">
              {isPublishable
                ? "No publishable assets are attached to this drafting session."
                : "No temporary context documents are attached to this drafting session."}
            </p>
          )}

        {/* Removal confirmation; deletes only after explicit approval. */}
        <ConfirmRemovalDialog
          open={pendingRemoval !== null}
          title={
            isPublishable
              ? "Remove publishable asset"
              : "Remove context document"
          }
          message={
            isPublishable
              ? `"${pendingRemoval?.title}" will be removed from this session's publishable assets. You would need to upload it again to use it in a future draft.`
              : `"${pendingRemoval?.title}" will be deleted and would need to be uploaded again to feed the drafting context.`
          }
          confirmLabel={isPublishable ? "Remove asset" : "Delete document"}
          onConfirm={async () => {
            if (pendingRemoval) {
              await onRemove(pendingRemoval.id);
              setPendingRemoval(null);
            }
          }}
          onCancel={() => setPendingRemoval(null)}
        />
      </div>
    </Pane>
  );
}
