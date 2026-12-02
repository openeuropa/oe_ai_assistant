/**
 * Tool call UI components for the drafting plugin.
 *
 * Registers custom renderers for the agent's tool calls so they
 * appear inline in the chat with status indicators, similar to
 * how Claude Code shows tool invocations. Each tool gets a
 * distinct visual treatment with a loading state while running
 * and a result summary when complete.
 */

import type { ToolCallMessagePartProps } from "@assistant-ui/react";
import { makeAssistantToolUI, useAuiState } from "@assistant-ui/react";
import {
  Check,
  FileSearch,
  History,
  Info,
  Loader2,
  PenLine,
  Save,
  Wrench,
  X,
} from "lucide-react";
import { type ReactNode, useMemo } from "react";
import { Button } from "@/components/ui/button";
import { useApprovalDecision } from "../approval-decision";
import type { DraftRunStatus } from "../draft-result";
import { parseDraftResult } from "../draft-result";
import { draftName } from "../draft-version";
import { useFeedbackControls } from "../hooks/use-feedback-controls";
import { readSaveState, type SaveArgs } from "../save-result";
import { useSavedVersions } from "../saved-versions";
import { useSessionDrafts } from "../session-drafts";
import { setDraftingState, useDraftingSlice } from "../store";
import { toolLabel } from "../tool-labels";
import { useWaitingSaves } from "../waiting-saves";
import { DraftCard } from "./draft-card";
import { DraftFeedbackFooter } from "./draft-feedback-footer";
import { EventChip } from "./event-chip";

/** Shared wrapper for tool call cards in the chat. */
export function ToolCallCard({
  icon: Icon,
  label,
  detail,
  status,
  onClick,
  children,
  className = "my-4",
}: {
  icon: typeof PenLine;
  label: string;
  detail?: string;
  status: { type: string };
  /** When set, the card becomes a button that runs this on click. */
  onClick?: () => void;
  /** Extra content under the detail line, such as a link. */
  children?: ReactNode;
  /** Outer spacing, for a card that stands outside the transcript. */
  className?: string;
}) {
  const isRunning = status.type === "running";
  const isError = status.type === "incomplete" || status.type === "error";
  const isDone = status.type === "complete";

  const base = `${className} flex w-full items-start gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-left`;
  const interactive = onClick
    ? " cursor-pointer transition-colors hover:border-gray-300 hover:bg-gray-50"
    : "";

  const body = (
    <>
      {/* Status icon */}
      <div className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center">
        {isRunning && (
          <Loader2 size={16} className="animate-spin text-blue-500" />
        )}
        {isDone && <Check size={16} className="text-green-500" />}
        {isError && <X size={16} className="text-red-500" />}
      </div>

      {/* Content */}
      <div className="min-w-0 flex-1">
        <div className="flex items-center gap-1.5">
          <Icon size={14} className="shrink-0 text-gray-400" />
          <span className="text-sm font-medium text-gray-700">{label}</span>
        </div>
        {detail && <p className="mt-0.5 text-xs text-gray-400">{detail}</p>}
        {children}
      </div>
    </>
  );

  // A clickable card gets button semantics and a hover affordance.
  if (onClick) {
    return (
      <button type="button" className={base + interactive} onClick={onClick}>
        {body}
      </button>
    );
  }
  return <div className={base}>{body}</div>;
}

/**
 * The footer of a saved draft, with the preview link and the evaluation.
 *
 * The evaluation is stored against the message this call was made in, so
 * the id comes from the message metadata rather than from the call.
 */
function SavedDraftFooter({
  previewUrl,
  toolCallId,
}: {
  previewUrl: string;
  toolCallId: string;
}) {
  // An evaluation is addressed by the call it is about, which the card
  // holds from the moment the call is made. The row the site wrote for
  // the call has no name the browser knows before the next load.
  const controls = useFeedbackControls(toolCallId, "draft");

  return (
    <DraftFeedbackFooter
      entries={controls.entries}
      colorOf={controls.colorOf}
      previewUrl={previewUrl}
      onSubmit={controls.onSubmitEvaluation}
      isDisabled={toolCallId === ""}
      isSaving={controls.isSaving}
      error={controls.error}
    />
  );
}

/**
 * What a run's own status means to the tool call card.
 *
 * assistant-ui settles the call as complete whatever the run reported: a
 * failure travels inside the result rather than as a tool error. So the card
 * reads the status of the run instead of the status of the call.
 */
const TOOL_STATUS = {
  running: "running",
  drafted: "complete",
  failed: "incomplete",
} as const satisfies Record<DraftRunStatus, string>;

/**
 * Builds the card renderer for one of the tools that write a draft.
 *
 * Both tools store the same record shape and draw the same DraftCard, so
 * one renderer is registered under each tool's own name.
 */
