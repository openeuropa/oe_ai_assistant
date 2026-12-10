/**
 * Chat thread component for the drafting plugin.
 *
 * Composes assistant-ui primitives into a chat interface with
 * a welcome message, message list, file attachments, and a
 * composer input. Powered by the AG-UI runtime for streaming
 * responses and tool call visualization.
 */

import {
  ActionBarPrimitive,
  AttachmentPrimitive,
  ComposerPrimitive,
  MessagePrimitive,
  type ThreadMessage,
  ThreadPrimitive,
  useAuiState,
} from "@assistant-ui/react";

import DOMPurify from "dompurify";
import { Streamdown } from "streamdown";
import { useWaitingSaves } from "../waiting-saves";
import "streamdown/styles.css";
import {
  AlertCircle,
  Check,
  Copy,
  FileText,
  PenLine,
  SendHorizontal,
  Square,
  X,
} from "lucide-react";
import { useEffect, useMemo, useRef } from "react";
import type { PaneTabItem } from "@/components/ui/pane-tabs";
import { avatarColorClass, UserAvatar } from "@/components/ui/user-avatar";
import { getConfig } from "@/config";
import { useAppStore } from "@/store";
import { useFeedbackControls } from "../hooks/use-feedback-controls";
import { resolveMessageAuthor } from "../participants";
import { ContextButtons } from "./context-buttons";
import { MessageRating } from "./message-rating";
import { ToolFallbackCard } from "./tool-uis";

/** Welcome message shown when the chat is empty. */
function WelcomeMessage() {
  return (
    <ThreadPrimitive.Empty>
      <div className="flex flex-col items-center gap-4 px-6 py-12 text-center">
        <div className="flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-blue-600">
          <PenLine size={24} />
        </div>
        <div className="space-y-2">
          <h2 className="text-base font-semibold text-gray-900">
            Content Drafting Assistant
          </h2>
          <p className="max-w-sm text-sm text-gray-500">
            Describe the content you want to create and I will generate a
            structured draft based on the content type fields. You can then
            review, reject, and regenerate individual fields.
          </p>
        </div>
        <div className="flex flex-wrap justify-center gap-2 pt-2">
          <SuggestionChip text="Draft a news article about the EU AI Act" />
          <SuggestionChip text="Write a press release about a new policy" />
        </div>
      </div>
    </ThreadPrimitive.Empty>
  );
}

/** Clickable suggestion chip shown in the welcome screen. */
function SuggestionChip({ text }: { text: string }) {
  return (
    <ThreadPrimitive.Suggestion prompt={text} method="replace" autoSend>
      <span className="cursor-pointer rounded-full border border-gray-200 bg-white px-3 py-1.5 text-xs text-gray-600 transition-colors hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700">
        {text}
      </span>
    </ThreadPrimitive.Suggestion>
  );
}

/** Attachment badge for a sent user message. */
function UserMessageAttachment() {
  return (
    <div className="flex items-center gap-1.5 rounded-md border border-blue-400 bg-blue-500 px-2 py-2">
      <FileText size={14} className="shrink-0 text-blue-200" />
      <span className="text-xs text-white">
        <AttachmentPrimitive.Name />
      </span>
    </div>
  );
}

/** Renders a single user message bubble with attachments and avatar. */
function UserMessage() {
  // The author travels in the message metadata for shared sessions;
  // the current user's own turns fall back to the config.
  const custom = useAuiState(
    (s) => s.message.metadata?.custom as Record<string, unknown> | undefined,
  );
  const config = getConfig();
  const author = resolveMessageAuthor(
    { role: "user", metadata: { custom } },
    { id: config.userId, name: config.userName },
  );
  const name = author?.name ?? config.userName;
  // The author's color follows their position in the participants list.
  const participants = useAppStore((s) => s.sessionParticipants);
  const colorClass = avatarColorClass(
    participants.findIndex((p) => p.id === author?.id),
  );

  return (
    <MessagePrimitive.Root className="group/message mb-4 flex flex-col items-end gap-1">
      {/* Attachments shown above the message text */}
      <MessagePrimitive.Attachments
        components={{ Attachment: UserMessageAttachment }}
      />
      <div className="flex max-w-[80%] items-start justify-end gap-2">
        {/* The sharp top-right corner points at the avatar like a comic
            speech bubble tail; the bubble shares the author's color. */}
        <div
          className={`min-w-0 rounded-lg rounded-tr-none px-4 py-2 text-white ${colorClass}`}
        >
          <MessagePrimitive.Content
            components={{
              Text: ({ text }) => <p className="text-base">{text}</p>,
            }}
          />
        </div>
        <UserAvatar name={name} colorClass={colorClass} />
      </div>
      {/* Copy and timestamp, aligned with the bubble's right edge. */}
      <MessageFooter className="justify-end pr-12" />
    </MessagePrimitive.Root>
  );
}

