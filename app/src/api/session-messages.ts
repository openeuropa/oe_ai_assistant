/**
 * Session conversation transcript API.
 *
 * `get-messages` is a generic action provided by the base plugin: it returns
 * the persisted transcript for an editorial session, independent of any
 * specific plugin. It is dispatched through a plugin id (the caller passes the
 * plugin that hosts the conversation), but the data and naming are
 * session-scoped.
 */

import { getConfig } from "@/config";
import { apiFetch } from "./csrf-token";
import type { components } from "./schema";

/** A tool call stored on a transcript message (OpenAI render shape). */
export interface SessionToolCall {
  id?: string;
  type?: string;
  /** The id the editor's decision names, sent only for a waiting call. */
  callId?: string;
  function?: { name?: string; arguments?: string };
  /** Structured tool output (e.g. drafted field values). */
  result?: Record<string, unknown>;
  /** The call waits for the editor's decision and carries no result. */
  awaitingDecision?: boolean;
}

/** A single user-visible transcript entry from get-messages. */
export interface SessionMessage {
  /**
   * UUID of the stored row, which feedback is saved against. The drafting
   * plugin sets it on every item; a plugin that collects no feedback uses
   * the base implementation, which sets none.
   */
  id?: string;
  role: string;
  /** Message text; present on user and assistant items only. */
  content?: string;
  /** Display name of the author (user items in shared sessions). */
  userName?: string;
  /** CMS user id of the author (user items in shared sessions). */
  userId?: string;
  toolCalls?: SessionToolCall[];
  /** RFC 3339 creation timestamp of the entry. */
  at?: string;
  /** The feedback on this message the current user may see. */
  feedback?: components["schemas"]["DraftingFeedback"][];
}

/**
 * Loads the persisted transcript for the current session.
 *
 * @param pluginId The plugin the request is dispatched through (get-messages
 *   is available on any plugin; the transcript is scoped to the session).
 */
export async function getSessionMessages(
  pluginId: string,
): Promise<SessionMessage[]> {
  const response = await apiFetch(
    `${getConfig().apiBaseUrl}/plugins/${pluginId}/get-messages`,
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ sessionId: getConfig().sessionId }),
    },
  );
  if (!response.ok) {
    throw new Error(`get-messages error: ${response.status}`);
  }
  const data = (await response.json()) as { messages: SessionMessage[] };
  return data.messages;
}
