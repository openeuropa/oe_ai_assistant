/**
 * Draft preview pane with Live preview and Data tabs.
 *
 * This is what the artifact pane shows for the open draft. The header
 * shows the draft title, a Live preview / Data tab switcher, and the
 * Save button. The Live preview tab renders the draft as a full page
 * in an iframe whose URL comes from the plugin config template; the
 * Data tab reuses the raw field table. A viewport toolbar lets editors
 * check the draft at mobile, tablet and desktop widths, a reload
 * button returns the frame to the draft page after a stray click on
 * a link inside it, and a fullscreen toggle expands the whole pane
 * over the page.
 */

import {
  CircleCheck,
  CircleDashed,
  Eye,
  Loader2,
  Maximize2,
  Minimize2,
  Monitor,
  RefreshCw,
  Save,
  Smartphone,
  Table,
  Tablet,
} from "lucide-react";
import { type CSSProperties, type ReactNode, useRef, useState } from "react";
import { getConfig } from "@/config";
import { displayDraftVersion } from "../draft-version";
import { formatDraftDate } from "../format-draft-date";
import {
  type PreviewViewport,
  usePreviewPreferences,
} from "../preview-preferences";
import { buildPreviewUrl } from "../preview-url";
import type { DraftingPluginConfig } from "../types";
import { ContentTableBody } from "./content-table";
import { ResizeDots } from "./resize-dots";

/** The two views the pane can show. */
type PreviewTab = "live" | "data";

/** Width each viewport preset starts at, in CSS pixels. */
const VIEWPORT_WIDTHS: Record<PreviewViewport, number> = {
  desktop: 1440,
  mobile: 375,
  tablet: 768,
};

/** Narrowest a dragged frame may get, in CSS pixels. */
const MIN_FRAME_WIDTH = 240;

/** Widest a dragged frame may get, in CSS pixels. */
const MAX_FRAME_WIDTH = 2560;

/** Pixels one arrow key press moves a frame edge by. */
const FRAME_WIDTH_STEP = 20;

/** Props for the draft preview pane. */
interface DraftPreviewProps {
  /** Editorial session the previewed draft belongs to. */
  sessionId: string;
  /** Draft version to preview, as shown in the version rail. */
  versionId: string;
  /** When the draft was generated; null when unknown. */
  createdAt: Date | null;
  /** Whether this version has already been saved as a revision. */
  isSaved: boolean;
  /** Tab shown on mount. Defaults to the live preview. */
  defaultTab?: PreviewTab;
  /** Invoked when the editor presses Save. */
  onSave: () => void;
  /** Blocks Save while a reply streams or a save waits for confirmation. */
  isSaveDisabled?: boolean;
}

/** A single tab button in the header switcher. */
function TabButton({
  icon,
  label,
  active,
  onClick,
}: {
  icon: ReactNode;
  label: string;
  active: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={`flex h-full cursor-pointer items-center gap-1.5 rounded px-2.5 text-xs font-medium whitespace-nowrap transition-colors ${
        active
          ? "bg-white text-gray-900 shadow-sm"
          : "text-gray-500 hover:text-gray-700"
      }`}
    >
      {icon}
      {label}
    </button>
  );
}

/** An icon-only toolbar button (viewport preset, reload, fullscreen). */
function ToolbarButton({
  icon,
  label,
  active,
  onClick,
}: {
  icon: ReactNode;
  label: string;
  active?: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={label}
      aria-pressed={active}
      className={`group relative flex h-full cursor-pointer items-center rounded px-1.5 transition-colors ${
        active
          ? "bg-white text-gray-900 shadow-sm"
          : "text-gray-500 hover:text-gray-700"
      }`}
    >
      {icon}
      {/* Hover tooltip naming the preset and its size. */}
      <span className="pointer-events-none absolute top-full left-1/2 z-20 mt-1.5 -translate-x-1/2 rounded bg-gray-900 px-2 py-1 text-xs font-medium whitespace-nowrap text-white opacity-0 transition-opacity group-hover:opacity-100">
        {label}
      </span>
    </button>
  );
}

