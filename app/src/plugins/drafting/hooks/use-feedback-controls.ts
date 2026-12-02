/**
 * What the feedback controls of one message need to work.
 *
 * The controls draw what the store holds and report what the reader did,
 * and this hook joins the two. A click writes to the store right away and
 * sends the same values to the backend. If the request fails, the store
 * goes back to what it was and the control gets an error to show.
 */

import { useCallback, useState } from "react";
import { avatarColorClass } from "@/components/ui/user-avatar";
import { getConfig } from "@/config";
import { useAppStore } from "@/store";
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
 * The reader's own feedback, as the store holds it until the save answers.
 *
 * A first entry has no id from the backend yet, so it gets a local one.
 */
function localEntry(
  target: string,
  type: FeedbackType,
  previous: Feedback | undefined,
  values: Partial<Feedback>,
): Feedback {
  const now = new Date().toISOString();
  const config = getConfig();

  return {
    id: previous?.id ?? `local-${target}-${type}`,
    type,
    messageId: target,
    userId: config.userId,
    userName: config.userName,
    own: true,
    createdAt: previous?.createdAt ?? now,
    updatedAt: now,
    ...values,
  };
}

/**
 * The controls of one message, wired to the store and to the backend.
 *
 * @param target
 *   The stored row the feedback is about. A reply with no stored row yet
 *   passes undefined, and every write is dropped.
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
   * Writes the reader's own feedback to the store, then to the backend.
   *
   * A save replaces every field of the feedback, so the new values go out
   * merged over the entry we already have. Switching the thumb on a rating
   * sends its remark again rather than dropping it.
   */
  const write = useCallback(
    async (values: Partial<Feedback> | null): Promise<boolean> => {
      if (target === undefined) {
        return false;
      }
      const before = getDraftingState().feedback[target] ?? [];
      const others = before.filter((entry) => !entry.own);
      const own = ownFeedback(before);
      const next =
        values === null
          ? undefined
          : localEntry(target, type, own, { ...own, ...values });

      setMessageFeedback(
        target,
        next === undefined ? others : [...others, next],
      );
      setIsSaving(true);
      setError(undefined);
      try {
        if (next === undefined) {
          await deleteFeedback(target, type);
        } else {
          const stored = await saveFeedback(target, type, {
            rating: next.rating,
            quality: next.quality,
            issues: next.issues,
            remark: next.remark,
          });
          // The response carries the id and the timestamps the backend
          // assigned, which a later edit of this feedback needs.
          setMessageFeedback(target, [...others, stored]);
        }
      } catch {
        setMessageFeedback(target, before);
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