/** Shows an error message when the assistant run fails. */
function MessageError() {
  const status = useAuiState((s) => s.message?.status);
  if (!status || status.type !== "incomplete" || status.reason !== "error") {
    return null;
  }
  // The runtime stores whatever failed. A string arrives only when the
  // stream reported the error. A transport failure leaves an Error, and a
  // rejected request leaves the response body. React throws on an object
  // child, so only a string reaches the markup.
  const error = (status as Record<string, unknown>).error;
  const errorText =
    typeof error === "string"
      ? error
      : error instanceof Error
        ? error.message
        : undefined;
  return (
    <div className="mt-2 flex items-start gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2">
      <AlertCircle size={16} className="mt-0.5 shrink-0 text-red-500" />
      <p className="text-sm text-red-700">
        {errorText || "An error occurred while processing your request."}
      </p>
    </div>
  );
}

/** How long the copy-failed flag stays on the button before it clears. */
const COPY_FAILED_FLAG_MS = 2000;

/**
 * Renders streamed assistant text with Streamdown for incremental
 * markdown rendering.
 *
 * Downloads stay off: this is never real source code worth saving as a
 * file. Streamdown's own copy button swallows clipboard failures
 * silently, so the click listener below flags them instead.
 */
function AssistantText({
  text,
  status,
}: {
  text: string;
  status: { type: string };
}) {
  const containerRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const container = containerRef.current;
    if (!container) {
      return;
    }

    const clearTimers = new WeakMap<HTMLElement, number>();
    // Only set on the first failure of a run, so a retry within the flag
    // window restores Streamdown's own title rather than the failure text.
    const originalTitles = new WeakMap<HTMLElement, string>();

    const onClick = (event: MouseEvent) => {
      const button = (event.target as HTMLElement).closest(
        '[data-streamdown="code-block-copy-button"]',
      );
      if (!(button instanceof HTMLElement) || !navigator.clipboard) {
        return;
      }
      const codeBody = button
        .closest('[data-streamdown="code-block"]')
        ?.querySelector('[data-streamdown="code-block-body"]');
      // innerText, not textContent: each line renders as its own block-level
      // span, and textContent ignores that layout, running every line
      // together with no separator.
      const code = codeBody instanceof HTMLElement ? codeBody.innerText : "";
      if (!code) {
        return;
      }
      navigator.clipboard.writeText(code).catch(() => {
        const pending = clearTimers.get(button);
        if (pending !== undefined) {
          window.clearTimeout(pending);
        } else {
          originalTitles.set(button, button.title);
        }
        button.classList.add("streamdown-copy-failed");
        button.title = "Copy failed: the browser refused clipboard access.";
        clearTimers.set(
          button,
          window.setTimeout(() => {
            button.classList.remove("streamdown-copy-failed");
            // React won't restore a prop value it thinks is unchanged, so
            // the button's accessible name is put back by hand.
            const original = originalTitles.get(button);
            if (original !== undefined) {
              button.title = original;
            }
            originalTitles.delete(button);
            clearTimers.delete(button);
          }, COPY_FAILED_FLAG_MS),
        );
      });
    };

    container.addEventListener("click", onClick, true);
    return () => container.removeEventListener("click", onClick, true);
  }, []);

  return (
    <div
      ref={containerRef}
      className="chat-markdown text-base prose max-w-none"
    >
      <Streamdown
        isAnimating={status.type === "running"}
        controls={{ code: { copy: true, download: false } }}
      >
        {text}
      </Streamdown>
    </div>
  );
}

