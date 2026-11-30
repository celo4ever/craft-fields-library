/** Preset handle rules (P2 §8.1, E3, N12): kebab case, at most 64 characters, unique per component. */

export const HANDLE_PATTERN = /^[a-z][a-z0-9-]*$/;

export const HANDLE_MAX = 64;

export const NAME_MAX = 255;

/**
 * @pre none.
 * @post Returns text as a handle: accents folded, lower case, runs of other characters as one '-',
 *       trimmed, a leading digit prefixed with 'p-', at most HANDLE_MAX characters; '' when nothing is left.
 */
export function slugify(text: string): string {
  let slug = text
    .normalize('NFKD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');
  if (/^[0-9]/.test(slug)) {
    slug = `p-${slug}`;
  }
  return slug.slice(0, HANDLE_MAX).replace(/-+$/, '');
}

/**
 * @pre base is a handle (or '').
 * @post Returns base, or `<base>-<n>` with the smallest n >= 2, that taken does not hold, trimmed to fit
 *       HANDLE_MAX; 'preset' stands in for an empty base.
 */
export function freeHandle(base: string, taken: Iterable<string>): string {
  const used = new Set(taken);
  const root = (base === '' ? 'preset' : base).slice(0, HANDLE_MAX).replace(/-+$/, '');
  let candidate = root;
  for (let n = 2; used.has(candidate); n++) {
    const suffix = `-${n}`;
    candidate = `${root.slice(0, HANDLE_MAX - suffix.length).replace(/-+$/, '')}${suffix}`;
  }
  return candidate;
}

/**
 * @pre none.
 * @post Returns why handle cannot be saved, or null: empty, too long, not kebab case, or taken (a handle
 *       in taken other than own, the preset's current handle).
 */
export function handleProblem(handle: string, taken: Iterable<string>, own: string | null = null): string | null {
  if (handle === '') {
    return 'Enter a handle.';
  }
  if (handle.length > HANDLE_MAX) {
    return `Use at most ${HANDLE_MAX} characters.`;
  }
  if (!HANDLE_PATTERN.test(handle)) {
    return 'Use lower-case letters, digits and hyphens, starting with a letter.';
  }
  for (const other of taken) {
    if (other === handle && other !== own) {
      return 'Another preset of this component already uses this handle.';
    }
  }
  return null;
}

/**
 * @pre none.
 * @post Returns why name cannot be saved (blank or longer than NAME_MAX), or null.
 */
export function nameProblem(name: string): string | null {
  if (name.trim() === '') {
    return 'Enter a name.';
  }
  return name.trim().length > NAME_MAX ? `Use at most ${NAME_MAX} characters.` : null;
}
