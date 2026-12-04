// The page actions of a TemplateField input (docs/specs/PAGE-TEMPLATES.md §4.6): each button posts its action to the CP and
// reloads the page once it ran, or shows why it did not. An action that ran with a warning left the page as it was
// (a template made from a page with hidden Sections, the page left free): the warning shows and the page stays.
document.addEventListener('click', async (event) => {
  const button = event.target instanceof Element ? event.target.closest('[data-fl-page-action]') : null;
  const box = button?.closest('[data-urls]');
  if (!button || !box) {
    return;
  }
  const action = button.getAttribute('data-fl-page-action');
  const confirmation = button.getAttribute('data-confirm');
  if (confirmation && !window.confirm(confirmation)) {
    return;
  }
  const body = action === 'link'
    ? { template: box.querySelector('[data-fl-page-template-choice]')?.value ?? '' }
    : action === 'template' ? { name: box.querySelector('[data-fl-page-template-name]')?.value ?? '' } : {};
  button.disabled = true;
  try {
    const response = await fetch(JSON.parse(box.getAttribute('data-urls'))[action], {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': Craft.csrfTokenValue },
      body: JSON.stringify(body),
    });
    const envelope = await response.json();
    if (envelope.ok && (envelope.warnings ?? []).length > 0) {
      Craft.cp.displayNotice(envelope.warnings.map((warning) => warning.message).join(' '));
    } else if (envelope.ok) {
      window.location.reload();
      return;
    } else {
      Craft.cp.displayError((envelope.errors ?? []).map((error) => error.message).join(' ') || `The action failed (${response.status}).`);
    }
  } catch (error) {
    Craft.cp.displayError(String(error));
  }
  button.disabled = false;
});
