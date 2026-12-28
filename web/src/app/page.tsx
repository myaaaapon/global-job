import { redirect } from 'next/navigation';

/** ホーム画面は未実装のため、求人検索へ移す */
export default function Home() {
  redirect('/jobs');
}
