/**
 * Feedback the users of a session give on what the assistant produced.
 *
 * Two kinds share one shape. A thumbs up or down goes on an assistant
 * reply, and an evaluation with stars, issues and a remark goes on a draft
 * the session saved. The types come from the OpenAPI contract, and the
 * helpers sort and filter the entries the controls draw.
 */

import type { components } from "@/api/schema";
import type { SessionMessage } from "@/api/session-messages";
import { setDraftingState } from "./store";

/** One feedback, as the API returns it. */
export type ApiFeedback = components["schemas"]["DraftingFeedback"];

/** Whether the feedback is a message rating or a draft evaluation. */
export type FeedbackType = components["schemas"]["DraftingFeedbackType"];

/** The two thumbs a reader can choose on a reply. */
export type FeedbackRating = "up" | "down";

/** One thing an editor can report about a draft. */
export type FeedbackIssue = components["schemas"]["DraftingFeedbackIssue"];

/** One feedback, as the app holds it, which is as the API returns it. */
export type Feedback = ApiFeedback;

/** What an editor can report about a draft, in the form's own order. */
export const FEEDBACK_ISSUES: { key: FeedbackIssue; label: string }[] = [
  { key: "accuracy", label: "Accuracy and completeness towards briefing" },
  { key: "terminology", label: "Terminology and language quality" },
  { key: "layout", label: "Page template support / layout" },
  { key: "det_subjects", label: "DET subjects suggestions" },
  { key: "other", label: "Other" },
];

/** The most characters the form accepts in a remark. */
export const REMARK_MAX_LENGTH = 500;

/**
 * Orders the feedback of one message, the reader's own first.
 *
 * The rest follow in the order they were given, so a reader who comes back
 * to a message finds the avatars where they left them.
 */
export function orderFeedback(entries: Feedback[]): Feedback[] {
  const own = entries.filter((entry) => entry.own);
  const others = entries
    .filter((entry) => !entry.own)
    .sort((a, b) => a.createdAt.localeCompare(b.createdAt));

  return [...own, ...others];
}

/** The feedback the reader gave, if any. */
export function ownFeedback(entries: Feedback[]): Feedback | undefined {
  return entries.find((entry) => entry.own);
}

/** The entries that get an avatar in the row, in the order it draws them. */
export function avatarFeedback(entries: Feedback[]): Feedback[] {
  return orderFeedback(entries);
}

/** The entries behind one thumb, in the order the row draws them. */
export function ratedWith(
  entries: Feedback[],
  rating: FeedbackRating,
): Feedback[] {
  return avatarFeedback(entries).filter((entry) => entry.rating === rating);
}

/** Whether an evaluation says anything at all. */
export function hasEvaluationValues(values: {
  quality?: number;
  issues: FeedbackIssue[];
  remark: string;
}): boolean {
  return (
    values.quality !== undefined ||
    values.issues.length > 0 ||
    values.remark.trim() !== ""
  );
}

/** Moves the feedback of a loaded transcript into the store. */
export function seedFeedback(messages: SessionMessage[]): void {
  const feedback: Record<string, Feedback[]> = {};
  for (const message of messages) {
    for (const entry of message.feedback ?? []) {
      // An evaluation is read on the card of the call it is about, and a
      // rating on the message it was given on.
      const target = entry.toolCallId ?? entry.messageId;
      feedback[target] = [...(feedback[target] ?? []), entry];
    }
  }
  setDraftingState({ feedback });
}