/**
 * Drag handle on one edge of the device frame.
 *
 * The frame is centered, so widening it moves both of its edges
 * outwards. Dragging the left handle to the left has to widen the frame,
 * which is why each side applies the pointer distance with its own sign.
 */
function FrameHandle({
  side,
  width,
  onResize,
}: {
  side: "left" | "right";
  /** Current frame width, in CSS pixels. */
  width: number;
  /** Asks for a new width. The caller clamps it. */
  onResize: (width: number) => void;
}) {
  // Pointer position and frame width at the start of the current drag.
  const start = useRef<{ x: number; width: number } | null>(null);
  const direction = side === "right" ? 1 : -1;

  return (
    // biome-ignore lint/a11y/useSemanticElements: this splitter is focusable and carries a grip; an hr is static and takes no children
    <div
      role="separator"
      aria-orientation="vertical"
      aria-label={`Preview frame ${side} edge`}
      aria-valuenow={Math.round(width)}
      tabIndex={0}
      onPointerDown={(event) => {
        event.currentTarget.setPointerCapture(event.pointerId);
        event.preventDefault();
        start.current = { x: event.clientX, width };
      }}
      onPointerMove={(event) => {
        if (!start.current) {
          return;
        }
        const travel = (event.clientX - start.current.x) * direction;
        onResize(start.current.width + travel);
      }}
      onPointerUp={(event) => {
        event.currentTarget.releasePointerCapture(event.pointerId);
        start.current = null;
      }}
      onKeyDown={(event) => {
        if (event.key === "ArrowLeft") {
          onResize(width - FRAME_WIDTH_STEP * direction);
        } else if (event.key === "ArrowRight") {
          onResize(width + FRAME_WIDTH_STEP * direction);
        } else {
          return;
        }
        event.preventDefault();
      }}
      className={`group absolute inset-y-0 z-20 flex w-[13px] cursor-col-resize touch-none items-center justify-center border-x border-gray-200 bg-white hover:bg-blue-50 focus-visible:bg-blue-50 focus-visible:outline-none ${
        side === "right" ? "right-0" : "left-0"
      }`}
    >
      {/* The same grip as the splitter on the pane's left edge, so the
          two resize controls look alike. */}
      <ResizeDots />
    </div>
  );
}

/**
 * The live preview iframe with its loading spinner.
 *
 * Owns the per-document loading state, so callers remount it (via a
 * key on the URL) whenever the previewed version changes and the
 * spinner covers each new load. The hidden prop keeps the iframe
 * mounted while the Data tab is open, so switching back does not
 * reload the page.
 *
 * The frame keeps the chosen device width even when the pane is
 * narrower, so the page's media queries fire at that width. The pane
 * scrolls horizontally when it cannot show the whole frame, and a frame
 * narrower than the pane is centered like a device screen.
 */
