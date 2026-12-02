/**
 * Feedback the users of a session give on what the assistant produced.
 *
 * Two kinds share one shape: a thumbs up or down on an assistant reply, and
 * an evaluation of a draft the session saved. The types come from the
 * OpenAPI contract, and the helpers below are what the controls need to
 * decide what to draw.
 */

import type { components } from "@/api/schema";

/** One feedback, as the API returns it. */
export type ApiFeedback = components["schemas"]["DraftingFeedback"];

/** Which kind of feedback this is, and which fields it carries. */
export type FeedbackType = components["schemas"]["DraftingFeedbackType"];

/** The two directions a message rating can take. */
export type FeedbackRating = "up" | "down";

/** One thing an editor can report about a draft. */
export type FeedbackIssue = components["schemas"]["DraftingFeedbackIssue"];

/**
 * A feedback as the app holds it.
 *
 * The store keeps the rating of the current user from the moment they click
 * a thumb, while the avatar row waits for them to save the panel. Nothing in
 * the API says so, hence the extra flag.
 */
export interface Feedback extends ApiFeedback {
  /** The current user rated, and has not saved the panel yet. */
  pending?: boolean;
}

/** What an editor can report about a draft, in the order the form shows. */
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
 * Orders the feedback of one message, the current user first.
 *
 * The rest follow in the order they were given, so a reader who returns to a
 * message finds the avatars where they left them.
 */
export function orderFeedback(entries: Feedback[]): Feedback[] {
  const own = entries.filter((entry) => entry.own);
  const others = entries
    .filter((entry) => !entry.own)
    .sort((a, b) => a.createdAt.localeCompare(b.createdAt));

  return [...own, ...others];
}

/** The feedback the current user gave, if any. */
export function ownFeedback(entries: Feedback[]): Feedback | undefined {
  return entries.find((entry) => entry.own);
}

/**
 * The feedback that draws an avatar.
 *
 * A rating the current user has not saved from the panel stays out of the
 * row: the filled thumb is what tells them it is recorded.
 */
export function avatarFeedback(entries: Feedback[]): Feedback[] {
  return orderFeedback(entries).filter((entry) => !entry.pending);
}

/** The ratings of one side of the thumbs, in avatar order. */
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
