/**
 * The thumbs under one assistant reply, and who chose which.
 *
 * A click writes the rating at once, so the thumb fills immediately and the
 * panel opens on the remark. The avatars beside a thumb are the people who
 * chose it, and the reader joins the row once they save the panel.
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
  onRate: (rating: FeedbackRating | null) => Promise<boolean> | boolean;
  /**
   * Saves the remark of the current user's rating, and answers whether
   * the site took it. The form stays open on a refusal.
   */
  onSaveRemark: (remark: string) => Promise<boolean> | boolean;
  /** Removes the rating of the current user. */
  onRemove: () => Promise<boolean> | boolean;
  /**
   * The message has no stored id yet, so it takes no rating. A reply that
   * is still streaming has none.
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
  // One panel at a time, so the thread never stacks two of them.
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

  /** Records a thumb and opens the form, or clears the rating. */
  const rate = (rating: FeedbackRating) => {
    if (own?.rating === rating) {
      void onRate(null);
      setOpenUserId(null);
      setIsEditing(false);

      return;
    }
    void onRate(rating);
    if (own) {
      toggle(own.userId, true);

      return;
    }
    // A first-time rater has no entry yet, so there is nothing to open by
    // user id. The parent hands the entry back on the next render, and
    // isEditing is what opens the form on it.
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
                name={entry.userName}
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

      {/* Right after a thumb click the reader's entry is pending, so it
          has no avatar to click. isEditing is what opens its form. */}
      {(open || (isEditing && own)) && (
        <div className="w-full">
          <RatingPanel
            entry={(open ?? own) as Feedback}
            colorClass={colorOf((open ?? own)?.userId ?? "")}
            isEditing={isEditing && (open ?? own)?.own === true}
            onEdit={() => setIsEditing(true)}
            onSave={async (remark) => {
              if (!(await onSaveRemark(remark))) {
                return;
              }
              setIsEditing(false);
              setOpenUserId(null);
            }}
            onCancel={() => {
              setIsEditing(false);
              setOpenUserId(null);
            }}
            onRemove={async () => {
              if (!(await onRemove())) {
                return;
              }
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
