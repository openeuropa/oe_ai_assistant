import type { Meta, StoryObj } from "@storybook/react-vite";
import { useState } from "react";
import { MessageRating } from "../../../src/plugins/drafting/components/message-rating";
import { RatingPanel } from "../../../src/plugins/drafting/components/rating-panel";
import type {
  Feedback,
  FeedbackRating,
} from "../../../src/plugins/drafting/feedback";
import { colorOf, rating } from "./feedback-fixtures";

const meta = {
  title: "Drafting/Feedback/Message rating",
  component: MessageRating,
  parameters: {
    layout: "padded",
  },
  args: {
    colorOf,
    onRate: () => {},
    onSaveRemark: () => {},
    onRemove: () => {},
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
        entry={rating("3", {
          rating: "down",
          remark:
            "The milestone dates do not match the programme we were briefed on.",
        })}
        colorClass={colorOf("3")}
      />
    </div>
  ),
};

/** The reader's own panel, with the form the pen opens. */
export const YourPanelEditing: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <RatingPanel
        entry={rating("1", {
          rating: "up",
          remark: "The introduction leads on the Centre, as I asked.",
        })}
        colorClass={colorOf("1")}
        isEditing
      />
    </div>
  ),
};

/**
 * The whole interaction, wired to local state.
 *
 * Click a thumb to rate and open the form, save to put the avatar in the
 * row, click an avatar to read what its author wrote.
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

    /** Records a thumb, or clears the rating when the reader unpicks it. */
    const onRate = (value: FeedbackRating | null) => {
      setEntries((current) => {
        const others = current.filter((entry) => !entry.own);
        if (value === null) {
          return others;
        }
        const own = current.find((entry) => entry.own);

        return [
          ...others,
          rating("1", {
            rating: value,
            remark: own?.remark,
            // pending keeps the avatar out of the row until the panel is
            // saved.
            pending: own?.pending ?? true,
          }),
        ];
      });
    };

    /** Saves the remark, which is what puts the avatar in the row. */
    const onSaveRemark = (remark: string) => {
      setEntries((current) =>
        current.map((entry) =>
          entry.own ? { ...entry, remark, pending: false } : entry,
        ),
      );
    };

    return (
      <Reply>
        <MessageRating
          {...args}
          entries={entries}
          onRate={onRate}
          onSaveRemark={onSaveRemark}
          onRemove={() => setEntries((c) => c.filter((entry) => !entry.own))}
        />
      </Reply>
    );
  },
};
