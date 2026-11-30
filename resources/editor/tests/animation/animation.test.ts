// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { enhanceAnimation, startAnimationInputs } from '../../src/animation/enhance';
import { carryChoices, issueSentences, namesFrom, previewCss, readAnimationData, sceneHtml, tooLongNotice } from '../../src/animation/scene';
import type { AnimationData, ParsedPaste } from '../../src/animation/types';
import type { WrapperWatch } from '../../src/shell/wrappers';

// The Animation field's input (docs/specs/ANIMATIONS.md): it enhances the field's paste box, which stays the fallback,
// previews the scene as the server reads it and gives each of its colours a Brand colour.

const CAPSULE = ':host {\n  display: block;\n}';
const LABELS = {
  paste: 'Paste the animation',
  pasteHelp: 'Its HTML and its <style> in one piece.',
  preview: 'Preview',
  colors: 'Colours',
  keep: 'Keep its colour',
  search: 'Search colours',
  description: 'Description',
  descriptionHelp: 'What it shows, for screen readers.',
  remove: 'Remove',
  issues: { script: 'Scripts are left out: a scene only draws.', external: 'Anything the scene would load from outside (files, fonts, url()) is left out.' },
  noColors: 'The scene sets its colours directly, so the Brand cannot stand in for them.',
  empty: 'Nothing in the paste can be shown.',
  tooLongPaste: 'The paste is {size} KB; an animation takes a paste of up to {limit} KB.',
  tooLongScene: 'Once cleaned, the scene is {size} KB; an animation keeps up to {limit} KB.',
  failed: 'The paste could not be read. Try again.',
};
const BRAND = [
  { slug: 'primary-600', label: '600', hex: '#4f46e5', group: 'Primary' },
  { slug: 'white', label: 'White', hex: '#ffffff', group: 'Colours' },
];
const SCENE: ParsedPaste = {
  html: '<div class="dot"></div>',
  css: '.fl-scene {\n  --ink: #2E55F5;\n}\n.dot {\n  background: var(--ink);\n}',
  colors: [{ var: '--ink', value: '#2E55F5' }],
  removed: [],
};

/**
 * @pre none.
 * @post Returns the input's data, holding the scene with --ink on primary-600, or nothing.
 */
function data(stored = true): AnimationData {
  return {
    value: stored ? { schema: 'fields-library-animation@1', html: SCENE.html, css: SCENE.css, colors: [{ var: '--ink', value: '#2E55F5', brand: 'primary-600' }], label: 'A dot' } : null,
    paste: stored ? `${SCENE.html}\n<style>\n${SCENE.css}\n</style>` : '',
    brandColors: BRAND,
    capsuleCss: CAPSULE,
    sceneClass: 'fl-scene',
    urls: { parse: 'https://cp.test/admin/fields-library/api/animation/parse' },
    csrfToken: 'token',
    labels: LABELS,
  };
}

/**
 * @pre none.
 * @post Returns a wrapper as AnimationField's template writes it in a Matrix block, attached to the body.
 */
function wrapper(input: AnimationData = data()): HTMLElement {
  const element = document.createElement('div');
  element.setAttribute('data-fl-animation-input', JSON.stringify(input));
  element.innerHTML = `<div class="fl-animation-input__fallback"><textarea id="fields-anim" name="fields[blocks][1][fields][animation][paste]">${input.paste.replace(/</g, '&lt;')}</textarea><input type="text" name="fields[blocks][1][fields][animation][label]" value="A dot"><input type="hidden" name="fields[blocks][1][fields][animation][colors][--ink]" value="primary-600"></div>`;
  document.body.append(element);
  return element;
}

/**
 * @pre none.
 * @post Returns the form fields of root that post, name => value.
 */
function posted(root: Element): Record<string, string> {
  return Object.fromEntries([...root.querySelectorAll<HTMLInputElement>('textarea, input')].filter((field) => !field.disabled).map((field) => [field.name, field.value]));
}

let watch: WrapperWatch | null = null;

afterEach(() => {
  watch?.stop();
  watch = null;
  document.body.innerHTML = '';
  vi.restoreAllMocks();
  vi.useRealTimers();
});