function makeDraftToolUI(
  toolName: "drafting_draft_content" | "drafting_amend_draft",
) {
  return makeAssistantToolUI<Record<string, never>, Record<string, unknown>>({
    toolName,
    render: DraftToolRender,
  });
}

/** Renders the drafting_draft_content and drafting_amend_draft results. */
function DraftToolRender({
  result,
  status,
  toolCallId,
  toolName,
}: ToolCallMessagePartProps<Record<string, never>, Record<string, unknown>>) {
  // Saved state and creation time come from the thread index, so the
  // card stays in step with the preview header and the rail.
  const sessionDrafts = useSessionDrafts();
  const savedVersions = useSavedVersions();
  // The run streams its progress under the id of the call that asked for
  // the draft. A reload reports no run, and the result then carries the
  // record the backend joins onto it.
  const run = useDraftingSlice().runs[toolCallId];
  const parsed = parseDraftResult(result);

  const version = run?.version ?? parsed.version;
  const runStatus = run?.status ?? parsed.status;
  const groups = run?.groups ?? parsed.groups;
  const context = run?.context ?? parsed.context;
  const error = run?.error ?? (parsed.error === "" ? undefined : parsed.error);

  // The fields never travel with the call's own result, so they come from
  // the drafts index, which merges the live stream with the thread.
  const draft =
    version === null
      ? undefined
      : sessionDrafts.find((entry) => entry.version === version);

  const card = (
    <ToolCallCard
      icon={PenLine}
      label={toolLabel(toolName)}
      // A run with no version draws no draft card, and the card is where
      // a failure names its reason. The editor would read a failed call
      // and no reason for it. So the detail line carries the error.
      detail={version === null ? error : undefined}
      // A failed run still answers its call, so the call itself reads as
      // complete. A card that took the status of the call would show the
      // editor a draft that landed. So the status comes from the run, and
      // only a call with no run of its own keeps its status.
      status={
        version === null && runStatus !== "failed"
          ? status
          : { type: TOOL_STATUS[runStatus] }
      }
    />
  );

  // Until the run names its version there is nothing to draw a card from,
  // so the call shows as the plain tool card it is.
  if (version === null) {
    return card;
  }

  return (
    <>
      {card}
      <DraftCard
        version={version}
        context={context}
        groups={groups}
        status={runStatus}
        error={error}
        isSaved={savedVersions.has(version)}
        createdAt={draft?.createdAt ?? null}
        onOpen={() =>
          // Show this draft in the pane, expanding it if collapsed.
          setDraftingState({
            draftedFields: draft?.fields ?? {},
            activeDraftVersion: version,
            isArtifactCollapsed: false,
          })
        }
      />
    </>
  );
}

/** UI for the drafting_draft_content tool call. */
export const DraftContentToolUI = makeDraftToolUI("drafting_draft_content");

/** UI for the drafting_amend_draft tool call. */
export const AmendDraftToolUI = makeDraftToolUI("drafting_amend_draft");

/** UI for the drafting_save_draft tool call. */
export const SaveDraftToolUI = makeAssistantToolUI<SaveArgs, unknown>({
  toolName: "drafting_save_draft",
  render: ({ args, result, status, toolName, toolCallId }) => {
    const label = toolLabel(toolName);
    const decide = useApprovalDecision();
    const waiting = useWaitingSaves();
    // A decision runs as a turn of its own, and a second one started while
    // it streams would abort it.
    const isRunning = useAuiState((s) => s.thread.isRunning);
    const saved = readSaveState(args, result, status.type === "running");

    if (saved.status === "running") {
      return <ToolCallCard icon={Save} label={label} status={status} />;
    }

    if (saved.status === "waiting") {
      // The decision turn previews the call again before answering it, so
      // the part that asked keeps no result of its own. Reading the whole
      // thread is what retires this card once any part answers the call.
      if (!waiting.some((save) => save.callId === toolCallId)) {
        return null;
      }

      return (
        <ToolCallCard
          icon={Save}
          label={label}
          detail={`Save ${draftName(saved.version)} as a new unpublished revision?`}
          status={{ type: "requires-action" }}
        >
          <div className="mt-2 flex gap-2">
            <Button
              size="sm"
              className="cursor-pointer"
              disabled={isRunning}
              onClick={() => decide(toolCallId, "approve")}
            >
              Save
            </Button>
            <Button
              size="sm"
              variant="outline"
              className="cursor-pointer"
              disabled={isRunning}
              onClick={() => decide(toolCallId, "reject")}
            >
              Cancel
            </Button>
          </div>
        </ToolCallCard>
      );
    }

    if (saved.status === "saved") {
      return (
        <ToolCallCard
          icon={Save}
          label={label}
          detail={`Saved ${draftName(saved.version)} as an unpublished revision`}
          status={{ type: "complete" }}
        >
          <SavedDraftFooter
            previewUrl={saved.previewUrl}
            toolCallId={toolCallId}
          />
        </ToolCallCard>
      );
    }
    return (
      <ToolCallCard
        icon={Save}
        label={label}
        detail={
          saved.status === "not_saved"
            ? `Not saved: ${saved.error}`
            : "Cancelled"
        }
        status={{ type: "incomplete" }}
      />
    );
  },
});

