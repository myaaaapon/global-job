/**
 * 画面が未実装のリンク。href を持たせず、押しても何も起きないことをカーソルと説明で示す。
 */
export function PendingLink({
  title,
  className,
  children,
}: {
  /** ホバーで出す説明 */
  title: string;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <a role="link" aria-disabled="true" title={title} className={className}>
      {children}
    </a>
  );
}
