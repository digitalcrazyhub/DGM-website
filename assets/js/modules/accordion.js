/**
 * DGM Facility Services — Accessible FAQ Accordion Module
 * Enhances [data-accordion-trigger] buttons with clean aria-expanded & panel toggling.
 * - Enforces one open item at a time per .c-accordion group (Soft Card UI spec)
 * - Uses aria-hidden / inert + CSS grid-template-rows for smooth height animation (Animate skill)
 */

export function initAccordions() {
  const triggers = Array.from(document.querySelectorAll('[data-accordion-trigger]'));
  if (triggers.length === 0) return;

  const syncTrigger = (trigger, expanded) => {
    const panelId = trigger.getAttribute('aria-controls');
    const panel = panelId ? document.getElementById(panelId) : null;
    trigger.setAttribute('aria-expanded', String(expanded));
    if (panel) {
      panel.removeAttribute('hidden');
      panel.setAttribute('aria-hidden', String(!expanded));
      if (expanded) {
        panel.removeAttribute('inert');
      } else {
        panel.setAttribute('inert', '');
      }
    }
    const item = trigger.closest('.c-accordion__item');
    if (item) {
      item.classList.toggle('is-open', expanded);
    }
  };

  // Ensure at most one item starts open per accordion container
  const openGroups = new Set();
  for (const trigger of triggers) {
    if (trigger.dataset.dgmInit === 'true') continue;
    trigger.dataset.dgmInit = 'true';

    const panelId = trigger.getAttribute('aria-controls');
    if (!panelId || !document.getElementById(panelId)) continue;

    const group = trigger.closest('.c-accordion') || document.body;
    const wantsOpen = trigger.getAttribute('aria-expanded') === 'true';
    const shouldOpen = wantsOpen && !openGroups.has(group);
    if (shouldOpen) openGroups.add(group);
    syncTrigger(trigger, shouldOpen);

    trigger.addEventListener('click', () => {
      const currentlyExpanded = trigger.getAttribute('aria-expanded') === 'true';
      if (!currentlyExpanded) {
        const siblings = group.querySelectorAll('[data-accordion-trigger]');
        for (const sibling of siblings) {
          if (sibling !== trigger && sibling.getAttribute('aria-expanded') === 'true') {
            syncTrigger(sibling, false);
          }
        }
      }
      syncTrigger(trigger, !currentlyExpanded);
    });
  }
}
