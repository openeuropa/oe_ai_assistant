/** Preview choices belong to an editor, across sessions in this browser. */
import { useStore } from "zustand";
import { createJSONStorage, persist } from "zustand/middleware";
import { createStore } from "zustand/vanilla";
import { getConfig } from "@/config";

export type PreviewViewport = "mobile" | "tablet" | "desktop";
export const MIN_PREVIEW_WIDTH = 35;
export const MAX_PREVIEW_WIDTH = 70;
const DEFAULT_PREVIEW_WIDTH = 60;

interface PreviewPreferences {
  width: number;
  viewport: PreviewViewport;
  setWidth: (width: number) => void;
  setViewport: (viewport: PreviewViewport) => void;
}

function createPreviewPreferencesStore(userId: string) {
  return createStore<PreviewPreferences>()(
    persist(
      (set) => ({
        width: DEFAULT_PREVIEW_WIDTH,
        viewport: "desktop",
        setWidth: (width) => set({ width }),
        setViewport: (viewport) => set({ viewport }),
      }),
      {
        name: `ai-editorial-assistant:preview:${encodeURIComponent(userId)}`,
        storage: createJSONStorage(() => window.localStorage),
        partialize: ({ width, viewport }) => ({ width, viewport }),
        // Ignore invalid or obsolete preferences without changing the defaults.
        merge: (persisted, current) => {
          const saved = persisted as Partial<PreviewPreferences> | undefined;
          return {
            ...current,
            width:
              typeof saved?.width === "number" &&
              saved.width >= MIN_PREVIEW_WIDTH &&
              saved.width <= MAX_PREVIEW_WIDTH
                ? saved.width
                : DEFAULT_PREVIEW_WIDTH,
            viewport:
              saved?.viewport === "mobile" || saved?.viewport === "tablet"
                ? saved.viewport
                : "desktop",
          };
        },
      },
    ),
  );
}

// Both panes share one store so saving one choice preserves the other.
const stores = new Map<
  string,
  ReturnType<typeof createPreviewPreferencesStore>
>();

export function getPreviewPreferencesStore(userId: string) {
  let store = stores.get(userId);
  if (!store) {
    store = createPreviewPreferencesStore(userId);
    stores.set(userId, store);
  }
  return store;
}

export function usePreviewPreferences() {
  return useStore(getPreviewPreferencesStore(getConfig().userId));
}