describe('scene', () => {
  it('names the input\'s fields under the paste box\'s base, and nothing for another name', () => {
    expect(namesFrom('fields[blocks][1][fields][animation][paste]')).toEqual({
      paste: 'fields[blocks][1][fields][animation][paste]',
      label: 'fields[blocks][1][fields][animation][label]',
      colors: 'fields[blocks][1][fields][animation][colors]',
    });
    expect(namesFrom('fields[animation]')).toBeNull();
  });

  it('reads the wrapper\'s data, and nothing that is malformed', () => {
    expect(readAnimationData(wrapper())?.urls.parse).toBe('https://cp.test/admin/fields-library/api/animation/parse');
    const broken = document.createElement('div');
    broken.setAttribute('data-fl-animation-input', '{"labels": {}}');
    expect(readAnimationData(broken)).toBeNull();
  });

  it('carries each colour\'s choice over to the paste\'s new colours, and drops the gone ones', () => {
    expect(carryChoices([{ var: '--ink', value: '#000' }, { var: '--new', value: '#fff' }], { '--ink': 'primary-600', '--gone': 'white' })).toEqual({ '--ink': 'primary-600', '--new': null });
  });

  it('previews each chosen colour by the Brand colour\'s value on the scene\'s root, after the capsule and the scene, the scene in its root', () => {
    expect(previewCss(CAPSULE, '.dot {}', 'fl-scene', { '--ink': 'primary-600', '--soft': null, '--gone': 'gone-500' }, BRAND)).toBe(`${CAPSULE}\n.dot {}\n.fl-scene {\n  --ink: #4f46e5;\n}`);
    expect(previewCss(CAPSULE, '.dot {}', 'fl-scene', { '--ink': null }, BRAND)).toBe(`${CAPSULE}\n.dot {}`);
    expect(sceneHtml('<div class="dot"></div>', 'fl-scene')).toBe('<div class="fl-scene"><div class="dot"></div></div>');
  });

  it('says how big a paste over its limit is, and its limit, in KB', () => {
    expect(tooLongNotice({ what: 'scene', bytes: 70_000, limit: 65_536 }, LABELS)).toBe('Once cleaned, the scene is 69 KB; an animation keeps up to 64 KB.');
    expect(tooLongNotice({ what: 'paste', bytes: 140_000, limit: 131_072 }, LABELS)).toBe('The paste is 137 KB; an animation takes a paste of up to 128 KB.');
  });

  it('says what did not pass in the report\'s sentences, a code with none as itself', () => {
    expect(issueSentences(['script', 'external', 'smil'], LABELS.issues)).toEqual([LABELS.issues.script, LABELS.issues.external, 'smil']);
    expect(issueSentences([], LABELS.issues)).toEqual([]);
  });
});

