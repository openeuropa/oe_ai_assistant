/**
 * Maps a persisted transcript into assistant-ui seed messages.
 *
 * Used by the drafting runtime's history adapter to rehydrate the thread on
 * mount. Text turns become text parts and tool calls become tool-call parts.
 */

import type { ThreadMessageLike } from "@assistant-ui/react";
import type { SessionMessage } from "@/api/session-messages";

/**
 * Safe-parses a JSON string into a plain object.
 *
 * Returns an empty object when the string is absent, empty, or malformed.
 */
function safeParseArgs(raw: string | undefined): Record<string, unknown> {
  if (!raw) return {};
  try {
    const parsed = JSON.parse(raw) as unknown;
    if (
      typeof parsed === "object" &&
      parsed !== null &&
      !Array.isArray(parsed)
    ) {
      return parsed as Record<string, unknown>;
    }
    return {};
  } catch {
    return {};
  }
}

/**
 * Maps a single transcript entry to an assistant-ui message.
 *
 * Returns null when the entry has no text and no tool calls.
 */
export function toThreadMessage(
  message: SessionMessage,
  index: number,
): ThreadMessageLike | null {
  const parts: Array<Record<string, unknown>> = [];

  if (message.content) {
    parts.push({ type: "text", text: message.content });
  }

  let toolIndex = 0;
  for (const call of message.toolCalls ?? []) {
    const name = call.function?.name;
    if (!name) continue;

    if (name === "drafting_draft_content" || name === "drafting_amend_draft") {
      // Forward the raw result untouched. The tool UI and
      // extractSessionDrafts() both parse it themselves.
      parts.push({
        type: "tool-call",
        toolCallId: `draft-${index}-${toolIndex++}`,
        toolName: name,
        args: {},
        result: call.result ?? {},
      });
    } else {
      // General tool call: forward name, safe-parsed args, and raw result.
      // A call that waits for a decision has no result. Passing `{}` as
      // one would make the card report an outcome the server never
      // recorded, so leave the key off. Key the part by the call id the
      // decision names, rather than by its position.
      const waiting = call.awaitingDecision === true;
      parts.push({
        type: "tool-call",
        toolCallId: call.callId ?? `tool-${index}-${toolIndex++}`,
        toolName: name,
        args: {
          ...safeParseArgs(call.function?.arguments),
          ...(waiting ? { awaitingDecision: true } : {}),
        },
        ...(waiting ? {} : { result: call.result ?? {} }),
      });
    }
  }

  if (parts.length === 0) {
    return null;
  }

  // The parts are valid assistant-ui content; cast past the wide union.
  // The author's display name and user id travel in the custom metadata
  // so avatars and the participants list can attribute the turn; the
  // persisted creation time becomes createdAt so timestamps survive
  // reloads. The id of the stored row travels there too, because the
  // feedback controls address a message by it.
  return {
    role: message.role as "user" | "assistant",
    content: parts,
    ...(message.at ? { createdAt: new Date(message.at) } : {}),
    metadata: {
      custom: {
        messageId: message.id,
        ...(message.userName
          ? { userName: message.userName, userId: message.userId }
          : {}),
      },
    },
  } as unknown as ThreadMessageLike;
}

/**
 * Maps the whole transcript, dropping entries with nothing to show.
 */
export function toThreadMessages(
  messages: SessionMessage[],
): ThreadMessageLike[] {
  return messages
    .map((m, i) => toThreadMessage(m, i))
    .filter((m): m is ThreadMessageLike => m !== null);
}