/**
 * Typing indicator with three bouncing dots, shown in place of the
 * assistant message while the assistant is processing but has not
 * yet started streaming content. Once the first content part
 * arrives, the indicator is replaced by the message text. The wave
 * motion comes from the typing-dot class in index.css, which staggers
 * each dot by its position. Exported for Storybook.
 */
export function TypingIndicator() {
  return (
    <div className="flex items-center gap-1.5 py-2">
      {[0, 1, 2].map((i) => (
        <span
          key={i}
          className="typing-dot inline-block h-2 w-2 rounded-full bg-gray-400"
        />
      ))}
    </div>
  );
}

/**
 * Formats a message timestamp as a compact local date with 24h time.
 */
function formatMessageTime(createdAt: Date): string {
  return createdAt.toLocaleString(undefined, {
    day: "numeric",
    month: "short",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  });
}

/**
 * The id the stream opened the last part of a message with.
 *
 * A turn can write several messages, and the protocol opens each one
 * with its own id. The runtime keeps them as the steps of the message it
 * renders, so the last step is the one the text belongs to.
 */
function lastStepMessageId(message: ThreadMessage): string | undefined {
  if (message.role !== "assistant") {
    return undefined;
  }

  const steps = message.metadata.steps;

  return steps[steps.length - 1]?.messageId;
}

/**
 * Action row under a message: the copy-to-clipboard control (provided
 * by assistant-ui's action bar) and the message timestamp. The row is
 * always rendered so its height is reserved, but it is only visible
 * while the related message is hovered or a control inside it holds
 * keyboard focus (no vertical flickering, no invisible tab stop).
 * Hidden entirely while the message is still streaming.
 *
 * An assistant reply also carries the rating controls. A turn that calls
 * a tool draws its card in the same message, and the rating still answers
 * the words: the id it saves against is the one the stream opened the text
 * with, which is the row the site stored those words as. A rating somebody
 * already gave should be readable without hovering the message, so the row
 * stays visible as soon as a message has one.
 */
function MessageFooter({
  className = "",
  withRating = false,
}: {
  className?: string;
  withRating?: boolean;
}) {
  const isCopied = useAuiState((s) => s.message.isCopied);
  const createdAt = useAuiState((s) => s.message.createdAt);
  const custom = useAuiState(
    (s) => s.message.metadata?.custom as Record<string, unknown> | undefined,
  );
  // A reply loaded with the transcript holds its id in the metadata. One
  // that streamed on this page holds the id the stream opened it with,
  // which the runtime keeps as the message id of its last step. Both are
  // the id the site stored the row under.
  const streamedId = useAuiState((s) => lastStepMessageId(s.message));
  const messageId =
    typeof custom?.messageId === "string" ? custom.messageId : streamedId;
  const controls = useFeedbackControls(messageId, "message");
  const isRated = withRating && controls.entries.length > 0;

  return (
    <ActionBarPrimitive.Root
      hideWhenRunning
      className={`mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-400 transition-opacity duration-150 focus-within:opacity-100 group-hover/message:opacity-100 ${
        isRated ? "opacity-100" : "opacity-0"
      } ${className}`}
    >
      <ActionBarPrimitive.Copy
        aria-label="Copy message"
        className="flex cursor-pointer items-center rounded-md p-1 hover:bg-gray-200 hover:text-gray-600"
      >
        {isCopied ? <Check size={14} /> : <Copy size={14} />}
      </ActionBarPrimitive.Copy>
      <span>{formatMessageTime(createdAt)}</span>

      {withRating && (
        <>
          <span aria-hidden="true" className="h-3.5 w-px bg-gray-200" />
          <MessageRating
            entries={controls.entries}
            currentUserId={getConfig().userId}
            currentUserName={getConfig().userName}
            colorOf={controls.colorOf}
            onSave={controls.onSaveRating}
            onRemove={controls.onRemove}
            isDisabled={messageId === undefined}
            isSaving={controls.isSaving}
            error={controls.error}
          />
        </>
      )}
    </ActionBarPrimitive.Root>
  );
}

/**
 * Renders a single assistant message, or the typing indicator
 * when the message has no content yet and its run is still going
 * (waiting for the LLM to start streaming), so the user sees
 * pulsating dots until real content arrives.
 *
 * Assistant responses sit directly on the chat surface with no
 * bubble; only user messages keep one. Event-only messages (all
 * parts are editorial_event tool-calls) render with a tighter
 * bottom margin so consecutive chips stay grouped.
 */
