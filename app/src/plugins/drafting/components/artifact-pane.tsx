/**
 * Artifact pane chrome for the drafting plugin.
 *
 * Wraps the right-hand artifact area. Expanded, it takes the artifact
 * share of the workspace width and hosts the pane body (content table or
 * plan steps). A slider adjusts its share on wide screens; narrow
 * workspaces stack it below the chat. Collapsing lets the chat reclaim
 * the whole workspace; expanding it again is done from the
 * version tabs in the draft rail. The collapse flag lives in the
 * drafting store slice and is transient: every session load starts from
 * the expanded default.
 */

import { type CSSProperties, type ReactNode, useEffect } from "react";
import {
  MAX_PREVIEW_WIDTH,
  MIN_PREVIEW_WIDTH,
  usePreviewPreferences,
} from "../preview-preferences";
import { setDraftingState, useDraftingSlice } from "../store";

interface ArtifactPaneProps {
  /**
   * Whether Escape may collapse the pane. Only enabled once the draft
   * rail has a version tab to restore it from; before that (e.g. while
   * only the plan is shown) collapsing would leave no way to reopen.
   */
  canCollapse: boolean;
  children: ReactNode;
}

export function ArtifactPane({ canCollapse, children }: ArtifactPaneProps) {
  const { width, setWidth } = usePreviewPreferences();
  const { isArtifactCollapsed } = useDraftingSlice();

  // Escape collapses the expanded pane. Open modals own the Escape key:
  // Radix closes them on the same press, and at that moment the dialog
  // is still in the DOM, so the guard below skips the collapse.
  useEffect(() => {
    if (isArtifactCollapsed || !canCollapse) {
      return;
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || event.defaultPrevented) {
        return;
      }
      if (document.querySelector('[role="dialog"][data-state="open"]')) {
        return;
      }
      setDraftingState({ isArtifactCollapsed: true });
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [isArtifactCollapsed, canCollapse]);

  return (
    <div
      style={{ "--artifact-width": `${width}%` } as CSSProperties}
      className={`flex min-h-0 min-w-0 flex-col overflow-hidden ${
        isArtifactCollapsed
          ? "hidden"
          : "min-h-80 flex-1 border-t border-gray-200 bg-white @min-[900px]/workspace:min-h-0 @min-[900px]/workspace:w-[var(--artifact-width)] @min-[900px]/workspace:max-w-[calc(100%-320px)] @min-[900px]/workspace:flex-none @min-[900px]/workspace:border-t-0 @min-[900px]/workspace:border-l"
      }`}
    >
      <label className="hidden shrink-0 items-center justify-end gap-2 border-b border-gray-200 px-4 py-1 text-xs text-gray-600 @min-[900px]/workspace:flex">
        Preview width
        <input
          type="range"
          aria-label="Preview width"
          min={MIN_PREVIEW_WIDTH}
          max={MAX_PREVIEW_WIDTH}
          value={width}
          onChange={(event) => setWidth(Number(event.target.value))}
          className="w-28 cursor-ew-resize accent-blue-600"
        />
        <span className="w-8">{width}%</span>
      </label>
      {children}
    </div>
  );
}
