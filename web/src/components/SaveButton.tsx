'use client';

import { useSyncExternalStore } from 'react';
import styles from './JobList.module.css';

/** 保存 API がないため、ブラウザの localStorage にだけ保存する */
const STORAGE_KEY = 'gjob-saved';
const listeners = new Set<() => void>();

function subscribe(listener: () => void) {
  listeners.add(listener);
  window.addEventListener('storage', listener);
  return () => {
    listeners.delete(listener);
    window.removeEventListener('storage', listener);
  };
}

function savedIds(): number[] {
  try {
    const value: unknown = JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? '[]');
    return Array.isArray(value) ? value.filter((id) => typeof id === 'number') : [];
  } catch {
    return [];
  }
}

function toggle(id: number) {
  const ids = savedIds();
  const next = ids.includes(id) ? ids.filter((value) => value !== id) : [...ids, id];
  window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
  listeners.forEach((listener) => listener());
}

export function SaveButton({ id, save, saved }: { id: number; save: string; saved: string }) {
  const isSaved = useSyncExternalStore(
    subscribe,
    () => savedIds().includes(id),
    () => false,
  );
  return (
    <button type="button" className={styles.save} aria-pressed={isSaved} onClick={() => toggle(id)}>
      {isSaved ? saved : save}
    </button>
  );
}
