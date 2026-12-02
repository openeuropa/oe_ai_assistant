/**
 * The thumbs under one assistant reply, with who chose which.
 *
 * A click writes the rating at once, so the thumb fills immediately and the
 * panel opens on the remark. The avatars beside each thumb are the people
 * who chose it, and the current user joins the row once they save the
 * panel.
 */

import { ThumbsDown, ThumbsUp } from "lucide-react";
import { useState } from "react";
import type { Feedback, FeedbackRating } from "../feedback";
import { ownFeedback, ratedWith } from "../feedback";
import { FeedbackAvatar } from "./feedback-avatar";
import { RatingPanel } from "./rating-panel";

export interface MessageRatingProps {
  /** The ratings on this message the reader may see. */
  entries: Feedback[];
  /** The color class of an author, from avatarColorClass(). */
  colorOf: (userId: string) => string;
  /** Sets the rating, or clears it when the same thumb is clicked again. */
  onRate: (rating: FeedbackRating | null) => void;
  /** Saves the remark of the current user's rating. */
  onSaveRemark: (remark: string) => void;
  /** Removes the rating of the current user. */
  onRemove: () => void;
  /**
   * The message has no stored id yet, so it takes no rating. A reply still
   * streaming is in that state.
   */
  isDisabled?: boolean;
  /** A request is in flight. */
  isSaving?: boolean;
  /** What went wrong with the last request. */
  error?: string;
}

/** One thumb, filled when the current user chose it. */
function Thumb({
  rating,
  isChosen,
  isDisabled,
  onClick,
}: {
  rating: FeedbackRating;
  isChosen: boolean;
  isDisabled: boolean;
  onClick: () => void;
}) {
  const Icon = rating === "up" ? ThumbsUp : ThumbsDown;
  const chosenColor = rating === "up" ? "text-blue-600" : "text-red-700";

  return (
    <button
      type="button"
      onClick={onClick}
      disabled={isDisabled}
      aria-pressed={isChosen}
      aria-label={rating === "up" ? "Good reply" : "Bad reply"}
      className={`flex h-6 w-6 cursor-pointer items-center justify-center rounded-md transition-colors hover:bg-gray-100 hover:text-gray-700 disabled:cursor-not-allowed disabled:opacity-40 ${
        isChosen ? chosenColor : "text-gray-400"
      }`}
    >
      <Icon size={15} className={isChosen ? "fill-current" : undefined} />
    </button>
  );
}

/** The rating controls of one message, and the panel they open. */
export function MessageRating({
  entries,
  colorOf,
  onRate,
  onSaveRemark,
  onRemove,
  isDisabled = false,
  isSaving = false,
  error,
}: MessageRatingProps) {
  // The panel of one author at a time, so the thread never grows two deep.
  const [openUserId, setOpenUserId] = useState<string | null>(null);
  const [isEditing, setIsEditing] = useState(false);

  const own = ownFeedback(entries);
  const open = entries.find((entry) => entry.userId === openUserId);

  /** Opens the panel of an author, or closes the one already open. */
  const toggle = (userId: string, editing = false) => {
    const isSame = openUserId === userId;
    setOpenUserId(isSame ? null : userId);
    setIsEditing(isSame ? false : editing);
  };

  /** Records the click on a thumb and opens the remark form on it. */
  const rate = (rating: FeedbackRating) => {
    if (own?.rating === rating) {
      onRate(null);
      setOpenUserId(null);
      setIsEditing(false);

      return;
    }
    onRate(rating);
    if (own) {
      toggle(own.userId, true);

      return;
    }
    // The rating of a first-time rater has no entry to open yet, and the
    // parent hands one back on the next render.
    setIsEditing(true);
  };

  return (
    <>
      <span className="flex items-center gap-3">
        {(["up", "down"] as const).map((rating) => (
          <span key={rating} className="inline-flex items-center gap-1">
            <Thumb
              rating={rating}
              isChosen={own?.rating === rating}
              isDisabled={isDisabled}
              onClick={() => rate(rating)}
            />
            {ratedWith(entries, rating).map((entry) => (
              <FeedbackAvatar
                key={entry.id}
                name={entry.own ? "You" : entry.userName}
                colorClass={colorOf(entry.userId)}
                hasRemark={Boolean(entry.remark)}
                isOpen={openUserId === entry.userId}
                isDimmed={openUserId !== null && openUserId !== entry.userId}
                onClick={() => toggle(entry.userId)}
              />
            ))}
          </span>
        ))}
        {isDisabled && (
          <span className="text-xs text-gray-400">
            Rating available once the reply is stored
          </span>
        )}
      </span>

      {/* The own entry opens its form straight after a thumb click, before
          the reader has clicked the avatar it has no row in yet. */}
      {(open || (isEditing && own)) && (
        <div className="w-full">
          <RatingPanel
            entry={(open ?? own) as Feedback}
            colorClass={colorOf((open ?? own)?.userId ?? "")}
            isEditing={isEditing && (open ?? own)?.own === true}
            onEdit={() => setIsEditing(true)}
            onSave={(remark) => {
              onSaveRemark(remark);
              setIsEditing(false);
              setOpenUserId(null);
            }}
            onCancel={() => {
              setIsEditing(false);
              setOpenUserId(null);
            }}
            onRemove={() => {
              onRemove();
              setIsEditing(false);
              setOpenUserId(null);
            }}
            isSaving={isSaving}
            error={error}
          />
        </div>
      )}
    </>
  );
}
