/**
 * Zustand store slice for the drafting plugin.
 *
 * Tracks the progress of the drafting runs and the raw drafted field values
 * from the AI agent. The conversation itself is persisted server
 * side against the editorial session, so nothing here is persisted.
 */

import type { SessionMessage } from "@/api/session-messages";
import type { PluginSliceConfig } from "@/store/plugin-slice-config";
import {
  getPluginState,
  setPluginState,
  usePluginSlice,
} from "@/store/plugin-store";
import type {
  DraftContext,
  DraftGroupProgress,
  DraftRunStatus,
  ParsedDraftResult,
} from "./draft-result";
import type { Feedback } from "./feedback";

const PLUGIN_ID = "drafting";

/**
 * What one drafting run reported about itself.
 *
 * The run streams its progress, so this is the only place the card can read
 * it from: the tool call settles with a bare name and version, and the stored
 * record reaches the browser on the next reload.
 */
export interface DraftRunProgress {
  /** Null for an amendment that failed before it wrote a version. */
  version: string | null;
  status: DraftRunStatus;
  groups: DraftGroupProgress[];
  /** What the editor set up, as the run read it when it started. */
  context: DraftContext | null;
  /** The error of a run that failed outside any group. */
  error?: string;
}

/**
 * A draft the run reported while it streamed.
 *
 * The time comes with it because the browser cannot work it out: a reload
 * reads the time off the row the site stamped, and a clock reading taken here
 * would disagree with that.
 */
export interface LiveDraft extends ParsedDraftResult {
  /** RFC 3339 time the site stored the draft; null when none was reported. */
  createdAt: string | null;
}

export interface DraftingSliceState {
  /**
   * The runs seen in this session, keyed by the id of the tool call that
   * asked for the draft (transient). A turn renders its own card from the
   * entry under its own call id, so an earlier turn keeps the run it
   * reported.
   */
  runs: Record<string, DraftRunProgress>;
  /**
   * The calls the run in flight settles, which is what the progress events
   * of that run update. Empty between turns.
   */
  activeCallIds: string[];
  /** Raw drafted field values keyed by field machine name. */
  draftedFields: Record<string, unknown>;
  /**
   * Drafts reported live through the data-drafted-fields channel event,
   * keyed by version (transient). The tool-call part's own result never
   * carries the fields, so this is the only way the rail/save flow sees a
   * draft produced in the current session before a reload rehydrates the
   * thread with the join getMessages() performs server side.
   */
  liveDrafts: Record<string, LiveDraft>;
  /** Confirmed selection per composer panel, keyed by panel id. */
  selections: Record<string, string>;
  /** Whether the artifact pane is collapsed to a slim rail (transient). */
  isArtifactCollapsed: boolean;
  /** Version of the draft currently shown in the pane; null for none. */
  activeDraftVersion: string | null;
  /**
   * The feedback of the session, keyed by the id its kind is addressed
   * by: a rating by the id of its message, an evaluation by the save
   * call it is about. The thread holds both for a reply that streamed on
   * this page as much as for one it loaded.
   *
   * The thread is seeded once and never rebuilt, so seedFeedback() puts
   * the feedback of a loaded transcript here, and every later write lands
   * here too.
   */
  feedback: Record<string, Feedback[]>;
}

export const draftingSliceConfig: PluginSliceConfig<DraftingSliceState> = {
  initialState: {
    runs: {},
    activeCallIds: [],
    draftedFields: {},
    liveDrafts: {},
    selections: {},
    isArtifactCollapsed: false,
    activeDraftVersion: null,
    feedback: {},
  },
  // Nothing is persisted client side. Confirmed selections are rehydrated
  // from the backend on mount, and the conversation lives server side.
  partialize: () => ({}) as Partial<DraftingSliceState>,
};

/** Typed read hook for React components. */
export function useDraftingSlice(): DraftingSliceState {
  const state = usePluginSlice<DraftingSliceState>(PLUGIN_ID);
  return state ?? draftingSliceConfig.initialState;
}

/** Typed getter for async callbacks outside React. */
export function getDraftingState(): DraftingSliceState {
  return (
    getPluginState<DraftingSliceState>(PLUGIN_ID) ??
    draftingSliceConfig.initialState
  );
}

/** Typed setter for mutations. */
export function setDraftingState(partial: Partial<DraftingSliceState>): void {
  setPluginState(PLUGIN_ID, partial as Record<string, unknown>);
}

/** Reads the feedback filed under one target id. */
export function useMessageFeedback(target: string | undefined): Feedback[] {
  const feedback = useDraftingSlice().feedback;

  return target === undefined ? [] : (feedback[target] ?? []);
}

/** Replaces the feedback filed under one target id. */
export function setMessageFeedback(target: string, entries: Feedback[]): void {
  const current = getDraftingState().feedback;
  setDraftingState({ feedback: { ...current, [target]: entries } });
}

/** Moves the feedback of a loaded transcript into the store. */
export function seedFeedback(messages: SessionMessage[]): void {
  const feedback: Record<string, Feedback[]> = {};
  for (const message of messages) {
    for (const entry of message.feedback ?? []) {
      // File an evaluation under the tool call that saved the draft, and
      // a rating under the message it was given on. The controls look the
      // entries up under the same ids.
      const target = entry.toolCallId ?? entry.messageId;
      feedback[target] = [...(feedback[target] ?? []), entry];
    }
  }
  setDraftingState({ feedback });
}

/** Reads the confirmed selection for a composer panel. */
export function useDraftingSelection(panelId: string): string {
  return useDraftingSlice().selections[panelId] ?? "";
}

/** Writes the confirmed selection for a composer panel. */
export function setDraftingSelection(panelId: string, value: string): void {
  const current = getDraftingState().selections;
  setDraftingState({ selections: { ...current, [panelId]: value } });
}