describe('the input', () => {
  it('hides and disables the fallback and posts the stored scene under Craft\'s names', async () => {
    const element = wrapper();
    watch = startAnimationInputs(document.body);
    await flushPromises();

    expect(watch.apps.size).toBe(1);
    expect((element.querySelector('.fl-animation-input__fallback') as HTMLElement).style.display).toBe('none');
    expect(posted(element)).toEqual({
      'fields[blocks][1][fields][animation][paste]': data().paste,
      'fields[blocks][1][fields][animation][colors][--ink]': 'primary-600',
      'fields[blocks][1][fields][animation][label]': 'A dot',
    });
    expect(element.querySelector('textarea:not([disabled])')?.id).toBe('fields-anim');
  });

  it('previews the scene in a shadow root, its chosen colour by the Brand\'s value', async () => {
    const element = wrapper();
    watch = startAnimationInputs(document.body);
    await flushPromises();

    const shadow = element.querySelector<HTMLElement>('.fl-an__stage')?.shadowRoot;
    expect(shadow?.querySelector('.fl-scene > .dot')).not.toBeNull();
    expect(shadow?.querySelector('style')?.textContent).toContain('--ink: #4f46e5;');
  });

  it('reads a new paste through the server once typing pauses, and lists its colours to keep or choose', async () => {
    vi.useFakeTimers();
    const fetch = vi.spyOn(window, 'fetch').mockResolvedValue(new Response(JSON.stringify({ ok: true, data: { ...SCENE, colors: [{ var: '--ink', value: '#2E55F5' }, { var: '--soft', value: '#E2E8FF' }], removed: ['script'] } })));
    const element = wrapper(data(false));
    watch = startAnimationInputs(document.body);
    await flushPromises();
    expect(element.querySelector('.fl-an__stage')).toBeNull();

    const box = element.querySelector<HTMLTextAreaElement>('textarea:not([disabled])') as HTMLTextAreaElement;
    box.value = '<div class="dot"></div><script>x()</script><style>:root { --ink: #2E55F5; --soft: #E2E8FF; }</style>';
    box.dispatchEvent(new Event('input'));
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();

    expect(fetch).toHaveBeenCalledTimes(1);
    const [url, init] = fetch.mock.calls[0] as [string, RequestInit];
    expect(url).toBe('https://cp.test/admin/fields-library/api/animation/parse');
    expect(JSON.parse(init.body as string)).toEqual({ paste: box.value });
    expect((init.headers as Record<string, string>)['X-CSRF-Token']).toBe('token');
    expect([...element.querySelectorAll('.fl-an__report li')].map((li) => li.textContent)).toEqual([LABELS.issues.script]);
    expect([...element.querySelectorAll('.fl-an__var')].map((code) => code.textContent)).toEqual(['--ink', '--soft']);
    expect(posted(element)['fields[blocks][1][fields][animation][colors][--soft]']).toBe('');
  });

  it('says a scene that lists no colour cannot take the Brand\'s', async () => {
    vi.useFakeTimers();
    vi.spyOn(window, 'fetch').mockResolvedValue(new Response(JSON.stringify({ ok: true, data: { html: '<div class="a"></div>', css: '.a { color: red; }', colors: [], removed: [] } })));
    const element = wrapper(data(false));
    watch = startAnimationInputs(document.body);
    await flushPromises();
    const box = element.querySelector<HTMLTextAreaElement>('textarea:not([disabled])') as HTMLTextAreaElement;
    box.value = '<div class="a"></div><style>.a { color: red; }</style>';
    box.dispatchEvent(new Event('input'));
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();

    expect([...element.querySelectorAll('.fl-an__report li')].map((li) => li.textContent)).toEqual([LABELS.noColors]);
  });

  it('says a paste that keeps nothing cannot be shown, one over its limit how big it is, and one the server cannot read failed', async () => {
    vi.useFakeTimers();
    const fetch = vi.spyOn(window, 'fetch').mockResolvedValueOnce(new Response(JSON.stringify({ ok: true, data: { html: '', css: '', colors: [], removed: ['script'] } })));
    const element = wrapper(data(false));
    watch = startAnimationInputs(document.body);
    await flushPromises();
    const box = element.querySelector<HTMLTextAreaElement>('textarea:not([disabled])') as HTMLTextAreaElement;

    box.value = '<script>x()</script>';
    box.dispatchEvent(new Event('input'));
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
    expect(element.querySelector('.fl-an__notice')?.textContent).toBe(LABELS.empty);

    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ ok: true, data: { html: '', css: '', colors: [], removed: [], tooLong: { what: 'scene', bytes: 70_000, limit: 65_536 } } })));
    box.value = '<div class="huge"></div>';
    box.dispatchEvent(new Event('input'));
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
    expect(element.querySelector('.fl-an__notice')?.textContent).toBe('Once cleaned, the scene is 69 KB; an animation keeps up to 64 KB.');

    fetch.mockResolvedValueOnce(new Response('<html>login</html>', { status: 403 }));
    box.value = '<div class="a"></div>';
    box.dispatchEvent(new Event('input'));
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
    expect(element.querySelector('[role="alert"]')?.textContent).toBe(LABELS.failed);
  });

  it('removes the scene and its description', async () => {
    const element = wrapper();
    watch = startAnimationInputs(document.body);
    await flushPromises();

    element.querySelector<HTMLButtonElement>('.fl-an__remove')?.click();
    await flushPromises();

    expect(element.querySelector('.fl-an__stage')).toBeNull();
    expect(posted(element)).toEqual({ 'fields[blocks][1][fields][animation][paste]': '' });
  });

  it('leaves a wrapper without a paste box or data as it is, and restores the fallback when it stops', async () => {
    const element = wrapper();
    const bare = document.createElement('div');
    bare.setAttribute('data-fl-animation-input', JSON.stringify(data()));
    expect(enhanceAnimation(bare)).toBeNull();

    watch = startAnimationInputs(document.body);
    await flushPromises();
    watch.stop();
    watch = null;

    expect(element.querySelector('.fl-animation-input__app')).toBeNull();
    expect((element.querySelector('.fl-animation-input__fallback') as HTMLElement).style.display).toBe('');
    expect(element.querySelector('textarea')?.id).toBe('fields-anim');
    expect(Object.keys(posted(element))).toHaveLength(3);
  });
});
