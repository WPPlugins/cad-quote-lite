import { ApiError } from './api.js';
import { format, h, keep } from './dom.js';
import { icon } from './icons.js';
import { money } from './money.js';
import { addEach, tally } from './order.js';
import { addedToCart, cartChanged, emailQuote, priceBar, problem, requestForm, roughly } from './ui.js';

/**
 * The price panel of a quote form that takes several parts, and the bar that carries its total and button on a
 * narrow screen. It shows the selected part's price and what it is made up of, the total of every part, and one
 * button that puts all the priced parts in the cart, each as a cart line of its own. With one part in the quote
 * it is the panel the forms always had.
 *
 * The panel is drawn again whenever any part changes, which can be while a customer is typing in it, so `draw`
 * leaves in place what does not change: see `keep`.
 *
 * A form's parts are its own, but the panel counts on each having `fileName`, `model` (the file's token, or null
 * until the shop has it), `mode` ("price", "request" while asking the shop, "sent" after), `added` (the cart's
 * address once it is in the cart, else null) and `asking` (kept here: the part's request form while it is open).
 *
 * @param form What only the form knows:
 *   stateOf(part)       where the part has got to (see order.js). A part being priced gives the words to say meanwhile as `text`,
 *                       and a problem the shop cannot be asked about says so with `askable: false`.
 *   pricedLines(part)   what goes under a priced part's price: the breakdown and any notes.
 *   problemLines(part)  what goes under a part's problem, such as a way to fix it.
 *   keyOf(part)         text that changes whenever the part's file or choices do.
 *   describe(part)      the part's file and choices as the shop's server takes them, with its picture.
 *   kind                which form a saved quote is from, as the server knows it.
 *   add(details)        puts a described part in the cart.
 *   refuse(part, why)   keeps the reason the shop would not take a part.
 *   takesRequests       whether a customer can ask the shop to price a part by hand, and
 *   requestsOnly        whether that is the only way the shop sells.
 *   onChange()          called when a part changes here, before the panel is drawn again.
 *   pick(part)          selects a part.
 *   startOver()         empties the quote for a new one.
 *   allSent()           called when the shop has been asked about every part.
 */
