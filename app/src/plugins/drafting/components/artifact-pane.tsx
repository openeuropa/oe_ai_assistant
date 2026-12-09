/**
 * Artifact pane chrome for the drafting plugin.
 *
 * Wraps the right-hand artifact area. Expanded, it takes the artifact
 * share of the workspace width and hosts the pane body (content table or
 * plan steps). A splitter on its left edge moves the boundary between the
 * chat and the pane on wide screens; narrow workspaces stack it below the
 * chat. Collapsing lets the chat reclaim the whole workspace; expanding it
 * again is done from the version tabs in the draft rail. The collapse flag
 * lives in the drafting store slice and is transient: every session load
 * starts from the expanded default.
 */

import { GripVertical } from "lucide-react";
import {
  type CSSProperties,
  type KeyboardEvent as ReactKeyboardEvent,
  type ReactNode,
  type PointerEvent as ReactPointerEvent,
  useEffect,
  useRef,
} from "react";
import {
  MAX_PREVIEW_WIDTH,
  MIN_PREVIEW_WIDTH,
  usePreviewPreferences,
} from "../preview-preferences";
import { setDraftingState, useDraftingSlice } from "../store";

/** Share of the workspace one arrow key press moves the splitter by. */
const WIDTH_STEP = 1;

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
  const paneRef = useRef<HTMLDivElement>(null);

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

  /** Clamps a share to the range that leaves both panes usable. */
  const clamp = (share: number) =>
    Math.min(MAX_PREVIEW_WIDTH, Math.max(MIN_PREVIEW_WIDTH, share));

  /**
   * Turns a pointer position into the artifact share of the workspace.
   *
   * The share is measured against the pane's parent, the row that holds
   * the chat and the pane. Measuring from the window instead would be
   * off by the nav and the draft rail, which sit outside that row.
   */
  const shareFromPointer = (clientX: number) => {
    const row = paneRef.current?.parentElement;
    if (!row) {
      return width;
    }
    const bounds = row.getBoundingClientRect();
    return clamp(((bounds.right - clientX) / bounds.width) * 100);
  };

  const onSplitterPointerDown = (event: ReactPointerEvent<HTMLDivElement>) => {
    // Capture the pointer so the splitter keeps getting the moves once
    // the drag crosses the iframe, which would otherwise swallow them.
    event.currentTarget.setPointerCapture(event.pointerId);
    event.preventDefault();
  };

  const onSplitterPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
    if (!event.currentTarget.hasPointerCapture(event.pointerId)) {
      return;
    }
    setWidth(shareFromPointer(event.clientX));
  };

  const onSplitterPointerUp = (event: ReactPointerEvent<HTMLDivElement>) => {
    event.currentTarget.releasePointerCapture(event.pointerId);
  };

  // The pane sits to the right of the splitter, so moving the boundary
  // left makes the pane wider. ArrowLeft therefore adds to the share
  // and ArrowRight takes away.
  const onSplitterKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
    if (event.key === "ArrowLeft") {
      setWidth(clamp(width + WIDTH_STEP));
    } else if (event.key === "ArrowRight") {
      setWidth(clamp(width - WIDTH_STEP));
    } else {
      return;
    }
    event.preventDefault();
  };

  return (
    <div
      ref={paneRef}
      style={{ "--artifact-width": `${width}%` } as CSSProperties}
      className={`relative flex min-h-0 min-w-0 flex-col overflow-hidden ${
        isArtifactCollapsed
          ? "hidden"
          : "min-h-80 flex-1 border-t border-gray-200 bg-white @min-[900px]/workspace:min-h-0 @min-[900px]/workspace:w-[var(--artifact-width)] @min-[900px]/workspace:max-w-[calc(100%-320px)] @min-[900px]/workspace:flex-none @min-[900px]/workspace:border-t-0 @min-[900px]/workspace:border-l"
      }`}
    >
      {/* Splitter on the pane's left border. Below 900px the two panes
          stack, so there is no shared boundary to drag and the splitter
          stays hidden. */}
      {/* biome-ignore lint/a11y/useSemanticElements: a window splitter is focusable and carries a grip; an hr is static and takes no children */}
      <div
        role="separator"
        aria-orientation="vertical"
        aria-label="Preview width"
        aria-valuenow={Math.round(width)}
        aria-valuemin={MIN_PREVIEW_WIDTH}
        aria-valuemax={MAX_PREVIEW_WIDTH}
        tabIndex={0}
        onPointerDown={onSplitterPointerDown}
        onPointerMove={onSplitterPointerMove}
        onPointerUp={onSplitterPointerUp}
        onKeyDown={onSplitterKeyDown}
        className="group absolute inset-y-0 left-0 z-20 hidden w-4 cursor-col-resize touch-none items-center justify-center hover:bg-blue-50 focus-visible:bg-blue-50 focus-visible:outline-none @min-[900px]/workspace:flex"
      >
        {/* The grip is always drawn, so the editor can see there is
            something to drag before hovering over the boundary. */}
        <span
          aria-hidden="true"
          className="flex h-8 w-4 items-center justify-center rounded-full border border-gray-300 bg-white text-gray-400 shadow-sm group-hover:border-blue-300 group-hover:text-blue-600"
        >
          <GripVertical size={12} />
        </span>
      </div>
      {children}
    </div>
  );
}