/**
 * UI for the editorial_event tool call.
 *
 * DraftingChat splices one of these into the live thread when a draft
 * save lands or fails. This renderer converts the tool-call part into a
 * compact, centered EventChip.
 */
export const EditorialEventToolUI = makeAssistantToolUI<
  { eventType: string; summary: string; at?: string },
  unknown
>({
  toolName: "editorial_event",
  render: ({ args }) => (
    <EventChip eventType={args.eventType} summary={args.summary} at={args.at} />
  ),
});

/** Parses a JSON string, or returns undefined when it is not valid JSON. */
function safeJsonParse(raw: string): unknown {
  try {
    return JSON.parse(raw);
  } catch {
    return undefined;
  }
}

/**
 * Decodes a tool's JSON result into a plain object, whatever shape it
 * arrives in.
 *
 * A live call carries the JSON string the tool returned verbatim; a
 * rehydrated one, after a page reload, carries the same payload already
 * decoded into a plain object. Both shapes are accepted here.
 */
function parseToolResult(result: unknown): Record<string, unknown> | undefined {
  const parsed = typeof result === "string" ? safeJsonParse(result) : result;
  if (typeof parsed !== "object" || parsed === null || Array.isArray(parsed)) {
    return undefined;
  }
  return parsed as Record<string, unknown>;
}

/**
 * Whether a tool's result signals failure.
 *
 * assistant-ui always settles the call as complete, so the card has to look
 * inside the result itself. A result can carry a failure three ways: our own
 * tools report it in-band as `{error: "..."}`; an input validation failure
 * that never reaches the tool arrives live as plain, non-JSON error text,
 * and after a reload as the decoded `{is_error: true, blocks: [...]}`
 * shape.
 */
function resultIsError(
  result: unknown,
  parsed: Record<string, unknown> | undefined,
): boolean {
  if (parsed !== undefined) {
    return (
      parsed.is_error === true ||
      (typeof parsed.error === "string" && parsed.error !== "")
    );
  }
  // Our own tools only ever succeed with a JSON object string, so a result
  // that is a non-empty string but did not parse as one is Neuron's own
  // validation failure text.
  return typeof result === "string" && result !== "";
}

/** Reads the document's title off its parsed result. */
function titleOf(
  parsed: Record<string, unknown> | undefined,
): string | undefined {
  const title = parsed?.title;
  return typeof title === "string" && title !== "" ? title : undefined;
}

/**
 * Builds a tool UI for a tool whose card needs nothing beyond the shared
 * icon/label/status shape, optionally with a detail line read off the
 * result.
 *
 * The result is parsed once per result value (memoised, not per render), and
 * an in-band error in the result downgrades the card to the error status
 * even though the call itself settled as complete.
 */
function makeSimpleToolUI<TArgs, TResult>(
  toolName: string,
  icon: typeof PenLine,
  detail?: (parsed: Record<string, unknown> | undefined) => string | undefined,
) {
  return makeAssistantToolUI<TArgs, TResult>({
    toolName,
    render: ({ result, status }) => {
      const parsed = useMemo(() => parseToolResult(result), [result]);
      return (
        <ToolCallCard
          icon={icon}
          label={toolLabel(toolName)}
          detail={detail?.(parsed)}
          status={
            resultIsError(result, parsed) ? { type: "incomplete" } : status
          }
        />
      );
    },
  });
}

/** UI for the context_get_editorial_context tool call. */
export const GetEditorialContextToolUI = makeSimpleToolUI<
  Record<string, never>,
  unknown
>("context_get_editorial_context", Info);

/** UI for the context_read_document tool call. */
export const ReadDocumentToolUI = makeSimpleToolUI<
  { document?: string },
  unknown
>("context_read_document", FileSearch, titleOf);

/** UI for the context_get_session_activity tool call. */
export const GetSessionActivityToolUI = makeSimpleToolUI<
  { question: string },
  unknown
>("context_get_session_activity", History);

/**
 * Fallback renderer for any tool call not registered with makeAssistantToolUI.
 *
 * Receives ToolCallMessagePartProps from assistant-ui (toolName, args, result,
 * argsText, status, addResult, resume, type, toolCallId). Renders a generic
 * ToolCallCard with a Wrench icon and the label the host declares for it.
 */
export function ToolFallbackCard({
  toolName,
  status,
}: ToolCallMessagePartProps) {
  // The props name the tool and carry no label, so a card built from the
  // name alone would show the editor drafting_get_history. The host
  // declares a label for every tool, and this card reads it.
  return (
    <ToolCallCard icon={Wrench} label={toolLabel(toolName)} status={status} />
  );
}
