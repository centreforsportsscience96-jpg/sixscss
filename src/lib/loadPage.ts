/**
 * Pages are separate files whose names change with every release. A tab opened before a release asks for files that no
 * longer exist, so the page cannot open until the tab is reloaded: do that automatically, once.
 */
const RELOADED_AT = 'sixs_reloaded_for_update_at';
/** A second failure this soon means reloading did not help: show the error instead of looping. */
const RETRY_AFTER_MS = 30_000;

export function isMissingPageFile(error: unknown): boolean {
  const message = String((error as any)?.message || error || '');
  // Chrome/Edge, Firefox, Safari, Vite's own CSS loader
  return /dynamically imported module|importing a module script failed|unable to preload css/i.test(message);
}

export interface ReloadTools {
  storage: Pick<Storage, 'getItem' | 'setItem'>;
  online: boolean;
  now: number;
  beforeReload: () => Promise<unknown>;
  reload: () => void;
}

export async function loadPage<T>(loader: () => Promise<T>, tools: () => ReloadTools): Promise<T> {
  try {
    return await loader();
  } catch (error) {
    if (!isMissingPageFile(error)) throw error;
    const { storage, online, now, beforeReload, reload } = tools();
    if (!online) throw error;
    try {
      if (now - Number(storage.getItem(RELOADED_AT) || 0) < RETRY_AFTER_MS) throw error;
      storage.setItem(RELOADED_AT, String(now));
    } catch {
      throw error; // without storage a reload loop could not be stopped
    }
    // Finish saving first, but never hang on it
    await Promise.race([beforeReload().catch(() => undefined), new Promise((done) => setTimeout(done, 5000))]);
    reload();
    return new Promise<T>(() => undefined); // keep "Loading view..." until the reload happens
  }
}
