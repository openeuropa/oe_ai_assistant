import type { Meta, StoryObj } from "@storybook/react-vite";
import { FeedbackAvatar } from "../../../src/plugins/drafting/components/feedback-avatar";
import { colorOf } from "./feedback-fixtures";

const meta = {
  title: "Drafting/Feedback/Avatar",
  component: FeedbackAvatar,
  parameters: {
    layout: "centered",
  },
  args: {
    name: "Anna Weber",
    colorClass: colorOf("2"),
    onClick: () => {},
  },
} satisfies Meta<typeof FeedbackAvatar>;

export default meta;
type Story = StoryObj<typeof meta>;

/** The avatar as every row draws it, under a message and on a card. */
export const Default: Story = {
  args: {},
};

/** The dot says this author wrote a remark worth opening. */
export const WithARemark: Story = {
  args: { hasRemark: true },
};

/** Another author's panel is open, so this one steps back. */
export const Dimmed: Story = {
  args: { isDimmed: true },
};

/** Every state side by side, in a row the size of the real one. */
export const AllStates: Story = {
  render: () => (
    <div className="flex items-center gap-1 bg-white p-4">
      <FeedbackAvatar
        name="Giulia Rossi"
        colorClass={colorOf("1")}
        onClick={() => {}}
      />
      <FeedbackAvatar
        name="Anna Weber"
        colorClass={colorOf("2")}
        hasRemark
        onClick={() => {}}
      />
      <FeedbackAvatar
        name="Marc Dubois"
        colorClass={colorOf("3")}
        isOpen
        onClick={() => {}}
      />
      <FeedbackAvatar
        name="Pieter Smit"
        colorClass={colorOf("4")}
        isDimmed
        onClick={() => {}}
      />
    </div>
  ),
};
