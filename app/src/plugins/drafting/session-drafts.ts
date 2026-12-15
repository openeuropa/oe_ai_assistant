/**
 * The drafts index of the session. Failed runs stay in the store for their
 * card, but the editor can't open them, so they are left out here.
 */

import { useMemo } from "react";
import type { DraftContext, DraftGroupProgress } from "./draft-result";
import { compareDraftVersions, draftName } from "./draft-version";
import { type StoredDraft, setDraftingState, useDraftingSlice } from "./store";

/** One entry in the session drafts index. */
export interface SessionDraft {
  /** Draft version ("major.minor"). */
  version: string;
  /** Editorial context captured when the draft was generated. */
  context: DraftContext | null;
  /** The groups the run drafted; empty for a draft that recorded none. */
  groups: DraftGroupProgress[];
  /** The field values for this draft, keyed by field name. */
  fields: Record<string, unknown>;
  /** Menu label, e.g. "Draft 2.0". */
  label: string;
  /** When the site stored the draft, if known. */
  createdAt: Date | null;
}

/** Lists the drafts the editor can open, sorted by version. */
export function extractSessionDrafts(
  drafts: Readonly<Record<string, StoredDraft>>,
): SessionDraft[] {
  const listed: SessionDraft[] = [];

  for (const draft of Object.values(drafts)) {
    if (
      draft.version === null ||
      draft.status !== "drafted" ||
      Object.keys(draft.fields).length === 0
    ) {
      continue;
    }
    listed.push({
      version: draft.version,
      context: draft.context,
      groups: draft.groups,
      fields: draft.fields,
      label: draftName(draft.version),
      createdAt: draft.createdAt ? new Date(draft.createdAt) : null,
    });
  }

  return listed.sort((a, b) => compareDraftVersions(a.version, b.version));
}

/** Reads the drafts index of the session. */
export function useSessionDrafts(): SessionDraft[] {
  const drafts = useDraftingSlice().drafts;
  return useMemo(() => extractSessionDrafts(drafts), [drafts]);
}

/** Reads one stored draft by version, a failed run included. */
export function useStoredDraft(
  version: string | null,
): StoredDraft | undefined {
  const drafts = useDraftingSlice().drafts;
  return version === null ? undefined : drafts[version];
}

/** Opens a draft in the artifact pane, expanding the pane if needed. */
export function openSessionDraft(draft: SessionDraft): void {
  setDraftingState({
    draftedFields: draft.fields,
    activeDraftVersion: draft.version,
    isArtifactCollapsed: false,
  });
}
