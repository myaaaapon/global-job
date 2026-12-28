'use server';

import { cookies } from 'next/headers';
import { LOCALES } from '@/lib/i18n/messages';
import { LOCALE_COOKIE, VIEWERS, VIEWER_COOKIE } from '@/lib/preferences';

async function remember(
  name: string,
  value: FormDataEntryValue | null,
  allowed: readonly string[],
) {
  if (typeof value !== 'string' || !allowed.includes(value)) return;
  (await cookies()).set(name, value, { sameSite: 'lax', httpOnly: true });
}

export async function setLocale(formData: FormData) {
  await remember(LOCALE_COOKIE, formData.get('locale'), LOCALES);
}

export async function setViewer(formData: FormData) {
  await remember(VIEWER_COOKIE, formData.get('viewer'), VIEWERS);
}
