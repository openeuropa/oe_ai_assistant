/**
 * What the feedback controls of one message need to work.
 *
 * The controls draw what the store holds and report what the reader did.
 * This hook joins the two: it reads the entries of a message, and answers
 * each action by writing the result back. The requests that make those
 * writes durable are the next layer, and they land in the same place.
 */

import { useCallback } from "react";
import { avatarColorClass } from "@/components/ui/user-avatar";
import { getConfig } from "@/config";
import { useAppStore } from "@/store";
import type { EvaluationValues } from "../components/evaluation-form";
import type { Feedback, FeedbackRating } from "../feedback";
import { ownFeedback } from "../feedback";
import {
  getDraftingState,
  setMessageFeedback,
  useMessageFeedback,
} from "../store";

/** The props every feedback control takes, ready to spread. */
export interface FeedbackControls {
  /** The feedback on this message the reader may see. */
  entries: Feedback[];
  /** The color of an author, as the session header assigns it. */
  colorOf: (userId: string) => string;
  /** Records a thumb, or clears the rating when it is cleared. */
  onRate: (rating: FeedbackRating | null) => void;
  /** Saves the remark of the reader's own rating. */
  onSaveRemark: (remark: string) => void;
  /** Removes the reader's own feedback. */
  onRemove: () => void;
  /** Saves the reader's own evaluation of a draft. */
  onSubmitEvaluation: (values: EvaluationValues) => void;
}

/** Builds the feedback the reader just gave, as the store keeps it. */
function ownEntry(
  messageId: string,
  type: Feedback["type"],
  previous: Feedback | undefined,
  values: Partial<Feedback>,
): Feedback {
  const now = new Date().toISOString();
  const config = getConfig();

  return {
    id: previous?.id ?? `local-${messageId}-${type}`,
    type,
    messageId,
    userId: config.userId,
    userName: config.userName,
    own: true,
    createdAt: previous?.createdAt ?? now,
    updatedAt: now,
    ...values,
  };
}

/**
 * The controls of one message, with the actions wired to the store.
 *
 * @param messageId
 *   The stored row the feedback is about. A reply that has no stored row
 *   yet passes undefined, and the controls render disabled.
 * @param type
 *   Which kind of feedback this message takes.
 */
export function useFeedbackControls(
  messageId: string | undefined,
  type: Feedback["type"],
): FeedbackControls {
  const entries = useMessageFeedback(messageId);
  const participants = useAppStore((state) => state.sessionParticipants);

  /** The color an author carries through the whole session. */
  const colorOf = useCallback(
    (userId: string) =>
      avatarColorClass(
        participants.findIndex((participant) => participant.id === userId),
      ),
    [participants],
  );

  /** Writes the reader's own entry, or drops it when there is none left. */
  const write = useCallback(
    (values: Partial<Feedback> | null) => {
      if (messageId === undefined) {
        return;
      }
      const current = getDraftingState().feedback[messageId] ?? [];
      const others = current.filter((entry) => !entry.own);
      if (values === null) {
        setMessageFeedback(messageId, others);

        return;
      }
      const own = ownFeedback(current);
      setMessageFeedback(messageId, [
        ...others,
        ownEntry(messageId, type, own, { ...own, ...values }),
      ]);
    },
    [messageId, type],
  );

  return {
    entries,
    colorOf,
    onRate: useCallback(
      (rating: FeedbackRating | null) =>
        // A rating is stored on the click, and the avatar waits for the
        // reader to save the panel.
        write(rating === null ? null : { rating, pending: true }),
      [write],
    ),
    onSaveRemark: useCallback(
      (remark: string) => write({ remark, pending: false }),
      [write],
    ),
    onRemove: useCallback(() => write(null), [write]),
    onSubmitEvaluation: useCallback(
      (values: EvaluationValues) =>
        write({
          quality: values.quality,
          issues: values.issues,
          remark: values.remark,
          pending: false,
        }),
      [write],
    ),
  };
}
