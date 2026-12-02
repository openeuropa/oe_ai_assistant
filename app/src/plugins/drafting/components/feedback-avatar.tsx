/**
 * The avatar of one feedback, in a row under a message or a draft card.
 *
 * The row says at a glance who rated and how, so each avatar is a button
 * that opens what its author wrote. A ring around the open one would crowd
 * a 20px circle, so the others fade instead, which says the same thing in
 * the space there is.
 */

import { UserAvatar } from "@/components/ui/user-avatar";

export interface FeedbackAvatarProps {
  /** The author's display name, shown on hover. */
  name: string;
  /** Background color class, from avatarColorClass(). */
  colorClass: string;
  /** The author wrote a remark, which the dot announces. */
  hasRemark?: boolean;
  /** This avatar's panel is the one open, which its neighbours fade for. */
  isOpen?: boolean;
  /** Another avatar of the same message has its panel open. */
  isDimmed?: boolean;
  /** Opens this author's panel, or closes it when it is open. */
  onClick: () => void;
}

/** One clickable avatar, with the dot of a remark and the open state. */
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

      {/* A reader looking for what people wrote would otherwise open every
          avatar to find out which ones carry a remark. */}
      {hasRemark && (
        <span
          aria-hidden="true"
          className="absolute -right-px -bottom-px h-[7px] w-[7px] rounded-full border-[1.5px] border-white bg-gray-900"
        />
      )}
    </button>
  );
}
