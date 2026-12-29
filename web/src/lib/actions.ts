'use server';

import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { ApiError, apiFetch, readJson } from '@/lib/api/client';
import { LOCALES } from '@/lib/i18n/messages';
import { getToken, LOCALE_COOKIE, TOKEN_COOKIE } from '@/lib/preferences';

export async function setLocale(formData: FormData) {
  const value = formData.get('locale');
  if (typeof value !== 'string' || !(LOCALES as readonly string[]).includes(value)) return;
  (await cookies()).set(LOCALE_COOKIE, value, { sameSite: 'lax', httpOnly: true });
}

/** 画面には理由の区分だけを返し、API の応答の中身は渡さない */
export type LoginState = {
  error: 'invalid' | 'unavailable';
  email: string;
} | null;

/** POST /api/users/login */
export async function login(_previous: LoginState, formData: FormData): Promise<LoginState> {
  const email = String(formData.get('email') ?? '');
  const password = String(formData.get('password') ?? '');
  let token: unknown;
  try {
    const response = await apiFetch('/api/users/login', {
      method: 'POST',
      body: { email, password },
    });
    if (response.status === 401 || response.status === 422) return { error: 'invalid', email };
    if (!response.ok) return { error: 'unavailable', email };
    token = ((await readJson(response)) as { token?: unknown } | null)?.token;
  } catch (error) {
    if (!(error instanceof ApiError)) throw error;
    return { error: 'unavailable', email };
  }
  if (typeof token !== 'string' || !token) return { error: 'unavailable', email };

  (await cookies()).set(TOKEN_COOKIE, token, {
    httpOnly: true,
    sameSite: 'lax',
    secure: process.env.NODE_ENV === 'production',
  });
  redirect('/jobs');
}

/** POST /api/users/logout */
export async function logout() {
  const token = await getToken();
  if (token) {
    try {
      await apiFetch('/api/users/logout', { method: 'POST', token });
    } catch (error) {
      /** API に接続できなくても、このブラウザはログアウトさせる */
      if (!(error instanceof ApiError)) throw error;
    }
  }
  (await cookies()).delete(TOKEN_COOKIE);
  redirect('/jobs');
}
