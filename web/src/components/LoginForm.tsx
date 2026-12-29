'use client';

import { useActionState } from 'react';
import { login } from '@/lib/actions';
import type { Messages } from '@/lib/i18n/messages';
import styles from './LoginForm.module.css';
import ui from './ui.module.css';

export function LoginForm({ t }: { t: Messages }) {
  const [state, action, pending] = useActionState(login, null);
  return (
    <form action={action} className={`${ui.pad} ${styles.form}`}>
      {state && (
        <p role="alert" className={styles.error}>
          {state.error === 'invalid' ? t.login_failed : t.login_unavailable}
        </p>
      )}
      <label>
        {t.email}
        <input
          type="email"
          name="email"
          autoComplete="username"
          defaultValue={state?.email}
          required
        />
      </label>
      <label>
        {t.password}
        <input type="password" name="password" autoComplete="current-password" required />
      </label>
      <button type="submit" className={ui.btnBlock} disabled={pending}>
        {t.login}
      </button>
    </form>
  );
}
