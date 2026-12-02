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

/** The avatar as a row draws it, with no panel open. */
export const Default: Story = {
  args: {},
};

/** The dot marks an author who wrote a remark. */
export const WithARemark: Story = {
  args: { hasRemark: true },
};

/** Another author's panel is open, so this avatar fades. */
export const Dimmed: Story = {
  args: { isDimmed: true },
};

/**
 * A row with one panel open.
 *
 * The open avatar carries no mark of its own. The others drop to a
 * quarter opacity, and that is what says where the panel below belongs.
 */
export const RowWithAPanelOpen: Story = {
  render: () => (
    <div className="flex items-center gap-1 bg-white p-4">
      <FeedbackAvatar
        name="Giulia Rossi"
        colorClass={colorOf("1")}
        isDimmed
        onClick={() => {}}
      />
      <FeedbackAvatar
        name="Anna Weber"
        colorClass={colorOf("2")}
        hasRemark
        isOpen
        onClick={() => {}}
      />
      <FeedbackAvatar
        name="Marc Dubois"
        colorClass={colorOf("3")}
        isDimmed
        onClick={() => {}}
      />
    </div>
  ),
};
