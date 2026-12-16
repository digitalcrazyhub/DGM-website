/**
 * DGM Facility Services — Accessible FAQ Accordion Module
 * Enhances [data-accordion-trigger] buttons with clean aria-expanded & panel toggling.
 * Independent toggle mode allows visitors to compare multiple FAQ answers freely.
 */

export function initAccordions() {
  const triggers = Array.from(document.querySelectorAll('[data-accordion-trigger]'));
  if (triggers.length === 0) return;

  for (const trigger of triggers) {
    if (trigger.dataset.dgmInit === 'true') continue;
    trigger.dataset.dgmInit = 'true';

    const panelId = trigger.getAttribute('aria-controls');
    if (!panelId) continue;

    const panel = document.getElementById(panelId);
    if (!panel) continue;

    const syncState = (expanded) => {
      trigger.setAttribute('aria-expanded', String(expanded));
      panel.hidden = !expanded;
      const item = trigger.closest('.c-accordion__item');
      if (item) {
        item.classList.toggle('is-open', expanded);
      }
    };

    // Ensure initial DOM state matches aria-expanded attribute
    syncState(trigger.getAttribute('aria-expanded') === 'true');

    trigger.addEventListener('click', () => {
      const currentlyExpanded = trigger.getAttribute('aria-expanded') === 'true';
      syncState(!currentlyExpanded);
    });
  }
}
