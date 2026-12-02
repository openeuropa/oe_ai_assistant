/**
 * One avatar in the feedback row of a message or a draft card.
 *
 * The row shows at a glance who gave feedback, and each avatar is a button
 * that opens what its author wrote. We dim the other avatars instead of
 * ringing the open one, because a ring would crowd a 20px circle.
 */

import { UserAvatar } from "@/components/ui/user-avatar";

export interface FeedbackAvatarProps {
  /** The author's display name, shown on hover. */
  name: string;
  /** Background color class, from avatarColorClass(). */
  colorClass: string;
  /** The author wrote a remark, so the avatar gets a dot. */
  hasRemark?: boolean;
  /** This author's panel is the open one, reported as aria-expanded. */
  isOpen?: boolean;
  /** Another author's panel is open, so this avatar fades. */
  isDimmed?: boolean;
  /** Opens this author's panel, or closes it when it is open. */
  onClick: () => void;
}

/** The clickable avatar of one author's feedback. */
export function FeedbackAvatar({
  name,
  colorClass,
  hasRemark = false,
  isOpen = false,
  isDimmed = false,
  onClick,
}: FeedbackAvatarProps) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-expanded={isOpen}
      aria-label={`Feedback by ${name}`}
      className={`relative flex cursor-pointer rounded-full transition-opacity ${
        isDimmed ? "opacity-25" : "opacity-100"
      }`}
    >
      <UserAvatar name={name} colorClass={colorClass} size="xs" />

      {/* The dot saves the reader opening every avatar to find the
          remarks. */}
      {hasRemark && (
        <span
          aria-hidden="true"
          className="absolute -right-px -bottom-px h-[7px] w-[7px] rounded-full border-[1.5px] border-white bg-gray-900"
        />
      )}
    </button>
  );
}
