/**
 * Grip dots shown on a drag handle.
 *
 * Drawn as plain dots rather than an icon: at this size a stroked icon
 * renders too faint to read as a control. The parent handle carries the
 * group class the hover colour comes from.
 */
export function ResizeDots() {
  return (
    <span aria-hidden="true" className="flex flex-col items-center gap-[3px]">
      <span className="size-[3px] rounded-full bg-gray-500 group-hover:bg-blue-600" />
      <span className="size-[3px] rounded-full bg-gray-500 group-hover:bg-blue-600" />
      <span className="size-[3px] rounded-full bg-gray-500 group-hover:bg-blue-600" />
    </span>
  );
}
