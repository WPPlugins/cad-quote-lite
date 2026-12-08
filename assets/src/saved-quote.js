import { ApiError } from './api.js';
import { fill, format, h } from './dom.js';
import { icon } from './icons.js';
import { addedToCart, problem } from './ui.js';

/**
 * Shows a saved quote in place of the empty quote form, for a customer who followed the link in their email:
 * what was quoted, its price and how long that is held, and what can be done with it.
 *
 * While the price is held the work goes in the cart at that price as it stands. Anything else is a new price,
 * so "Change something" opens the ordinary form on the same work for one, as does a quote that has lapsed or
 * that the shop can no longer make as chosen.
 *
 * @param saved    The quote as the shop's server describes it, or only `{ state: 'unknown' }` for a link to none.
 * @param api      The form's endpoints.
 * @param openForm Opens the quote's own form on its work, given what `api.savedForm` answered. Null when this page has no such form.
 * @param startNew Opens the empty form.
 */
export function savedQuote(root, { t, saved, api, openForm, startNew }) {
  const actions = h('div', { class: 'tdpq-saved-actions', 'aria-live': 'polite' });
  const newQuote = () => h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: startNew }, icon('upload'), t.savedNew);

  if (saved.state === 'unknown') {
    return fill(root, h('div', { class: 'tdpq-sent', role: 'status' }, h('p', { class: 'tdpq-muted' }, t.savedUnknown), newQuote()));
  }

  /** The form on the same work, for a new price. Without its files, or where this page no longer has that form, there is only the empty form to offer. */
  function reopen(label) {
    if (openForm === null || !saved.hasFiles) {
      return [!saved.hasFiles && h('p', { class: 'tdpq-hint' }, t.savedNoFile), newQuote()];
    }
    const button = h('button', {
      type: 'button',
      class: `tdpq-button ${saved.state === 'open' ? 'tdpq-quiet' : 'tdpq-primary tdpq-cta'}`,
      onClick: async () => {
        button.disabled = true;
        button.textContent = t.savedOpening;
        try {
          openForm({ ...(await api.savedForm(saved.token)), token: saved.token });
        } catch {
          fill(actions, h('p', { class: 'tdpq-hint' }, t.savedNoFile), newQuote());
        }
      },
    }, label);
    return [button];
  }

  async function addToCart(button) {
    button.disabled = true;
    try {
      const { cartUrl } = await api.addSavedToCart(saved.token);
      fill(actions, addedToCart({ t, cartUrl, panel: actions, anotherLabel: t.savedNew, onAnother: startNew }));
    } catch (error) {
      fill(actions, problem(error instanceof ApiError ? error.message : t.networkError), reopen(t.savedFresh));
    }
  }

  const held = saved.state === 'open';
  const whatNow = {
    open: () => [
      h('p', { class: 'tdpq-note tdpq-saved-held' }, format(t.savedHeldUntil, saved.heldUntil)),
      h('button', { type: 'button', class: 'tdpq-button tdpq-primary tdpq-cta', onClick: (event) => addToCart(event.currentTarget) }, icon('cart'), t.addToCart),
      reopen(t.savedChange),
      h('p', { class: 'tdpq-note' }, t.savedChangeHint),
    ],
    lapsed: () => [problem(format(t.savedLapsed, saved.heldUntil)), reopen(t.savedFresh)],
    withdrawn: () => [problem(t.savedWithdrawn), reopen(t.savedFresh)],
    ordered: () => [h('p', { class: 'tdpq-added-title', role: 'status' }, icon('check'), h('span', {}, t.savedOrdered)), newQuote()],
  };
  fill(actions, ...whatNow[saved.state]());

  const row = (label, value) => [h('dt', {}, label), h('dd', {}, value)];
  fill(
    root,
    h(
      'div',
      { class: 'tdpq-workspace tdpq-saved' },
      h(
        'div',
        { class: 'tdpq-preview-column' },
        h('div', { class: 'tdpq-preview tdpq-saved-picture' }, saved.picture
          ? h('img', { src: saved.picture, alt: t.savedPicture })
          : h('p', { class: 'tdpq-nopreview' }, icon('cube'), saved.fileName)),
      ),
      h(
        'div',
        { class: 'tdpq-config-column' },
        h(
          'div',
          { class: 'tdpq-options' },
          h('header', {}, h('h3', { class: 'tdpq-plate-name' }, t.savedTitle), h('p', { class: 'tdpq-muted' }, saved.serviceLabel)),
          saved.reminderStopped && h('p', { class: 'tdpq-hint', role: 'status' }, t.savedReminderStopped),
          h('dl', { class: 'tdpq-saved-details' }, saved.details.flatMap(([label, value]) => row(label, value)), row(t.quantity, saved.quantity), row(t.savedEach, saved.unit)),
        ),
        h(
          'div',
          { class: 'tdpq-summary' },
          // A price that is no longer on offer is still shown, struck through, so the customer knows which quote this was.
          h('div', { class: `tdpq-total${held || saved.state === 'ordered' ? '' : ' tdpq-saved-gone'}` }, h('span', { class: 'tdpq-total-label' }, t.total), h('strong', { class: 'tdpq-price' }, saved.total)),
          actions,
        ),
      ),
    ),
  );
}
