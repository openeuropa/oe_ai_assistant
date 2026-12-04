import { describe, expect, it } from "vitest";
import type { Feedback } from "../feedback";
import { orderFeedback, ownFeedback, ratedWith } from "../feedback";

/** Builds one rating; each case sets only the parts it asserts on. */
function rating(userId: string, values: Partial<Feedback> = {}): Feedback {
  return {
    id: `rating-${userId}`,
    type: "message",
    messageId: "msg_1",
    userId,
    userName: `User ${userId}`,
    own: userId === "1",
    createdAt: "2026-12-01T12:00:00+01:00",
    updatedAt: "2026-12-01T12:00:00+01:00",
    ...values,
  };
}

describe("orderFeedback", () => {
  it("puts the reader first and the rest in the order they were given", () => {
    const entries = [
      rating("3", { createdAt: "2026-12-01T12:09:00+01:00" }),
      rating("1", { createdAt: "2026-12-01T12:20:00+01:00" }),
      rating("2", { createdAt: "2026-12-01T12:04:00+01:00" }),
    ];

    // The reader comes first however late they rated, so their own avatar
    // sits in the same place on every message.
    expect(orderFeedback(entries).map((entry) => entry.userId)).toEqual([
      "1",
      "2",
      "3",
    ]);
  });

  it("leaves the entries it was given alone", () => {
    const entries = [rating("2"), rating("1")];
    orderFeedback(entries);

    expect(entries.map((entry) => entry.userId)).toEqual(["2", "1"]);
  });
});

describe("ownFeedback", () => {
  it("finds the entry of the reader", () => {
    expect(ownFeedback([rating("2"), rating("1")])?.userId).toBe("1");
  });

  it("reports nothing when the reader has not rated", () => {
    expect(ownFeedback([rating("2"), rating("3")])).toBeUndefined();
  });
});

describe("ratedWith", () => {
  it("groups the entries by the thumb their author chose", () => {
    const entries = [
      rating("3", {
        rating: "down",
        createdAt: "2026-12-01T12:09:00+01:00",
      }),
      rating("1", { rating: "up", createdAt: "2026-12-01T12:20:00+01:00" }),
      rating("2", { rating: "up", createdAt: "2026-12-01T12:04:00+01:00" }),
    ];

    expect(ratedWith(entries, "up").map((entry) => entry.userId)).toEqual([
      "1",
      "2",
    ]);
    expect(ratedWith(entries, "down").map((entry) => entry.userId)).toEqual([
      "3",
    ]);
  });

  it("drops an entry that carries no thumb", () => {
    const evaluation = rating("2", { type: "draft", quality: 4 });

    expect(ratedWith([evaluation], "up")).toEqual([]);
    expect(ratedWith([evaluation], "down")).toEqual([]);
  });
});
