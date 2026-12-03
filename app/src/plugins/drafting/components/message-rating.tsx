/**
 * The thumbs under one assistant reply, and who chose which.
 *
 * A thumb chooses a rating and opens the form on it. Nothing reaches the
 * site until the reader saves, so up, then down, then up again writes
 * nothing: the three clicks edit one rating that is still being composed.
 * The avatars beside a thumb are the people whose rating the site holds.
 */

import { ThumbsDown, ThumbsUp } from "lucide-react";
import { useState } from "react";
import type { Feedback, FeedbackRating } from "../feedback";
import { ownFeedback, ratedWith } from "../feedback";
import { FeedbackAvatar } from "./feedback-avatar";
import type { RatingPanelProps } from "./rating-panel";
import { RatingPanel } from "./rating-panel";

export interface MessageRatingProps {
  /** The ratings on this message the reader may see. */
  entries: Feedback[];
  /** The id of the reader, which colors a rating they have not saved yet. */
  currentUserId: string;
  /** The name of the reader, shown on a rating they are writing. */
  currentUserName: string;
  /** The color class of an author, from avatarColorClass(). */
  colorOf: (userId: string) => string;
  /** Stores the rating of the reader, with its remark. */
  onSave: (rating: FeedbackRating, remark: string) => Promise<boolean>;
  /** Removes the rating of the reader. */
  onRemove: () => Promise<boolean>;
  /**
   * The message has no id yet, so it takes no rating. A reply that is
   * still streaming has none.
   */
  isDisabled?: boolean;
  /** A request is in flight. */
  isSaving?: boolean;
  /** What went wrong with the last request. */
  error?: string;
}

/** One thumb, filled when it is the rating in hand. */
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
  currentUserId,
  currentUserName,
  colorOf,
  onSave,
  onRemove,
  isDisabled = false,
  isSaving = false,
  error,
}: MessageRatingProps) {
  // The rating the reader is composing, which the thumbs set and only a
  // save stores. Null while they are reading rather than writing.
  const [chosen, setChosen] = useState<FeedbackRating | null>(null);
  // The panel of one author at a time, so the thread never stacks two.
  const [openUserId, setOpenUserId] = useState<string | null>(null);

  const own = ownFeedback(entries);
  const open = entries.find((entry) => entry.userId === openUserId);

  /** Closes whatever is open and forgets the rating in hand. */
  const close = () => {
    setChosen(null);
    setOpenUserId(null);
  };

  /** Picks a thumb, or puts the form away when it is picked again. */
  const choose = (rating: FeedbackRating) => {
    if (chosen === rating) {
      close();

      return;
    }
    setChosen(rating);
    setOpenUserId(null);
  };

  /** Opens the panel of an author, or closes the one already open. */
  const toggle = (userId: string) => {
    if (openUserId === userId) {
      close();

      return;
    }
    setChosen(null);
    setOpenUserId(userId);
  };

  // Only one panel shows at a time. A rating the reader is composing wins
  // over the stored rating behind an avatar they clicked.
  const panel: RatingPanelProps | undefined =
    chosen !== null
      ? {
          authorName: currentUserName,
          colorClass: colorOf(own?.userId ?? currentUserId),
          isOwn: true,
          isEditing: true,
          rating: chosen,
          remark: own?.remark,
          updatedAt: own?.updatedAt,
          isSaving,
          error,
          onSave: async (remark) => {
            if (await onSave(chosen, remark)) {
              close();
            }
          },
          onCancel: close,
          // Without a stored rating there is nothing to remove, and the
          // panel hides its Remove button when onRemove is absent.
          onRemove:
            own &&
            (async () => {
              if (await onRemove()) {
                close();
              }
            }),
        }
      : open && {
          authorName: open.userName,
          colorClass: colorOf(open.userId),
          isOwn: open.own,
          rating: open.rating ?? "up",
          remark: open.remark,
          updatedAt: open.updatedAt,
          onEdit: () => setChosen(open.rating ?? "up"),
        };

  return (
    <>
      <span className="flex items-center gap-3">
        {(["up", "down"] as const).map((rating) => (
          <span key={rating} className="inline-flex items-center gap-1">
            <Thumb
              rating={rating}
              isChosen={(chosen ?? own?.rating) === rating}
              isDisabled={isDisabled}
              onClick={() => choose(rating)}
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

      {panel && (
        <div className="w-full">
          {/*
            RatingPanel seeds its remark field once and holds the reader's
            typing after that. Without a key, React reuses the element and
            another author's remark stays in the reader's form.
          */}
          <RatingPanel key={chosen !== null ? "own" : openUserId} {...panel} />
        </div>
      )}
    </>
  );
}