export function pricePanel({ t, config, api, parts, form }) {
  const element = h('div', { class: 'tdpq-summary', 'aria-live': 'polite' });
  const bar = priceBar(element);
  // What the panel says of the whole quote. These stay as they are between drawings, so the button is not replaced under whoever is pressing it.
  const total = h('div', { class: 'tdpq-total' });
  const leftOut = h('p', { class: 'tdpq-hint tdpq-left-out' });
  const button = h('button', { type: 'button', class: 'tdpq-button tdpq-primary tdpq-cta', onClick: addAll });
  const askingAbout = h('p', { class: 'tdpq-hint tdpq-asking-about' });
  /** What the customer typed to be emailed the price, and which price was sent. See emailQuote. */
  const emailKept = {};
  /** The box for being emailed a price, kept while the price it is for stays the same. */
  let emailBox = { key: null, several: null, box: null };
  /** While parts are going into the cart: how many have been tried, and of how many. */
  let adding = null;
  /** Who to send a quote to: the signed-in customer, then whoever last asked for one. */
  let asker = config.customer;

  /**
   * Fills the lines about the whole quote: the total, what is left out of it, and the button.
   *
   * @returns {boolean} Whether there is a total, or one on its way, to show.
   */
  function fillOrder(states, selected) {
    const several = states.length > 1;
    const order = tally(states);
    const pending = several ? order.waiting && t.calculating : selected.kind === 'pricing' && selected.text;
    const sum = several
      ? order.count > 0 && { detail: format(t.partsCount, order.count), amount: money(order.cents, config.money) }
      : selected.kind === 'priced' && { detail: selected.price.quantity > 1 && format(t.each, selected.price.unit), amount: selected.price.total };
    keep(
      total,
      // One part on its own shows the shop's guess while the exact price is worked out. A total of several waits for them all.
      pending && !several && selected.guess
        ? [h('span', { class: 'tdpq-total-label' }, t.guess, h('span', { class: 'tdpq-muted tdpq-confirming' }, t.confirming)), h('strong', { class: 'tdpq-price' }, roughly(t, selected.guess.total))]
        : pending
        ? [h('span', { class: 'tdpq-muted' }, pending), h('span', { class: 'tdpq-skeleton tdpq-skeleton-price' })]
        : sum && [h('span', { class: 'tdpq-total-label' }, t.total, sum.detail && h('span', { class: 'tdpq-muted' }, sum.detail)), h('strong', { class: 'tdpq-price' }, sum.amount)],
    );
    leftOut.textContent = several && order.leftOut > 0 ? format(t.partsLeftOut, order.leftOut) : '';
    button.disabled = adding !== null || Boolean(pending) || !sum;
    const label = adding === null ? (several ? t.partsAddAll : t.addToCart) : several ? format(t.partsAdding, adding.done + 1, adding.of) : t.adding;
    keep(button, icon('cart'), h('span', {}, label));
    return Boolean(pending || sum);
  }

  /** The selected part's own price, over the total of a quote that holds other parts too. */
  function partLine(part, state) {
    const line = (value, ...under) =>
      h('div', { class: 'tdpq-part-price' }, h('span', { class: 'tdpq-total-label' }, h('span', { class: 'tdpq-part-price-name', title: part.fileName }, part.fileName), under), value);
    return {
      pricing: () => (state.guess
        ? line(h('strong', {}, roughly(t, state.guess.total)), h('span', { class: 'tdpq-muted tdpq-confirming' }, t.confirming))
        : line(h('span', { class: 'tdpq-skeleton', 'aria-label': state.text }))),
      priced: () => line(h('strong', {}, state.price.total), state.price.quantity > 1 && h('span', { class: 'tdpq-muted' }, format(t.each, state.price.unit))),
      added: () => line(h('strong', {}, state.price.total), h('span', { class: 'tdpq-part-done' }, icon('check'), t.partsInCart)),
    }[state.kind]?.();
  }

  /** Puts every priced part in the cart, one after another, and says how far it has got on the button. */
  async function addAll() {
    const priced = parts.all().filter((part) => form.stateOf(part).kind === 'priced');
    const redraw = () => {
      form.onChange();
      draw();
    };
    await addEach(priced, {
      // One taken out of the quote since the button was pressed is not wanted any more.
      wanted: parts.has,
      keyOf: form.keyOf,
      add: (part) => form.add(form.describe(part)),
      onStep: (done) => {
        adding = { done, of: priced.length };
        draw();
      },
      onAdded: (part, { cartUrl }) => {
        part.added = cartUrl;
        cartChanged();
        redraw();
      },
      onRefused: (part, error) => {
        form.refuse(part, error instanceof ApiError ? error.message : t.networkError);
        redraw();
      },
    });
    adding = null;
    redraw();
  }

  /** Opens the form for asking the shop to price a part by hand, in place of the panel. */
  function ask(part) {
    part.mode = 'request';
    draw();
  }

  function sent(part, typed) {
    part.mode = 'sent';
    part.asking = null;
    asker = typed;
    if (parts.all().every((other) => other.mode === 'sent')) {
      return form.allSent();
    }
    // Where every part is asked about, as in a shop that prices each job itself, the next one's form opens.
    const next = parts.all().find((other) => other.ready && other.mode === 'request');
    if (next) {
      return form.pick(next);
    }
    form.onChange();
    return draw();
  }

  function draw() {
    const part = parts.selected();
    if (part === null) {
      return;
    }
    const states = parts.all().map(form.stateOf);
    const state = form.stateOf(part);
    const several = states.length > 1;
    const order = tally(states);

    if (part.mode === 'request' && part.model !== null) {
      part.asking ??= requestForm({
        t,
        api,
        customer: asker,
        details: () => form.describe(part),
        onSent: (typed) => sent(part, typed),
        // A shop that prices every job itself has no price to go back to.
        onCancel: form.requestsOnly ? null : () => { part.mode = 'price'; part.asking = null; draw(); },
      });
      askingAbout.textContent = several ? format(t.partsAskingAbout, part.fileName) : '';
      keep(element, askingAbout, part.asking);
      return bar.draw();
    }
    if (state.kind === 'added' && order.count === 0 && !order.waiting) {
      keep(element, addedToCart({
        t,
        cartUrl: part.added,
        panel: element,
        title: several ? format(t.partsAdded, order.added) : t.addedToCart,
        note: order.leftOut > 0 ? format(t.partsLeftOut, order.leftOut) : null,
        anotherLabel: several ? t.savedNew : t.quoteAnother,
        onAnother: form.startOver,
      }));
      return bar.draw();
    }

    const showsTotal = fillOrder(states, state);
    const price = state.kind === 'priced' ? state.price : null;
    const key = form.keyOf(part);
    if (price && (emailBox.key !== key || emailBox.several !== several)) {
      emailBox = {
        key,
        several,
        box: emailQuote({
          t,
          api,
          customer: config.customer,
          kept: emailKept,
          key,
          details: () => ({ kind: form.kind, ...form.describe(part) }),
          // A saved quote holds one part, so with several in the quote the wording says which.
          label: several ? t.partsEmailQuote : t.emailQuote,
          hint: several ? t.partsEmailQuoteHint : t.emailQuoteHint,
        }),
      };
    }
    const inCart = parts.all().find((other) => other.added);
    const asks = form.takesRequests && part.model !== null && (price !== null || (state.kind === 'problem' && state.askable !== false));
    keep(
      element,
      several && partLine(part, state),
      state.kind === 'sent' && [h('p', { class: 'tdpq-added-title', role: 'status' }, icon('check'), h('span', {}, t.requestSentTitle)), h('p', { class: 'tdpq-hint' }, t.requestSentBody)],
      state.kind === 'problem' && [problem(state.message), form.problemLines(part)],
      !several && showsTotal && total,
      price && form.pricedLines(part),
      several && showsTotal && total,
      several && leftOut,
      several && inCart && h(
        'p',
        { class: 'tdpq-in-cart' },
        h('span', { class: 'tdpq-part-done' }, icon('check'), format(t.partsAdded, order.added)),
        h('a', { href: inCart.added }, t.viewCart),
      ),
      button,
      price && emailBox.box,
      asks && h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: () => ask(part) }, t.requestInstead),
      state.kind !== 'problem' && config.copy.note && h('p', { class: 'tdpq-note' }, config.copy.note),
    );
    return bar.draw();
  }

  return { element, bar: bar.element, draw };
}
