/**
 * The panel that opens under a saved draft, holding one evaluation.
 *
 * It reads the quality, the issues and the remark back as the author left
 * them, and skips the fields they did not fill in. The pen in the corner
 * swaps the panel for the form, and only its author gets it.
 */

import { Pencil, Star } from "lucide-react";
import { UserAvatar } from "@/components/ui/user-avatar";
import type { Feedback } from "../feedback";
import { FEEDBACK_ISSUES } from "../feedback";
import { formatDraftDateShort } from "../format-draft-date";

export interface EvaluationPanelProps {
  /** The evaluation this panel shows. */
  entry: Feedback;
  /** Background color class of the author, from avatarColorClass(). */
  colorClass: string;
  /** Opens the form on the author's own evaluation. */
  onEdit?: () => void;
}

/** The quality as five stars, filled up to the one the author picked. */
function QualityStars({ quality }: { quality: number }) {
  return (
    <span className="inline-flex gap-0.5">
      <span className="sr-only">{quality} out of 5</span>
      {[1, 2, 3, 4, 5].map((value) => (
        <Star
          key={value}
          size={14}
          className={
            value <= quality ? "fill-current text-amber-500" : "text-gray-300"
          }
        />
      ))}
    </span>
  );
}

/** The label of an issue key, or the key when FEEDBACK_ISSUES has none. */
function issueLabel(key: string): string {
  return FEEDBACK_ISSUES.find((issue) => issue.key === key)?.label ?? key;
}

/** One evaluation, read-only. */
export function EvaluationPanel({
  entry,
  colorClass,
  onEdit,
}: EvaluationPanelProps) {
  const issues = entry.issues ?? [];

  return (
    <div className="mt-2 rounded-lg border border-gray-200 bg-gray-50 p-3">
      <div className="flex items-center gap-2">
        <UserAvatar name={entry.userName} colorClass={colorClass} size="xs" />
        <span className="text-sm font-semibold text-gray-900">
          {entry.own ? "Your evaluation" : entry.userName}
        </span>

        <span className="ml-auto flex items-center gap-2">
          {entry.own && (
            <button
              type="button"
              onClick={onEdit}
              aria-label="Edit your evaluation"
              className="cursor-pointer rounded-md p-1 text-gray-400 hover:bg-gray-200 hover:text-gray-700"
            >
              <Pencil size={14} />
            </button>
          )}
          <span className="text-xs text-gray-400">
            {formatDraftDateShort(new Date(entry.updatedAt))}
          </span>
        </span>
      </div>

      <dl className="mt-2 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm">
        {entry.quality !== undefined && (
          <>
            <dt className="text-gray-500">Overall quality</dt>
            <dd className="m-0">
              <QualityStars quality={entry.quality} />
            </dd>
          </>
        )}
        {issues.length > 0 && (
          <>
            <dt className="text-gray-500">Issues</dt>
            <dd className="m-0 text-gray-700">
              <ul className="list-none space-y-0.5 p-0">
                {issues.map((issue) => (
                  <li key={issue}>{issueLabel(issue)}</li>
                ))}
              </ul>
            </dd>
          </>
        )}
        {entry.remark && (
          <>
            <dt className="text-gray-500">Remark</dt>
            <dd className="m-0 leading-relaxed text-gray-700">
              {entry.remark}
            </dd>
          </>
        )}
      </dl>
    </div>
  );
}
