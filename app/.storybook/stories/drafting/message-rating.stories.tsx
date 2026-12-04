import type { Meta, StoryObj } from "@storybook/react-vite";
import { useState } from "react";
import { expect, userEvent, within } from "storybook/test";
import { MessageRating } from "../../../src/plugins/drafting/components/message-rating";
import { RatingPanel } from "../../../src/plugins/drafting/components/rating-panel";
import type { Feedback } from "../../../src/plugins/drafting/feedback";
import { colorOf, rating } from "./feedback-fixtures";

const meta = {
  title: "Drafting/Feedback/Message rating",
  component: MessageRating,
  parameters: {
    layout: "padded",
  },
  args: {
    colorOf,
    currentUserId: "1",
    currentUserName: "Giulia Rossi",
    onSave: async () => true,
    onRemove: async () => true,
  },
} satisfies Meta<typeof MessageRating>;

export default meta;
type Story = StoryObj<typeof meta>;

/** A reply with the message footer around it, as the thread draws it. */
function Reply({ children }: { children: React.ReactNode }) {
  return (
    <div className="max-w-[640px] bg-white p-4">
      <p className="text-base leading-relaxed text-gray-900">
        I have drafted the topic landing page from your briefing. The
        introduction leads on the European Centre for Democratic Resilience, and
        the three milestones follow the order of the Copenhagen summit
        programme.
      </p>
      <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-gray-400">
        <span>12:04</span>
        <span aria-hidden="true" className="h-3.5 w-px bg-gray-200" />
        {children}
      </div>
    </div>
  );
}

/** Nobody has rated this reply yet. */
export const Unrated: Story = {
  args: { entries: [] },
  render: (args) => (
    <Reply>
      <MessageRating {...args} />
    </Reply>
  ),
};

/** The reader rated, and their avatar joined the row once they saved. */
export const RatedByYou: Story = {
  args: { entries: [rating("1", { rating: "up" })] },
  render: (args) => (
    <Reply>
      <MessageRating {...args} />
    </Reply>
  ),
};

/** Several people rated, each avatar beside the thumb its author chose. */
export const RatedByEveryone: Story = {
  args: {
    entries: [
      rating("1", { rating: "up", remark: "Exactly what I asked for." }),
      rating("2", { rating: "up" }),
      rating("3", {
        rating: "down",
        remark: "The milestone dates do not match the programme.",
      }),
    ],
  },
  render: (args) => (
    <Reply>
      <MessageRating {...args} />
    </Reply>
  ),
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    const good = within(
      canvas
        .getByRole("button", { name: "Good reply" })
        .closest("span") as HTMLElement,
    );
    const bad = within(
      canvas
        .getByRole("button", { name: "Bad reply" })
        .closest("span") as HTMLElement,
    );

    // Each group holds the avatars of one thumb, the reader's own first.
    await expect(
      good
        .getAllByRole("button", { name: /^Feedback by/ })
        .map((avatar) => avatar.getAttribute("aria-label")),
    ).toEqual(["Feedback by Giulia Rossi", "Feedback by Anna Weber"]);
    await expect(
      bad.getAllByRole("button", { name: /^Feedback by/ }),
    ).toHaveLength(1);

    // Another author's panel only shows what they said, so it has no
    // Edit button and no Save.
    await userEvent.click(
      canvas.getByRole("button", { name: "Feedback by Marc Dubois" }),
    );
    await expect(canvas.getByText("Marc Dubois")).toBeVisible();
    await expect(
      canvas.getByText("The milestone dates do not match the programme."),
    ).toBeVisible();
    await expect(
      canvas.queryByRole("button", { name: "Edit your rating" }),
    ).toBeNull();
    await expect(canvas.queryByRole("button", { name: "Save" })).toBeNull();

    // The reader's own panel has the Edit button that opens the form.
    await userEvent.click(
      canvas.getByRole("button", { name: "Feedback by Giulia Rossi" }),
    );
    await expect(
      canvas.getByRole("button", { name: "Edit your rating" }),
    ).toBeVisible();
  },
};

/** A reply still streaming has no stored id, so it takes no rating yet. */
export const NotStoredYet: Story = {
  args: { entries: [], isDisabled: true },
  render: (args) => (
    <Reply>
      <MessageRating {...args} />
    </Reply>
  ),
};

/** Another author's panel, with no pen because it is not the reader's. */
export const PanelOfAnotherAuthor: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <RatingPanel
        authorName="Marc Dubois"
        colorClass={colorOf("3")}
        isOwn={false}
        rating="down"
        remark="The milestone dates do not match the programme we were briefed on."
        updatedAt="2026-12-01T12:11:00+01:00"
      />
    </div>
  ),
};

/** The form a thumb opens, before anything is stored. */
export const FormOnANewRating: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <RatingPanel
        authorName="Giulia Rossi"
        colorClass={colorOf("1")}
        isOwn
        isEditing
        rating="up"
      />
    </div>
  ),
};

/** The same form on a rating the site holds, which Remove clears. */
export const FormOnAStoredRating: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <RatingPanel
        authorName="Giulia Rossi"
        colorClass={colorOf("1")}
        isOwn
        isEditing
        rating="up"
        remark="The introduction leads on the Centre, as I asked."
        updatedAt="2026-12-01T12:11:00+01:00"
        onRemove={() => {}}
      />
    </div>
  ),
};

/**
 * The whole interaction, wired to local state.
 *
 * Click the thumbs as often as you like: nothing is stored until Save,
 * and the avatar joins the row only then.
 */
export const Interactive: Story = {
  args: { entries: [] },
  render: function Interactive(args) {
    const [entries, setEntries] = useState<Feedback[]>([
      rating("3", {
        rating: "down",
        remark: "The milestone dates do not match the programme.",
      }),
    ]);

    return (
      <Reply>
        <MessageRating
          {...args}
          entries={entries}
          onSave={async (value, remark) => {
            setEntries((current) => [
              ...current.filter((entry) => !entry.own),
              rating("1", { rating: value, remark }),
            ]);

            return true;
          }}
          onRemove={async () => {
            setEntries((current) => current.filter((entry) => !entry.own));

            return true;
          }}
        />
      </Reply>
    );
  },
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    const good = canvas.getByRole("button", { name: "Good reply" });
    const bad = canvas.getByRole("button", { name: "Bad reply" });
    const own = () =>
      canvas.queryByRole("button", { name: "Feedback by Giulia Rossi" });

    // A thumb only opens the form, so the reader's avatar joins the row
    // when they save and not before.
    await userEvent.click(good);
    await expect(own()).toBeNull();
    await userEvent.click(canvas.getByRole("button", { name: "Save" }));
    await expect(good).toHaveAttribute("aria-pressed", "true");
    await expect(own()).toBeVisible();

    // The other thumb replaces the reader's rating instead of adding a
    // second one, so the row still shows two avatars.
    await userEvent.click(bad);
    await userEvent.click(canvas.getByRole("button", { name: "Save" }));
    await expect(good).toHaveAttribute("aria-pressed", "false");
    await expect(bad).toHaveAttribute("aria-pressed", "true");
    await expect(
      canvas.getAllByRole("button", { name: /^Feedback by/ }),
    ).toHaveLength(2);

    // Clicking the thumb they saved opens the form again, and Remove
    // clears the rating from the row.
    await userEvent.click(bad);
    await userEvent.click(
      canvas.getByRole("button", { name: "Remove rating" }),
    );
    await expect(own()).toBeNull();
    await expect(bad).toHaveAttribute("aria-pressed", "false");
  },
};
