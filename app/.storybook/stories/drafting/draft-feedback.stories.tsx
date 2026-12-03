import type { Meta, StoryObj } from "@storybook/react-vite";
import { Save } from "lucide-react";
import { useState } from "react";
import { expect, userEvent, waitFor, within } from "storybook/test";
import { DraftFeedbackFooter } from "../../../src/plugins/drafting/components/draft-feedback-footer";
import { EvaluationForm } from "../../../src/plugins/drafting/components/evaluation-form";
import { EvaluationPanel } from "../../../src/plugins/drafting/components/evaluation-panel";
import { ToolCallCard } from "../../../src/plugins/drafting/components/tool-uis";
import type { Feedback } from "../../../src/plugins/drafting/feedback";
import { colorOf, evaluation } from "./feedback-fixtures";

const meta = {
  title: "Drafting/Feedback/Draft evaluation",
  component: DraftFeedbackFooter,
  parameters: {
    layout: "padded",
  },
  args: {
    colorOf,
    previewUrl: "#preview",
    onSubmit: () => {},
  },
} satisfies Meta<typeof DraftFeedbackFooter>;

export default meta;
type Story = StoryObj<typeof meta>;

/** The save card the footer belongs to, as the transcript draws it. */
function SavedDraft({ children }: { children: React.ReactNode }) {
  return (
    <div className="max-w-[640px] bg-white p-4">
      <ToolCallCard
        icon={Save}
        label="Save draft"
        detail="Saved Draft 2.1 as an unpublished revision"
        status={{ type: "complete" }}
        className="my-0"
      >
        {children}
      </ToolCallCard>
    </div>
  );
}

/** Nobody has evaluated this draft, so the card offers the form. */
export const NoEvaluations: Story = {
  args: { entries: [] },
  render: (args) => (
    <SavedDraft>
      <DraftFeedbackFooter {...args} />
    </SavedDraft>
  ),
};

/** Two editors have evaluated, the reader among them. */
export const Evaluated: Story = {
  args: {
    entries: [
      evaluation("1", {
        quality: 4,
        issues: ["terminology"],
        remark: '"Shield" appears in every milestone line.',
      }),
      evaluation("3", { quality: 2, issues: ["accuracy", "layout"] }),
    ],
  },
  render: (args) => (
    <SavedDraft>
      <DraftFeedbackFooter {...args} />
    </SavedDraft>
  ),
};

/** Two other people have evaluated, and the reader has not. */
export const EvaluatedByOthers: Story = {
  args: {
    entries: [
      evaluation("2", { quality: 5, remark: "Ready to publish." }),
      evaluation("3", { quality: 2, issues: ["accuracy"] }),
    ],
  },
  render: (args) => (
    <SavedDraft>
      <DraftFeedbackFooter {...args} />
    </SavedDraft>
  ),
};

/** The empty form, as the "Give feedback" button opens it. */
export const Form: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <EvaluationForm onSubmit={() => {}} onSkip={() => {}} />
    </div>
  ),
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    const submit = canvas.getByRole("button", { name: /submit feedback/i });

    // The form needs a quality and at least one issue, so the submit
    // button stays disabled while either one is missing.
    await expect(submit).toBeDisabled();

    await userEvent.click(canvas.getByRole("button", { name: /4 out of 5/i }));
    await expect(submit).toBeDisabled();

    await userEvent.click(
      canvas.getByRole("checkbox", { name: /terminology/i }),
    );
    await waitFor(async () => {
      await expect(submit).toBeEnabled();
    });
  },
};

/** The form reopened by its author, carrying what they submitted. */
export const FormWithValues: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <EvaluationForm
        isUpdate
        initial={{
          quality: 4,
          issues: ["terminology", "layout"],
          remark: '"Shield" appears in every milestone line.',
        }}
        onSubmit={() => {}}
        onSkip={() => {}}
      />
    </div>
  ),
};

/** A submission the server refused, with the values kept. */
export const FormWithError: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <EvaluationForm
        initial={{ quality: 3, issues: ["accuracy"], remark: "" }}
        error="The feedback could not be saved. Try again."
        onSubmit={() => {}}
        onSkip={() => {}}
      />
    </div>
  ),
};

/** One evaluation read back, with the fields its author skipped left out. */
export const Panel: Story = {
  args: { entries: [] },
  render: () => (
    <div className="max-w-[640px] bg-white p-4">
      <EvaluationPanel
        entry={evaluation("3", {
          quality: 2,
          issues: ["accuracy", "layout"],
          remark:
            "The milestone dates do not match the programme we were briefed on.",
        })}
        colorClass={colorOf("3")}
      />
    </div>
  ),
};

/**
 * The whole footer, wired to local state.
 *
 * Give feedback, submit it, then click an avatar to read it back and the
 * pen to change it.
 */
export const Interactive: Story = {
  args: { entries: [] },
  render: function Interactive(args) {
    const [entries, setEntries] = useState<Feedback[]>([
      evaluation("3", { quality: 2, issues: ["accuracy"] }),
    ]);

    return (
      <SavedDraft>
        <DraftFeedbackFooter
          {...args}
          entries={entries}
          onSubmit={(values) =>
            setEntries((current) => [
              ...current.filter((entry) => !entry.own),
              evaluation("1", {
                quality: values.quality,
                issues: values.issues,
                remark: values.remark,
              }),
            ])
          }
        />
      </SavedDraft>
    );
  },
};
