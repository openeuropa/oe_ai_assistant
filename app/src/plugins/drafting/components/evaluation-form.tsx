/**
 * The form that evaluates a draft the session saved.
 *
 * It opens inline under the save card, not in a dialog, so the editor can
 * still see the draft in the artifact pane while they judge it. Every field
 * is optional on its own, and a submission with nothing in it is refused.
 */

import { Sparkles, Star } from "lucide-react";
import { useId, useState } from "react";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import type { FeedbackIssue } from "../feedback";
import {
  FEEDBACK_ISSUES,
  hasEvaluationValues,
  REMARK_MAX_LENGTH,
} from "../feedback";

/** What the editor filled in. */
export interface EvaluationValues {
  /** The overall quality, 1 to 5. Undefined when no star is chosen. */
  quality?: number;
  /** The keys of the issues the editor ticked. */
  issues: FeedbackIssue[];
  /** Anything else about the draft. */
  remark: string;
}

export interface EvaluationFormProps {
  /** The values to start from, when the editor reopens their evaluation. */
  initial?: EvaluationValues;
  /** The editor already evaluated, so the button reads "Update feedback". */
  isUpdate?: boolean;
  /** A request is in flight. */
  isSaving?: boolean;
  /** What went wrong with the last request. */
  error?: string;
  /** Sends the evaluation. The form closes only when the caller lets it. */
  onSubmit: (values: EvaluationValues) => Promise<void> | void;
  /** Closes the form and records nothing. */
  onSkip: () => void;
}

/** The five stars, filled up to the one the editor picked. */
function Stars({
  quality,
  onPick,
}: {
  quality: number | undefined;
  onPick: (quality: number) => void;
}) {
  return (
    <fieldset className="ml-auto inline-flex gap-1.5 border-0 p-0">
      <legend className="sr-only">Overall quality</legend>
      {[1, 2, 3, 4, 5].map((value) => {
        const isOn = quality !== undefined && value <= quality;

        return (
          <button
            key={value}
            type="button"
            onClick={() => onPick(value)}
            aria-label={`${value} out of 5`}
            aria-pressed={quality === value}
            className={`cursor-pointer p-0.5 transition-colors hover:text-amber-400 ${
              isOn ? "text-amber-500" : "text-gray-300"
            }`}
          >
            <Star size={22} className={isOn ? "fill-current" : undefined} />
          </button>
        );
      })}
    </fieldset>
  );
}

/** Stars, issues, remark, and the two buttons that end the form. */
export function EvaluationForm({
  initial,
  isUpdate = false,
  isSaving = false,
  error,
  onSubmit,
  onSkip,
}: EvaluationFormProps) {
  const [quality, setQuality] = useState(initial?.quality);
  const [issues, setIssues] = useState<FeedbackIssue[]>(initial?.issues ?? []);
  const [remark, setRemark] = useState(initial?.remark ?? "");
  const [isEmpty, setIsEmpty] = useState(false);
  // Two save cards can stand open in one session, each with its own form.
  // A fixed id on the remark field would then point one label at the
  // field of the other card.
  const remarkId = useId();

  const values = { quality, issues, remark };

  /** Adds or removes one issue. */
  const toggleIssue = (key: FeedbackIssue) => {
    setIssues((current) =>
      current.includes(key)
        ? current.filter((issue) => issue !== key)
        : [...current, key],
    );
  };

  /** Sends the evaluation, or reports that there is nothing to send. */
  const submit = () => {
    if (!hasEvaluationValues(values)) {
      setIsEmpty(true);

      return;
    }
    setIsEmpty(false);
    void onSubmit({ ...values, remark: remark.trim() });
  };

  return (
    <div className="mt-2 rounded-lg border border-gray-200 bg-white p-4">
      <div className="flex items-start gap-3">
        <Sparkles size={22} className="mt-0.5 shrink-0 text-blue-600" />
        <div>
          <h4 className="text-base font-semibold text-gray-900">
            Evaluate the AI-generated content
          </h4>
          <p className="mt-0.5 text-sm text-gray-500">
            Help us improve future generations. All fields are optional.
          </p>
        </div>
      </div>

      <div className="mt-3 flex flex-wrap items-center gap-3">
        <span className="text-sm font-semibold text-gray-700">
          Overall quality
        </span>
        <Stars quality={quality} onPick={setQuality} />
      </div>

      <fieldset className="mt-6">
        <legend className="text-sm font-semibold text-gray-700">
          Issues encountered{" "}
          <span className="font-normal text-gray-500">
            (select all that apply)
          </span>
        </legend>
        <div className="mt-2 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
          {FEEDBACK_ISSUES.map((issue) => (
            <label
              key={issue.key}
              className="flex cursor-pointer items-start gap-2 text-sm text-gray-700"
            >
              <input
                type="checkbox"
                checked={issues.includes(issue.key)}
                onChange={() => toggleIssue(issue.key)}
                className="mt-0.5 h-4 w-4 cursor-pointer accent-blue-700"
              />
              {issue.label}
            </label>
          ))}
        </div>
      </fieldset>

      <div className="mt-4">
        <label
          htmlFor={remarkId}
          className="mb-2 block text-sm font-semibold text-gray-700"
        >
          Additional feedback{" "}
          <span className="font-normal text-gray-500">(optional)</span>
        </label>
        <Textarea
          id={remarkId}
          value={remark}
          maxLength={REMARK_MAX_LENGTH}
          placeholder="Anything else we should know?"
          onChange={(event) => setRemark(event.target.value)}
          className="min-h-16 text-sm text-gray-900"
        />
      </div>

      <div className="mt-3 flex items-center gap-2">
        <span className="text-xs tabular-nums text-gray-400">
          {remark.length} / {REMARK_MAX_LENGTH}
        </span>
        <span className="ml-auto flex gap-2">
          <Button
            variant="outline"
            size="sm"
            className="cursor-pointer"
            disabled={isSaving}
            onClick={onSkip}
          >
            Skip
          </Button>
          <Button
            size="sm"
            className="cursor-pointer"
            disabled={isSaving}
            onClick={submit}
          >
            {isSaving
              ? "Saving"
              : isUpdate
                ? "Update feedback"
                : "Submit feedback"}
          </Button>
        </span>
      </div>

      {(isEmpty || error) && (
        <p role="alert" className="mt-2 text-right text-xs text-red-700">
          {error ?? "Give a rating, an issue or a remark before submitting."}
        </p>
      )}
    </div>
  );
}
