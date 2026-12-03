/**
 * The panel that opens under a message, holding one rating.
 *
 * Everyone reads the same panel, their own rating included, and the pen in
 * the corner opens the form on their own. A thumb opens that form too: a
 * thumb chooses a rating rather than storing one, and nothing reaches the
 * site until Save.
 */

import { Check, Pencil, ThumbsDown, ThumbsUp, Trash2 } from "lucide-react";
import { useId, useState } from "react";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { UserAvatar } from "@/components/ui/user-avatar";
import type { FeedbackRating } from "../feedback";
import { REMARK_MAX_LENGTH } from "../feedback";
import { formatDraftDateShort } from "../format-draft-date";

export interface RatingPanelProps {
  /** The author of the rating, named in the heading and on the avatar. */
  authorName: string;
  /** Background color class of the author, from avatarColorClass(). */
  colorClass: string;
  /** The reader wrote this rating, so they may edit and remove it. */
  isOwn: boolean;
  /** The thumb the panel shows: the stored one, or the one being chosen. */
  rating: FeedbackRating;
  /** What the author wrote, if anything. */
  remark?: string;
  /** RFC 3339 time of the last edit, absent until the rating is saved. */
  updatedAt?: string;
  /** The form is open in place of the remark. */
  isEditing?: boolean;
  /** Opens the form on the reader's own rating. */
  onEdit?: () => void;
  /** Stores the rating with this remark. */
  onSave?: (remark: string) => Promise<void> | void;
  /** Closes the form and leaves the stored rating as it was. */
  onCancel?: () => void;
  /** Removes the stored rating. Leave it out to hide the Remove button. */
  onRemove?: () => Promise<void> | void;
  /** A request is in flight, so the buttons wait for it. */
  isSaving?: boolean;
  /** What went wrong with the last request. */
  error?: string;
}

/** The verdict pill, which says which thumb the rating carries. */
function Verdict({ rating }: { rating: FeedbackRating }) {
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

/** One rating, read-only or with its form open. */
export function RatingPanel({
  authorName,
  colorClass,
  isOwn,
  rating,
  remark,
  updatedAt,
  isEditing = false,
  onEdit,
  onSave,
  onCancel,
  onRemove,
  isSaving = false,
  error,
}: RatingPanelProps) {
  const [draft, setDraft] = useState(remark ?? "");
  // Panels on two messages can stand open at once. A fixed id on the
  // remark field would then point one label at the other panel's field.
  const remarkId = useId();

  return (
    <div
      className={`mt-2 rounded-lg border border-gray-200 p-3 ${
        isEditing ? "bg-white" : "bg-gray-50"
      }`}
    >
      <div className="flex items-center gap-2">
        <UserAvatar name={authorName} colorClass={colorClass} size="xs" />
        <span className="text-sm font-semibold text-gray-900">
          {isOwn ? "Your rating" : authorName}
        </span>
        <Verdict rating={rating} />

        <span className="ml-auto flex items-center gap-2">
          {isOwn && !isEditing && (
            <button
              type="button"
              onClick={onEdit}
              aria-label="Edit your rating"
              className="cursor-pointer rounded-md p-1 text-gray-400 hover:bg-gray-200 hover:text-gray-700"
            >
              <Pencil size={14} />
            </button>
          )}
          {updatedAt && (
            <span className="text-xs text-gray-400">
              {formatDraftDateShort(new Date(updatedAt))}
            </span>
          )}
        </span>
      </div>

      {isEditing ? (
        <div className="mt-2">
          <label
            htmlFor={remarkId}
            className="mb-1 block text-xs text-gray-500"
          >
            Remark (optional)
          </label>
          <Textarea
            id={remarkId}
            value={draft}
            maxLength={REMARK_MAX_LENGTH}
            placeholder="What made this answer good or bad?"
            onChange={(event) => setDraft(event.target.value)}
            className="min-h-16 text-sm text-gray-900"
          />
          <div className="mt-2 flex items-center gap-2">
            <Button
              size="sm"
              className="cursor-pointer"
              disabled={isSaving}
              onClick={() => void onSave?.(draft)}
            >
              <Check size={14} />
              {isSaving ? "Saving" : "Save"}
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
            {onRemove && (
              <Button
                size="sm"
                variant="destructive"
                className="cursor-pointer"
                disabled={isSaving}
                onClick={() => void onRemove?.()}
              >
                <Trash2 size={14} />
                Remove rating
              </Button>
            )}
            <span className="ml-auto text-xs text-gray-400 tabular-nums">
              {draft.length} / {REMARK_MAX_LENGTH}
            </span>
          </div>
        </div>
      ) : (
        <p className="mt-2 text-sm leading-relaxed text-gray-700">
          {remark || <span className="text-gray-400">No remark.</span>}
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