function LivePreviewFrame({
  url,
  hidden,
  width,
  onResize,
}: {
  url: string;
  hidden: boolean;
  /** Frame width in CSS pixels. */
  width: number;
  /** Omitted when the frame cannot be resized, which drops the handles. */
  onResize?: (width: number) => void;
}) {
  const [isLoading, setIsLoading] = useState(true);

  return (
    <div
      className={
        hidden
          ? "hidden"
          : // The preview surface needs a border of its own against the
            // draft rail. The frame has one on each edge, but a frame
            // wider than the pane scrolls them out of sight.
            "relative min-h-0 min-w-0 flex-1 overflow-x-auto overflow-y-hidden border-r border-gray-200 bg-gray-100"
      }
    >
      {isLoading && (
        <div className="absolute inset-0 z-10 flex items-center justify-center bg-white">
          <Loader2 size={24} className="animate-spin text-gray-400" />
        </div>
      )}
      {/* The frame can be wider or narrower than the pane. w-max sizes
          the row to the frame, so a wider one scrolls, and min-w-full
          stretches the row back to the pane width, so justify-center has
          room to center a narrower one. */}
      <div className="flex h-full w-max min-w-full justify-center">
        {/* The app's scoped reset reverts inline styles on descendants
            with !important, so a width set in the style attribute would
            be dropped inside the CMS. Custom properties survive
            all:revert, and the utility that reads this one out-cascades
            the reset. */}
        {/* With handles, the side padding is the gutter they stand in,
            so the page is never under them. Without them, a border draws
            the device edges the handles would otherwise. */}
        <div
          className={`relative h-full ${
            onResize ? "px-[13px]" : "border-x border-gray-300"
          }`}
          style={{ "--frame-w": `${width}px` } as CSSProperties}
        >
          {/* The document is AI-authored content rendered by the backend:
              keep the session cookie for the authenticated request but do
              not let the document run scripts. */}
          <iframe
            src={url}
            title="Live preview"
            sandbox="allow-same-origin"
            // Box-sizing is border-box here, so the same width on the
            // bordered wrapper would lay the page out at 373px instead
            // of 375px. It goes on the iframe for that reason.
            className="h-full w-[var(--frame-w)] border-0 bg-white"
            onLoad={() => setIsLoading(false)}
          />
          {onResize && (
            <>
              <FrameHandle side="left" width={width} onResize={onResize} />
              <FrameHandle side="right" width={width} onResize={onResize} />
            </>
          )}
        </div>
      </div>
    </div>
  );
}

