import { afterEach, describe, expect, it, vi } from "vitest";
import { loadFreshStore } from "@/store/__tests__/test-utils";

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("drafting plugin state", () => {
  it("defines the expected initial slice and persists nothing", async () => {
    await loadFreshStore();
    const { draftingSliceConfig } = await import("../store");

    expect(draftingSliceConfig.initialState).toEqual({
      runs: {},
      activeCallIds: [],
      draftedFields: {},
      liveDrafts: {},
      selections: {},
      feedback: {},
      isArtifactCollapsed: false,
      activeDraftVersion: null,
    });

    // The conversation lives on the backend; nothing is persisted locally.
    expect(
      draftingSliceConfig.partialize?.({
        runs: {},
        activeCallIds: [],
        draftedFields: {
          title: { label: "Title", value: "Draft", type: "string" },
        },
        liveDrafts: {
          "1.0": {
            version: "1.0",
            context: null,
            groups: [],
            status: "drafted" as const,
            error: "",
            createdAt: null,
            fields: {},
          },
        },
        selections: { tone: "clear-professional" },
        feedback: {},
        isArtifactCollapsed: true,
        activeDraftVersion: "2.0",
      }),
    ).toEqual({});
  });

  it("falls back to initial state before the plugin slice is initialized", async () => {
    await loadFreshStore();
    const { getDraftingState } = await import("../store");

    expect(getDraftingState()).toEqual({
      runs: {},
      activeCallIds: [],
      draftedFields: {},
      liveDrafts: {},
      selections: {},
      feedback: {},
      isArtifactCollapsed: false,
      activeDraftVersion: null,
    });
  });

  it("updates the drafting slice through the typed setter", async () => {
    await loadFreshStore();
    const { getDraftingState, setDraftingState } = await import("../store");

    setDraftingState({
      runs: {
        call_1: {
          version: "1.0",
          status: "drafted" as const,
          groups: [
            {
              id: "main_fields",
              label: "Main fields",
              status: "drafted" as const,
            },
          ],
          context: null,
        },
      },
      draftedFields: {
        title: { label: "Title", value: "Draft", type: "string" },
      },
      liveDrafts: {
        "1.0": {
          version: "1.0",
          context: null,
          groups: [],
          status: "drafted" as const,
          error: "",
          createdAt: null,
          fields: { title: "Live" },
        },
      },
      selections: { tone: "clear-professional" },
    });

    expect(getDraftingState()).toEqual({
      runs: {
        call_1: {
          version: "1.0",
          status: "drafted" as const,
          groups: [
            {
              id: "main_fields",
              label: "Main fields",
              status: "drafted" as const,
            },
          ],
          context: null,
        },
      },
      draftedFields: {
        title: { label: "Title", value: "Draft", type: "string" },
      },
      liveDrafts: {
        "1.0": {
          version: "1.0",
          context: null,
          groups: [],
          status: "drafted" as const,
          error: "",
          createdAt: null,
          fields: { title: "Live" },
        },
      },
      selections: { tone: "clear-professional" },
    });
  });

  it("files the feedback of a transcript under the ids the controls read", async () => {
    await loadFreshStore();
    const { getDraftingState, seedFeedback } = await import("../store");

    seedFeedback([
      {
        id: "row_reply",
        role: "assistant",
        feedback: [
          {
            id: "feedback_rating",
            type: "message",
            messageId: "msg_reply",
            userId: "1",
            userName: "Giulia Rossi",
            own: true,
            rating: "up",
            createdAt: "2026-12-01T12:04:00+01:00",
            updatedAt: "2026-12-01T12:04:00+01:00",
          },
        ],
      },
      {
        id: "row_save",
        role: "assistant",
        feedback: [
          {
            id: "feedback_evaluation",
            type: "draft",
            messageId: "msg_save",
            toolCallId: "call_save_1",
            userId: "1",
            userName: "Giulia Rossi",
            own: true,
            quality: 4,
            createdAt: "2026-12-01T12:11:00+01:00",
            updatedAt: "2026-12-01T12:11:00+01:00",
          },
        ],
      },
    ]);

    // seedFeedback() keys a rating by its message id and an evaluation by
    // the id of the save call, so each control finds its own entries.
    expect(getDraftingState().feedback).toEqual({
      msg_reply: [expect.objectContaining({ id: "feedback_rating" })],
      call_save_1: [expect.objectContaining({ id: "feedback_evaluation" })],
    });
  });
});
