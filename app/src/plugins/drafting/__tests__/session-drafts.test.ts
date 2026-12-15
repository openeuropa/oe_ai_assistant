import { describe, expect, it } from "vitest";
import { extractSessionDrafts } from "../session-drafts";
import type { StoredDraft } from "../store";

const NO_CONTEXT = { tone: null, template: null, documents: [] };

describe("extractSessionDrafts", () => {
  it("returns an empty list when the session stored no draft", () => {
    expect(extractSessionDrafts({})).toEqual([]);
  });

  it("lists the drafts in version order with their labels", () => {
    const drafts: Record<string, StoredDraft> = {
      "10.0": {
        version: "10.0",
        context: NO_CONTEXT,
        groups: [],
        status: "drafted",
        error: "",
        fields: { title: "Tenth" },
        createdAt: null,
      },
      "2.0": {
        version: "2.0",
        context: NO_CONTEXT,
        groups: [],
        status: "drafted",
        error: "",
        fields: { title: "Second" },
        createdAt: null,
      },
    };

    const listed = extractSessionDrafts(drafts);

    expect(listed.map((draft) => draft.label)).toEqual([
      "Draft 2.0",
      "Draft 10.0",
    ]);
    expect(listed[0]?.fields).toEqual({ title: "Second" });
    expect(listed[1]?.version).toBe("10.0");
  });

  it("labels an amended draft by its minor", () => {
    const drafts: Record<string, StoredDraft> = {
      "1.1": {
        version: "1.1",
        context: NO_CONTEXT,
        groups: [],
        status: "drafted",
        error: "",
        fields: { title: "Amended" },
        createdAt: null,
      },
    };

    const listed = extractSessionDrafts(drafts);

    expect(listed.map((draft) => draft.label)).toEqual(["Draft 1.1"]);
  });

  it("leaves a failed run out, since the editor cannot open it", () => {
    const drafts: Record<string, StoredDraft> = {
      "1.0": {
        version: "1.0",
        context: NO_CONTEXT,
        groups: [],
        status: "drafted",
        error: "",
        fields: { title: "Worked" },
        createdAt: null,
      },
      "2.0": {
        version: "2.0",
        context: NO_CONTEXT,
        groups: [],
        status: "failed",
        error: "The draft could not be written.",
        fields: {},
        createdAt: null,
      },
    };

    const listed = extractSessionDrafts(drafts);

    expect(listed.map((draft) => draft.version)).toEqual(["1.0"]);
  });

  it("leaves out a record that holds no field", () => {
    const drafts: Record<string, StoredDraft> = {
      "1.0": {
        version: "1.0",
        context: NO_CONTEXT,
        groups: [],
        status: "drafted",
        error: "",
        fields: {},
        createdAt: null,
      },
    };

    expect(extractSessionDrafts(drafts)).toEqual([]);
  });

  it("reads the time the site stored the draft", () => {
    const drafts: Record<string, StoredDraft> = {
      "1.0": {
        version: "1.0",
        context: NO_CONTEXT,
        groups: [],
        status: "drafted",
        error: "",
        fields: { title: "First" },
        createdAt: "2026-12-01T12:04:00+01:00",
      },
    };

    const listed = extractSessionDrafts(drafts);

    expect(listed[0]?.createdAt).toEqual(new Date("2026-12-01T12:04:00+01:00"));
  });
});