function AssistantMessage() {
  const content = useAuiState((s) => s.message?.content ?? []);
  const hasContent = content.length > 0;
  const status = useAuiState((s) => s.message?.status);

  // Detect event-only messages: all parts are editorial_event tool-calls.
  // These are injected by the history adapter and carry no text parts.
  const isEventOnly =
    hasContent &&
    content.every(
      (part) =>
        part.type === "tool-call" &&
        (part as { toolName?: string }).toolName === "editorial_event",
    );

  // The copy/timestamp footer only makes sense under textual replies;
  // tool-call-only messages (draft cards, saves) render without it.
  const hasText = content.some(
    (part) =>
      part.type === "text" &&
      ((part as { text?: string }).text ?? "").trim().length > 0,
  );

  // Show pulsating dots while the run is still waiting for the first
  // content part (text or tool call). A message that finished without any
  // content, such as the turn that ends at a save waiting for approval,
  // renders nothing, or its error when the run failed.
  if (!hasContent) {
    if (status?.type === "running") {
      return (
        <MessagePrimitive.Root className="mb-4">
          <TypingIndicator />
        </MessagePrimitive.Root>
      );
    }
    if (status?.type === "incomplete" && status.reason === "error") {
      return (
        <MessagePrimitive.Root className="mb-4">
          <MessageError />
        </MessagePrimitive.Root>
      );
    }
    return null;
  }

  // Event-only messages render chips without the bubble wrapper so they
  // stay centered and visually distinct from conversational turns.
  if (isEventOnly) {
    return (
      <MessagePrimitive.Root className="mb-2">
        <MessagePrimitive.Content
          components={{
            Text: AssistantText,
            tools: { Fallback: ToolFallbackCard },
          }}
        />
      </MessagePrimitive.Root>
    );
  }

  return (
    <MessagePrimitive.Root
      className="group/message mb-4"
      data-testid="assistant-message"
    >
      {/* Assistant responses render directly on the chat surface with no
          bubble; only user messages keep one. */}
      <div className="text-gray-900">
        <MessagePrimitive.Content
          components={{
            Text: AssistantText,
            tools: { Fallback: ToolFallbackCard },
          }}
        />
      </div>
      <MessageError />
      {hasText && <MessageFooter withRating />}
    </MessagePrimitive.Root>
  );
}

/** A pending attachment in the composer, with a remove button. */
function ComposerAttachment() {
  return (
    <div className="flex items-center gap-1.5 rounded-md border border-gray-200 bg-gray-50 px-2 py-2">
      <FileText size={14} className="shrink-0 text-gray-400" />
      <span className="text-xs text-gray-600">
        <AttachmentPrimitive.Name />
      </span>
      <AttachmentPrimitive.Remove>
        <span className="flex cursor-pointer items-center text-gray-400 hover:text-gray-600">
          <X size={12} />
        </span>
      </AttachmentPrimitive.Remove>
    </div>
  );
}

/**
 * Chat composer arranged like the Claude web interface: a rounded box
 * with the text input on top and a bottom row holding the editorial
 * context pill buttons on the left and the send button on the right.
 *
 * Keep the next message editable while a reply runs or a save waits, but
 * block sending until the current turn and its save decision are settled.
 */