/** Draft pane combining the live preview iframe and the data table. */
export function DraftPreview({
  sessionId,
  versionId,
  createdAt,
  isSaved,
  defaultTab = "live",
  onSave,
  isSaveDisabled = false,
}: DraftPreviewProps) {
  // The URL template comes from the host-provided plugin config.
  const draftingConfig = (getConfig().pluginConfig.drafting ??
    {}) as DraftingPluginConfig;
  const urlTemplate = draftingConfig.preview?.url ?? "";

  // Without a configured template there is nothing to embed: fall
  // back to a data-only pane and hide the tab switcher.
  const hasLivePreview = urlTemplate !== "";
  const previewUrl = hasLivePreview
    ? buildPreviewUrl(urlTemplate, sessionId, versionId)
    : "";

  const [activeTab, setActiveTab] = useState<PreviewTab>(
    hasLivePreview ? defaultTab : "data",
  );
  const { viewport, setViewport } = usePreviewPreferences();
  // Width of the device frame. The edge handles move it, but it lives
  // in local state, so a reload comes back at the preset for the
  // remembered viewport.
  const [frameWidth, setFrameWidth] = useState(VIEWPORT_WIDTHS[viewport]);
  // Fullscreen turns the whole pane (header included) into a page
  // overlay, so the tabs, toolbar and save action stay available.
  const [isFullscreen, setIsFullscreen] = useState(false);
  // Bumped by the reload button to remount the frame at the original
  // preview URL, undoing any navigation from links clicked inside it.
  const [reloadCount, setReloadCount] = useState(0);

  /** Selects a viewport preset and resets the frame to its width. */
  const selectViewport = (next: PreviewViewport) => {
    setViewport(next);
    setFrameWidth(VIEWPORT_WIDTHS[next]);
  };

  /**
   * Applies a dragged width.
   *
   * The preset is only where a frame starts, not a floor it keeps. A
   * tablet frame can be squeezed below 768px as well as widened.
   */
  const resizeFrame = (next: number) => {
    setFrameWidth(Math.min(MAX_FRAME_WIDTH, Math.max(MIN_FRAME_WIDTH, next)));
  };

  return (
    <div
      className={
        isFullscreen
          ? // Above the CMS chrome: the Drupal admin toolbar sits at
            // z-index 1250, and full screen should cover the whole page.
            "fixed inset-0 z-[1300] flex flex-col bg-white"
          : "flex min-h-0 flex-1 flex-col"
      }
    >
      {/* Header: draft title, then viewport toolbar, fullscreen, tab switcher, save. */}
      <div className="flex min-h-12 shrink-0 flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-2">
        <div className="flex min-w-0 items-center gap-2">
          {/* Save status: a green tick once this version is saved. */}
          {isSaved ? (
            <CircleCheck
              size={16}
              className="shrink-0 text-green-600"
              aria-label="Saved"
            />
          ) : (
            <CircleDashed
              size={16}
              className="shrink-0 text-gray-400"
              aria-label="Not saved"
            />
          )}
          <h2 className="text-base font-semibold whitespace-nowrap text-gray-900">
            Draft {displayDraftVersion(versionId)}
          </h2>
          {createdAt && (
            <span className="truncate text-xs text-gray-500">
              {formatDraftDate(createdAt)}
            </span>
          )}
        </div>
        <div className="flex min-w-0 flex-wrap items-center gap-2">
          {/* Viewport toolbar: only meaningful for the live page. */}
          {hasLivePreview && activeTab === "live" && (
            <div className="flex h-7 items-center gap-1 rounded-md bg-gray-100 p-0.5">
              <ToolbarButton
                icon={<Smartphone size={14} />}
                label="Mobile (375px)"
                active={viewport === "mobile"}
                onClick={() => selectViewport("mobile")}
              />
              <ToolbarButton
                icon={<Tablet size={14} />}
                label="Tablet (768px)"
                active={viewport === "tablet"}
                onClick={() => selectViewport("tablet")}
              />
              <ToolbarButton
                icon={<Monitor size={14} />}
                label="Desktop (1440px)"
                active={viewport === "desktop"}
                onClick={() => selectViewport("desktop")}
              />
              <ToolbarButton
                icon={<RefreshCw size={14} />}
                label="Reload preview"
                onClick={() => setReloadCount((count) => count + 1)}
              />
            </div>
          )}
          {/* Fullscreen applies to both tabs, so it lives outside the
              viewport toolbar and stays available for leaving full
              screen while the Data tab is open. */}
          <div className="flex h-7 items-center rounded-md bg-gray-100 p-0.5">
            <ToolbarButton
              icon={
                isFullscreen ? <Minimize2 size={14} /> : <Maximize2 size={14} />
              }
              label={isFullscreen ? "Exit full screen" : "Full screen"}
              onClick={() => setIsFullscreen(!isFullscreen)}
            />
          </div>
          {hasLivePreview && (
            <div className="flex h-7 items-center gap-1 rounded-md bg-gray-100 p-0.5">
              <TabButton
                icon={<Eye size={12} />}
                label="Live preview"
                active={activeTab === "live"}
                onClick={() => setActiveTab("live")}
              />
              <TabButton
                icon={<Table size={12} />}
                label="Data"
                active={activeTab === "data"}
                onClick={() => setActiveTab("data")}
              />
            </div>
          )}
          {/* A saved version cannot be saved twice. */}
          <button
            type="button"
            onClick={onSave}
            disabled={isSaved || isSaveDisabled}
            className="flex h-7 cursor-pointer items-center gap-1.5 rounded-md bg-blue-600 px-3 text-xs font-medium whitespace-nowrap text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-gray-300 disabled:text-gray-500"
          >
            <Save size={12} />
            {isSaved ? "Saved" : "Save draft"}
          </button>
        </div>
      </div>

      {/* Keyed on the URL and the reload count so switching draft
          versions or pressing reload remounts the frame and shows the
          spinner for the new document. */}
      {hasLivePreview && (
        <LivePreviewFrame
          key={`${reloadCount}:${previewUrl}`}
          url={previewUrl}
          hidden={activeTab !== "live"}
          width={frameWidth}
          // Desktop is the width the draft is published at and editors
          // read it as a fixed reference, so only the narrow presets
          // carry edge handles.
          onResize={viewport === "desktop" ? undefined : resizeFrame}
        />
      )}

      {activeTab === "data" && <ContentTableBody />}
    </div>
  );
}
