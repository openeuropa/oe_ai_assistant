/**
 * What the feedback controls of one message need to work.
 *
 * The controls draw what the store holds and report what the reader did,
 * and this hook joins the two. We send a write to the backend first and
 * put it in the store second, so the thread only shows feedback the
 * backend took. A failed request leaves the store alone and hands the
 * control an error to show.
 */

import { useCallback, useState } from "react";
import { avatarColorClass } from "@/components/ui/user-avatar";
import { useAppStore } from "@/store";
import type { FeedbackValues } from "../api/feedback-api";
import { deleteFeedback, saveFeedback } from "../api/feedback-api";
import type { EvaluationValues } from "../components/evaluation-form";
import type { Feedback, FeedbackRating, FeedbackType } from "../feedback";
import { ownFeedback } from "../feedback";
import {
  getDraftingState,
  setMessageFeedback,
  useMessageFeedback,
} from "../store";

/** What a control needs from this hook, ready to spread. */
export interface FeedbackControls {
  /** The feedback on this message the reader may see. */
  entries: Feedback[];
  /** The color an author keeps across the session, by participant order. */
  colorOf: (userId: string) => string;
  /**
   * Stores the rating of the reader, with its remark.
   *
   * Every write below answers whether it landed. A form that closes on a
   * write the site refused would take the reader's words with it, so the
   * caller waits for the answer before it closes anything.
   */
  onSaveRating: (rating: FeedbackRating, remark: string) => Promise<boolean>;
  /** Removes the reader's own feedback. */
  onRemove: () => Promise<boolean>;
  /** Saves the reader's own evaluation of a draft. */
  onSubmitEvaluation: (values: EvaluationValues) => Promise<boolean>;
  /** A request is in flight. */
  isSaving: boolean;
  /** What went wrong with the last request. */
  error?: string;
}

/**
 * Turns a user id into a palette position.
 *
 * The same id gives the same color on every reload and in every browser,
 * which is what keeps an avatar row readable.
 */
function colorSeed(userId: string): number {
  let seed = 0;
  for (const character of userId) {
    seed += character.charCodeAt(0);
  }

  return seed;
}

/**
 * The controls of one message, wired to the store and to the backend.
 *
 * @param target
 *   What the feedback is about: the message id for a rating, the id of
 *   the tool call that saved the draft for an evaluation. Pass undefined
 *   for a reply the stream has not sent an id for yet, and every write is
 *   dropped.
 * @param type
 *   Which kind of feedback this message takes.
 */
export function useFeedbackControls(
  target: string | undefined,
  type: FeedbackType,
): FeedbackControls {
  const entries = useMessageFeedback(target);
  const participants = useAppStore((state) => state.sessionParticipants);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | undefined>(undefined);

  /** The color an author carries through the whole session. */
  const colorOf = useCallback(
    (userId: string) => {
      const index = participants.findIndex(
        (participant) => participant.id === userId,
      );

      // The participants are the people who wrote in the chat, and a
      // reader can rate a session without writing in it. An author the
      // list does not hold would take the grey of an unknown user, and
      // every such author the same grey, so their id picks a color.
      return avatarColorClass(index >= 0 ? index : colorSeed(userId));
    },
    [participants],
  );

  /**
   * Saves the reader's own feedback, or removes it.
   *
   * A save replaces the whole feedback server side, so we merge the new
   * values over the entry we already hold and send the result. Switching
   * the thumb on a rating keeps the remark that went with it.
   */
  const write = useCallback(
    async (values: FeedbackValues | null): Promise<boolean> => {
      if (target === undefined) {
        return false;
      }
      const current = getDraftingState().feedback[target] ?? [];
      const others = current.filter((entry) => !entry.own);
      const own = ownFeedback(current);

      setIsSaving(true);
      setError(undefined);
      try {
        if (values === null) {
          await deleteFeedback(target, type);
          setMessageFeedback(target, others);
        } else {
          const stored = await saveFeedback(target, type, {
            rating: values.rating ?? own?.rating,
            quality: values.quality ?? own?.quality,
            issues: values.issues ?? own?.issues,
            remark: values.remark ?? own?.remark,
          });
          setMessageFeedback(target, [...others, stored]);
        }
      } catch {
        setError("The feedback could not be saved. Try again.");

        return false;
      } finally {
        setIsSaving(false);
      }

      return true;
    },
    [target, type],
  );

  return {
    entries,
    colorOf,
    isSaving,
    error,
    onSaveRating: useCallback(
      (rating: FeedbackRating, remark: string) => write({ rating, remark }),
      [write],
    ),
    onRemove: useCallback(() => write(null), [write]),
    onSubmitEvaluation: useCallback(
      (values: EvaluationValues) =>
        write({
          quality: values.quality,
          issues: values.issues,
          remark: values.remark,
        }),
      [write],
    ),
  };
}