function Composer({
  tabs,
  defaultActiveTabId,
  isLocked = false,
}: {
  tabs: PaneTabItem[];
  defaultActiveTabId?: string;
  /** A save waits for a decision, which is the editor's only move. */
  isLocked?: boolean;
}) {
  const isRunning = useAuiState((s) => s.thread.isRunning);
  const isExecutingTool = useAuiState((s) =>
    s.thread.messages.some(
      (message) =>
        message.role === "assistant" &&
        message.status?.type === "running" &&
        message.content.some(
          (part) => part.type === "tool-call" && part.result === undefined,
        ),
    ),
  );
  return (
    <ComposerPrimitive.Root className="p-4 pt-2">
      <div className="rounded-xl border border-gray-300 bg-white shadow-sm focus-within:border-blue-500">
        {/* Pending attachments row (populated by the documents panel). */}
        <div className="flex flex-wrap gap-1 empty:hidden [&:not(:empty)]:px-3 [&:not(:empty)]:pt-3">
          <ComposerPrimitive.Attachments
            components={{ Attachment: ComposerAttachment }}
          />
        </div>

        {/* Text input on top, sized like the conversation messages. */}
        <ComposerPrimitive.Input
          placeholder={
            isLocked
              ? "Answer the save request above to continue"
              : "Describe the content you want to draft..."
          }
          submitMode={isLocked || isRunning ? "none" : "enter"}
          cancelOnEscape={!isExecutingTool && !isLocked}
          className="w-full resize-none border-0 bg-transparent px-3 pt-3 text-base focus:outline-none disabled:cursor-not-allowed disabled:text-gray-400"
          autoFocus
        />

        {/* Bottom row: context pills left, send right. */}
        <div className="flex items-end justify-between gap-2 p-2 pl-3">
          <ContextButtons
            tabs={tabs}
            defaultActiveTabId={defaultActiveTabId}
            disabled={isLocked}
          />
          {/* One action slot: a reply in flight turns the send control
              into the stop control. A tool call cannot be interrupted,
              so that case keeps send, disabled. */}
          {isRunning && !isExecutingTool ? (
            <ComposerPrimitive.Cancel
              aria-label="Stop response"
              className="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg bg-blue-600 text-white hover:bg-blue-700"
            >
              <Square size={14} fill="currentColor" />
            </ComposerPrimitive.Cancel>
          ) : (
            <ComposerPrimitive.Send
              aria-label="Send message"
              disabled={isLocked || isRunning}
              className="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
              <SendHorizontal size={16} />
            </ComposerPrimitive.Send>
          )}
        </div>
      </div>
    </ComposerPrimitive.Root>
  );
}

interface DraftingThreadProps {
  /** Context panels shown as pill buttons inside the composer. */
  tabs?: PaneTabItem[];
  /** Opens a panel modal by id on mount (Storybook/previews). */
  defaultActiveTabId?: string;
}

// Opens notice links in a new tab so editors don't leave the session. Separate
// instance so the hook doesn't affect other DOMPurify callers.
const noticePurifier = DOMPurify();
noticePurifier.addHook("afterSanitizeAttributes", (node) => {
  if (node instanceof HTMLAnchorElement) {
    node.setAttribute("target", "_blank");
    node.relList.add("noopener");
  }
});

/**
 * Sanitizes the host-provided transparency notice and hardens its links.
 *
 * Drupal already limits the notice to its allowed tags; DOMPurify's defaults
 * only strip script vectors, because this value is rendered with innerHTML.
 */
function sanitizeTransparencyNotice(value: string): string {
  return noticePurifier.sanitize(value);
}

/**
 * Full chat thread with welcome, messages, and composer. The scroll
 * container spans the whole chat area so the scrollbar sits at its
 * outer edge, while the messages and the composer are centered with a
 * comfortable reading width.
 */
export function DraftingThread({
  tabs = [],
  defaultActiveTabId,
}: DraftingThreadProps) {
  // Host-controlled disclaimer under the composer; hidden when empty.
  const disclaimer = getConfig().disclaimer.trim();
  const safeDisclaimer = useMemo(
    () => sanitizeTransparencyNotice(disclaimer),
    [disclaimer],
  );

  const isWaitingForDecision = useWaitingSaves().length > 0;

  return (
    <ThreadPrimitive.Root className="flex min-h-0 flex-1 flex-col">
      <ThreadPrimitive.Viewport className="flex-1 overflow-y-auto">
        <div className="mx-auto w-full max-w-3xl p-4">
          <WelcomeMessage />
          <ThreadPrimitive.Messages
            components={{
              UserMessage,
              AssistantMessage,
            }}
          />
        </div>
      </ThreadPrimitive.Viewport>
      <div className="mx-auto w-full max-w-3xl">
        <Composer
          tabs={tabs}
          defaultActiveTabId={defaultActiveTabId}
          isLocked={isWaitingForDecision}
        />
        {safeDisclaimer !== "" && (
          <p
            className="pb-2 text-center text-xs text-gray-400 [&_a]:cursor-pointer [&_a]:underline"
            dangerouslySetInnerHTML={{ __html: safeDisclaimer }}
          />
        )}
      </div>
    </ThreadPrimitive.Root>
  );
}
