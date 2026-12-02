/**
 * The panel that opens under a message, holding one rating.
 *
 * Everybody reads the same panel, their own rating included: the thumb is
 * already saved by the time it opens, so there is nothing to confirm. The
 * author edits the remark from the pen in the corner, which swaps the text
 * for the form.
 */

import { Check, Pencil, ThumbsDown, ThumbsUp, Trash2 } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { UserAvatar } from "@/components/ui/user-avatar";
import type { Feedback } from "../feedback";
import { REMARK_MAX_LENGTH } from "../feedback";
import { formatDraftDateShort } from "../format-draft-date";

export interface RatingPanelProps {
  /** The rating this panel shows. */
  entry: Feedback;
  /** Background color class of the author, from avatarColorClass(). */
  colorClass: string;
  /** The form is open instead of the remark. Only an author sees it. */
  isEditing?: boolean;
  /** Opens the form on the author's own rating. */
  onEdit?: () => void;
  /** Saves the remark, which also puts the author's avatar in the row. */
  onSave?: (remark: string) => void;
  /** Closes the form and keeps the remark as it was. */
  onCancel?: () => void;
  /** Removes the whole rating, thumb included. */
  onRemove?: () => void;
  /** A request is in flight, so the buttons wait for it. */
  isSaving?: boolean;
  /** What went wrong with the last request. */
  error?: string;
}

/** The verdict pill, which says which thumb the author chose. */
function Verdict({ rating }: { rating: string | undefined }) {
  const isUp = rating === "up";
  const Icon = isUp ? ThumbsUp : ThumbsDown;

  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium ${
        isUp
          ? "border-blue-200 bg-blue-50 text-blue-700"
          : "border-red-200 bg-red-50 text-red-700"
      }`}
    >
      <Icon size={12} className="fill-current" />
      {isUp ? "Good" : "Bad"}
    </span>
  );
}

/** One rating, read-only or with its remark form open. */
export function RatingPanel({
  entry,
  colorClass,
  isEditing = false,
  onEdit,
  onSave,
  onCancel,
  onRemove,
  isSaving = false,
  error,
}: RatingPanelProps) {
  const [remark, setRemark] = useState(entry.remark ?? "");

  return (
    <div
      className={`mt-2 rounded-lg border border-gray-200 p-3 ${
        isEditing ? "bg-white" : "bg-gray-50"
      }`}
    >
      <div className="flex items-center gap-2">
        <UserAvatar name={entry.userName} colorClass={colorClass} size="xs" />
        <span className="text-sm font-semibold text-gray-900">
          {entry.own ? "Your rating" : entry.userName}
        </span>
        <Verdict rating={entry.rating} />

        <span className="ml-auto flex items-center gap-2">
          {entry.own && !isEditing && (
            <button
              type="button"
              onClick={onEdit}
              aria-label="Edit your rating"
              className="cursor-pointer rounded-md p-1 text-gray-400 hover:bg-gray-200 hover:text-gray-700"
            >
              <Pencil size={14} />
            </button>
          )}
          <span className="text-xs text-gray-400">
            {formatDraftDateShort(new Date(entry.updatedAt))}
          </span>
        </span>
      </div>

      {isEditing ? (
        <div className="mt-2">
          <label
            htmlFor={`remark-${entry.id}`}
            className="mb-1 block text-xs text-gray-500"
          >
            Remark (optional)
          </label>
          <Textarea
            id={`remark-${entry.id}`}
            value={remark}
            maxLength={REMARK_MAX_LENGTH}
            placeholder="What made this answer good or bad?"
            onChange={(event) => setRemark(event.target.value)}
            className="min-h-16 text-sm text-gray-900"
          />
          <div className="mt-2 flex items-center gap-2">
            <Button
              size="sm"
              className="cursor-pointer"
              disabled={isSaving}
              onClick={() => onSave?.(remark)}
            >
              <Check size={14} />
              Save
            </Button>
            <Button
              size="sm"
              variant="outline"
              className="cursor-pointer"
              disabled={isSaving}
              onClick={onCancel}
            >
              Cancel
            </Button>
            <Button
              size="sm"
              variant="destructive"
              className="cursor-pointer"
              disabled={isSaving}
              onClick={onRemove}
            >
              <Trash2 size={14} />
              Remove rating
            </Button>
            <span className="ml-auto text-xs tabular-nums text-gray-400">
              {remark.length} / {REMARK_MAX_LENGTH}
            </span>
          </div>
        </div>
      ) : (
        <p className="mt-2 text-sm leading-relaxed text-gray-700">
          {entry.remark || <span className="text-gray-400">No remark.</span>}
        </p>
      )}

      {error && (
        <p role="alert" className="mt-2 text-xs text-red-700">
          {error}
        </p>
      )}
    </div>
  );
}
