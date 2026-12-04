/**
 * The participants and the feedback the feedback stories share.
 *
 * One session with four people, so each story can show a row of avatars
 * without inventing its own cast.
 */

import { avatarColorClass } from "../../../src/components/ui/user-avatar";
import type { Feedback } from "../../../src/plugins/drafting/feedback";

/** The participants, the reader first, as the session orders them. */
export const PARTICIPANTS = [
  { id: "1", name: "Giulia Rossi" },
  { id: "2", name: "Anna Weber" },
  { id: "3", name: "Marc Dubois" },
  { id: "4", name: "Pieter Smit" },
];

/** The color an author keeps across the session, by participant order. */
export function colorOf(userId: string): string {
  return avatarColorClass(
    PARTICIPANTS.findIndex((participant) => participant.id === userId),
  );
}

/** The message the rating stories rate. */
const MESSAGE_ID = "11111111-1111-4111-8111-111111111111";

/** The saved draft the evaluation stories evaluate. */
const DRAFT_ID = "22222222-2222-4222-8222-222222222222";

/** Builds one rating; a story sets only the parts it cares about. */
export function rating(
  userId: string,
  values: Partial<Feedback> & { rating: "up" | "down" },
): Feedback {
  const author = PARTICIPANTS.find((participant) => participant.id === userId);

  return {
    id: `rating-${userId}`,
    type: "message",
    messageId: MESSAGE_ID,
    userId,
    userName: author?.name ?? "Unknown",
    own: userId === "1",
    createdAt: "2026-12-01T12:04:00+01:00",
    updatedAt: "2026-12-01T12:04:00+01:00",
    ...values,
  };
}

/** Builds one draft evaluation. */
export function evaluation(
  userId: string,
  values: Partial<Feedback> = {},
): Feedback {
  const author = PARTICIPANTS.find((participant) => participant.id === userId);

  return {
    id: `evaluation-${userId}`,
    type: "draft",
    messageId: DRAFT_ID,
    userId,
    userName: author?.name ?? "Unknown",
    own: userId === "1",
    createdAt: "2026-12-01T12:11:00+01:00",
    updatedAt: "2026-12-01T12:11:00+01:00",
    ...values,
  };
}
