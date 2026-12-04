/**
 * The two requests that store the feedback of the current user.
 *
 * One user holds at most one feedback of a kind per message, so a save on
 * a message that already has one edits it rather than adding a second. A
 * body also replaces the whole feedback, which is why every call sends the
 * values the feedback should end with, not only the ones that changed.
 */

import { apiFetch } from "@/api/csrf-token";
import type { components } from "@/api/schema";
import { getConfig } from "@/config";
import type { FeedbackIssue, FeedbackRating, FeedbackType } from "../feedback";

type DraftingFeedback = components["schemas"]["DraftingFeedback"];

/** What one call writes, beyond the target it is about. */
export interface FeedbackValues {
  /** The thumb, on feedback of the message kind. */
  rating?: FeedbackRating;
  /** The quality in stars, on feedback of the draft kind. */
  quality?: number;
  /** The issues found, on feedback of the draft kind. */
  issues?: FeedbackIssue[];
  /** The free text of either kind. */
  remark?: string;
}

/**
 * Names the target the way its kind of feedback addresses it.
 *
 * A rating answers a reply, which the stream and the transcript name by
 * the same message id. An evaluation answers a draft, and the card holds
 * the call that saved it from the moment the call is made, while the row
 * the site wrote for it has no name the browser knows until the next
 * load.
 */
function targetOf(
  target: string,
  type: FeedbackType,
): { messageId: string } | { toolCallId: string } {
  return type === "draft" ? { toolCallId: target } : { messageId: target };
}

/**
 * Keeps the values that say something, and drops the empty ones.
 *
 * The request schema allows the fields of one kind of feedback and
 * refuses the rest. A field with no value is left out rather than sent
 * empty. An empty issue list and an empty remark say nothing, and go the
 * same way.
 */
function filledValues(values: FeedbackValues): FeedbackValues {
  const said = Object.entries(values).filter(([, value]) =>
    typeof value === "string" || Array.isArray(value)
      ? value.length > 0
      : value !== undefined,
  );

  return Object.fromEntries(said) as FeedbackValues;
}

/** Creates the feedback of the current user on a target, or edits it. */
export async function saveFeedback(
  target: string,
  type: FeedbackType,
  values: FeedbackValues,
): Promise<DraftingFeedback> {
  const response = await apiFetch(
    `${getConfig().apiBaseUrl}/plugins/drafting/save-feedback`,
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        sessionId: getConfig().sessionId,
        ...targetOf(target, type),
        type,
        ...filledValues(values),
      }),
    },
  );
  if (!response.ok) {
    throw new Error(`Drafting save-feedback error: ${response.status}`);
  }

  return (await response.json()) as DraftingFeedback;
}

/** Removes the feedback of the current user on a target. */
export async function deleteFeedback(
  target: string,
  type: FeedbackType,
): Promise<boolean> {
  const response = await apiFetch(
    `${getConfig().apiBaseUrl}/plugins/drafting/delete-feedback`,
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        sessionId: getConfig().sessionId,
        ...targetOf(target, type),
        type,
      }),
    },
  );
  if (!response.ok) {
    throw new Error(`Drafting delete-feedback error: ${response.status}`);
  }
  const result = (await response.json()) as { deleted: boolean };

  return result.deleted;
}
