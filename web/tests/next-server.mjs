/** テストから Next.js のサーバーを起動する */
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { createServer } from 'node:net';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = fileURLToPath(new URL('..', import.meta.url));

export const freePort = () =>
  new Promise((resolve) => {
    const server = createServer().listen(0, () => {
      const { port } = server.address();
      server.close(() => resolve(port));
    });
  });

/** 起動の確認には、API を呼ばないログインの画面を使う */
export async function withServer(command, apiUrl, run) {
  const port = await freePort();
  const next = join(ROOT, 'node_modules/next/dist/bin/next');
  const server = spawn(process.execPath, [next, command, '-p', String(port)], {
    cwd: ROOT,
    env: { ...process.env, NEXT_TELEMETRY_DISABLED: '1', API_URL: apiUrl },
    stdio: 'ignore',
  });
  const base = `http://localhost:${port}`;
  try {
    for (let i = 0; ; i++) {
      assert.ok(i < 300 && server.exitCode === null, `next ${command} が起動しません`);
      if (await fetch(`${base}/login`).catch(() => null)) break;
      await new Promise((resolve) => setTimeout(resolve, 200));
    }
    await run(base);
  } finally {
    server.kill();
  }
}

export async function get(url, headers = {}) {
  const response = await fetch(url, { headers });
  return { ok: response.ok, status: response.status, body: await response.text() };
}
