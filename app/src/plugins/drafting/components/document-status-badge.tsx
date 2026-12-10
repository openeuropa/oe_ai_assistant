import { Loader2, TriangleAlert } from "lucide-react";
import {
  type DocumentStatusTone,
  type DocumentUploadPhase,
  describeDocumentStatus,
  describeDocumentUpload,
} from "../document-status";
import type { DraftingDocumentStatus } from "../types";

/** Tailwind classes per badge tone. */
const TONE_CLASSES: Record<DocumentStatusTone, string> = {
  neutral: "bg-gray-100 text-gray-700",
  progress: "bg-blue-100 text-blue-700",
  success: "bg-green-100 text-green-700",
  danger: "bg-red-100 text-red-700",
};

/** Tailwind classes both badges share. */
const PILL_CLASSES =
  "inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium";

/**
 * Small pill showing where a document is in the extraction pipeline.
 *
 * In-flight states show a spinner so the editor knows the server is busy.
 */
export function DocumentStatusBadge({
  status,
}: {
  status: DraftingDocumentStatus;
}) {
  const description = describeDocumentStatus(status);
  return (
    <span
      data-testid="document-status"
      data-status={status}
      className={`${PILL_CLASSES} ${TONE_CLASSES[description.tone]}`}
    >
      {description.busy && <Loader2 size={10} className="animate-spin" />}
      {status === "error" && <TriangleAlert size={10} aria-hidden="true" />}
      {description.label}
    </span>
  );
}

/**
 * Small pill showing whether the server has the file yet.
 *
 * Storing a file and processing it are two different things. The
 * extraction that DocumentStatusBadge reports only starts once the file
 * is stored.
 */
export function DocumentUploadBadge({ phase }: { phase: DocumentUploadPhase }) {
  const description = describeDocumentUpload(phase);
  return (
    <span
      data-testid="document-upload"
      data-phase={phase}
      className={`${PILL_CLASSES} ${TONE_CLASSES[description.tone]}`}
    >
      {description.busy && <Loader2 size={10} className="animate-spin" />}
      {description.label}
    </span>
  );
}
