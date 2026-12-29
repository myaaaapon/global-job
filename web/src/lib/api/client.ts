/** API への HTTP の呼び出し。トークンを扱うため、サーバーでだけ読み込む */

import 'server-only';

const TIMEOUT_MS = 10_000;

/** API に接続できないか、想定外の応答が返った。status は応答がなければ null */
export class ApiError extends Error {
  constructor(readonly status: number | null) {
    super(`API の呼び出しに失敗しました (${status ?? '応答なし'})`);
  }
}

type Options = {
  method?: 'GET' | 'POST';
  token?: string;
  body?: Record<string, string>;
};

/** 応答のステータスは呼び出し側が確かめる */
export async function apiFetch(path: string, { method = 'GET', token, body }: Options = {}) {
  const base = (process.env.API_URL || 'http://localhost:8000').replace(/\/+$/, '');
  try {
    return await fetch(`${base}${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(body && { 'Content-Type': 'application/json' }),
        ...(token && { Authorization: `Bearer ${token}` }),
      },
      body: body && JSON.stringify(body),
      cache: 'no-store',
      signal: AbortSignal.timeout(TIMEOUT_MS),
    });
  } catch {
    throw new ApiError(null);
  }
}

export async function readJson(response: Response): Promise<unknown> {
  try {
    return await response.json();
  } catch {
    throw new ApiError(response.status);
  }
}
