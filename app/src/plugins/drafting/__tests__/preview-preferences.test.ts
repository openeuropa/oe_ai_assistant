import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { installMemoryStorage } from "@/store/__tests__/test-utils";

beforeEach(() => {
  vi.resetModules();
  installMemoryStorage();
});

afterEach(() => vi.unstubAllGlobals());

describe("preview preferences", () => {
  it("starts with desktop preview and the default split for a new editor", async () => {
    const { getPreviewPreferencesStore } = await import(
      "../preview-preferences"
    );
    expect(getPreviewPreferencesStore("editor-a").getState()).toMatchObject({
      width: 60,
      viewport: "desktop",
    });
  });

  it("restores both choices after reload and keeps editors' preferences separate", async () => {
    const { getPreviewPreferencesStore } = await import(
      "../preview-preferences"
    );
    const store = getPreviewPreferencesStore("editor-a");
    store.getState().setWidth(55);
    store.getState().setViewport("tablet");
    getPreviewPreferencesStore("editor-b").getState().setWidth(65);

    vi.resetModules();
    const reloaded = await import("../preview-preferences");
    expect(
      reloaded.getPreviewPreferencesStore("editor-a").getState(),
    ).toMatchObject({
      width: 55,
      viewport: "tablet",
    });
    expect(
      reloaded.getPreviewPreferencesStore("editor-b").getState(),
    ).toMatchObject({
      width: 65,
      viewport: "desktop",
    });
  });

  it("falls back to usable defaults for invalid saved choices", async () => {
    window.localStorage.setItem(
      "ai-editorial-assistant:preview:editor-a",
      JSON.stringify({
        state: { width: 100, viewport: "unknown" },
        version: 0,
      }),
    );
    const { getPreviewPreferencesStore } = await import(
      "../preview-preferences"
    );
    expect(getPreviewPreferencesStore("editor-a").getState()).toMatchObject({
      width: 60,
      viewport: "desktop",
    });
  });
});
