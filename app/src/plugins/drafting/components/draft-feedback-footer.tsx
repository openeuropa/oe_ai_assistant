/**
 * The feedback row inside the card that confirms a saved draft.
 *
 * It offers the form to a reader who has not evaluated the draft yet, and
 * shows an avatar for everyone who has. Clicking an avatar reads that
 * evaluation back.
 */

import { ExternalLink, Sparkles } from "lucide-react";
import { useState } from "react";
import type { Feedback } from "../feedback";
import { orderFeedback, ownFeedback } from "../feedback";
import type { EvaluationValues } from "./evaluation-form";
import { EvaluationForm } from "./evaluation-form";
import { EvaluationPanel } from "./evaluation-panel";
import { FeedbackAvatar } from "./feedback-avatar";

export interface DraftFeedbackFooterProps {
  /** The evaluations of this draft the reader may see. */
  entries: Feedback[];
  /** The color class of an author, from avatarColorClass(). */
  colorOf: (userId: string) => string;
  /** Where the saved revision can be previewed, when the save returns one. */
  previewUrl?: string;
  /**
   * Saves the evaluation of the current user, and answers whether the
   * site took it. The form stays open on a refusal, with what the editor
   * wrote still in it.
   */
  onSubmit: (values: EvaluationValues) => Promise<boolean> | boolean;
  /** A request is in flight. */
  isSaving?: boolean;
  /** What went wrong with the last request. */
  error?: string;
}

/** The "Give feedback" button, the avatars, and whatever they open. */
export function DraftFeedbackFooter({
  entries,
  colorOf,
  previewUrl,
  onSubmit,
  isSaving = false,
  error,
}: DraftFeedbackFooterProps) {
  // One panel at a time, and the form takes the place of the panel on the
  // reader's own evaluation.
  const [openUserId, setOpenUserId] = useState<string | null>(null);
  const [isEditing, setIsEditing] = useState(false);

  const own = ownFeedback(entries);
  const avatars = orderFeedback(entries);
  const open = entries.find((entry) => entry.userId === openUserId);

  /** Opens the panel of an author, or closes the one already open. */
  const toggle = (userId: string) => {
    // Nothing but the form holds what the editor typed, so closing it
    // throws those words away. A click on an avatar only moves the panel
    // and leaves the form open.
    setOpenUserId(openUserId === userId ? null : userId);
  };

  /** Opens the form, empty or on what the reader submitted before. */
  const give = () => {
    setOpenUserId(own?.userId ?? null);
    setIsEditing(true);
  };

  return (
    <>
      <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-2">
        <span className="inline-flex items-center gap-0.5">
          {previewUrl && (
            <a
              href={previewUrl}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center gap-1.5 rounded-md px-1.5 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50"
            >
              <ExternalLink size={14} />
              Open preview
            </a>
          )}
          <button
            type="button"
            onClick={give}
            className="inline-flex cursor-pointer items-center gap-1.5 rounded-md px-1.5 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50"
          >
            <Sparkles size={14} />
            {own ? "Edit feedback" : "Give feedback"}
          </button>
        </span>

        {avatars.length > 0 && (
          <>
            <span className="text-xs text-gray-400">Evaluated by</span>
            <span className="inline-flex items-center gap-1">
              {avatars.map((entry) => (
                <FeedbackAvatar
                  key={entry.id}
                  name={entry.userName}
                  colorClass={colorOf(entry.userId)}
                  hasRemark={Boolean(entry.remark)}
                  isOpen={openUserId === entry.userId}
                  isDimmed={openUserId !== null && openUserId !== entry.userId}
                  onClick={() => toggle(entry.userId)}
                />
              ))}
            </span>
          </>
        )}
      </div>

      {isEditing && (
        <EvaluationForm
          initial={
            own && {
              quality: own.quality,
              issues: own.issues ?? [],
              remark: own.remark ?? "",
            }
          }
          isUpdate={Boolean(own)}
          isSaving={isSaving}
          error={error}
          onSubmit={async (values) => {
            // The form keeps the editor's words while the request runs,
            // and keeps them if it fails.
            if (await onSubmit(values)) {
              setIsEditing(false);
              setOpenUserId(null);
            }
          }}
          onSkip={() => {
            setIsEditing(false);
            setOpenUserId(null);
          }}
        />
      )}

      {open && !(isEditing && open.own) && (
        <EvaluationPanel
          entry={open}
          colorClass={colorOf(open.userId)}
          onEdit={() => setIsEditing(true)}
        />
      )}
    </>
  );
}
