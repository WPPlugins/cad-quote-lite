import { h } from '../dom.js';

/** What each state is called on its pill. */
const STATE_LABELS = { open: 'Open', ordered: 'Ordered', lapsed: 'Lapsed', withdrawn: 'Cannot be made' };

/** Where a saved quote stands, in a sentence. */
function outcome(quote) {
  switch (quote.state) {
    case 'open':
      return `The price of ${quote.total} is held until ${quote.heldUntil}.${quote.reminded ? ' The customer has been reminded.' : ''}`;
    case 'ordered':
      return ['The customer ordered at ', quote.total, '. ', h('a', { href: quote.orderUrl }, 'View order')];
    case 'withdrawn':
      return `The price of ${quote.total} is held until ${quote.heldUntil}, but something chosen in it is no longer offered, so the customer cannot order it as it is.`;
    default:
      return `The price of ${quote.total} was held until ${quote.heldUntil} and was not taken up.`;
  }
}

/** Everything that was quoted, as label and value pairs, and who asked for it. */
function facts(quote) {
  const pairs = [
    ...quote.details,
    ['Quantity', quote.quantity],
    ['Price each', quote.unit],
    ['Customer', [quote.customerName && `${quote.customerName}, `, h('a', { href: `mailto:${quote.customerEmail}` }, quote.customerEmail)]],
  ];
  return h('dl', { class: 'tdpq-request-facts' }, pairs.flatMap(([label, value]) => [h('dt', {}, label), h('dd', {}, value)]));
}

/**
 * One saved quote: a single line that opens to show what was quoted.
 * `pictured` says whether any line in the list has a picture, so all of them leave room and stay lined up.
 */
function quoteRow(app, quote, pictured) {
  const key = `saved:${quote.id}`;
  const open = app.open.has(key);
  const toggle = () => {
    open ? app.open.delete(key) : app.open.add(key);
    app.render();
  };

  return h(
    'div',
    { class: `tdpq-item ${open ? 'tdpq-item-open' : ''}` },
    h(
      'div',
      { class: 'tdpq-item-head', onClick: toggle },
      pictured && h('span', { class: 'tdpq-request-thumb' }, quote.thumbnail && h('img', { src: quote.thumbnail, alt: '' })),
      h('span', { class: `tdpq-pill tdpq-pill-${quote.state}` }, STATE_LABELS[quote.state]),
      h('strong', { class: 'tdpq-item-name' }, quote.customerEmail),
      h(
        'span',
        { class: 'tdpq-item-summary' },
        h('span', {}, quote.service),
        h('span', { class: 'tdpq-request-file' }, quote.fileName),
        h('span', {}, `Quantity ${quote.quantity}`),
        h('span', {}, quote.total),
      ),
      // Written by the server in the site's own timezone and date format, so they read the same as everywhere else.
      h('span', { class: 'tdpq-request-date' }, `Saved ${quote.savedOn}, held until ${quote.heldUntil}`),
      h('button', { type: 'button', class: 'button button-small', onClick: (event) => { event.stopPropagation(); toggle(); } }, open ? 'Close' : 'Open'),
    ),
    open && h(
      'div',
      { class: 'tdpq-item-body' },
      h(
        'div',
        { class: 'tdpq-request-detail' },
        quote.thumbnail && h('img', { class: 'tdpq-request-picture', src: quote.thumbnail, alt: `Preview of ${quote.fileName}` }),
        facts(quote),
      ),
      h('p', { class: 'tdpq-request-outcome' }, outcome(quote)),
      h('p', {}, h('a', { href: quote.pageUrl }, "The customer's quote page"), ' is what the link in their email opens.'),
    ),
  );
}

/**
 * The prices customers asked to be emailed from the quote form, newest first, under the requests. They are the
 * customer's to order or to let lapse, so there is nothing here to answer: the list is for seeing who was
 * interested, and for following up by email.
 */
export function savedQuotesList(app) {
  const { open, quotes } = app.savedQuotes;
  const pictured = quotes.some((quote) => quote.thumbnail);

  return h(
    'div',
    { class: 'tdpq-saved-quotes' },
    h('h2', {}, 'Saved quotes', open > 0 && h('span', { class: 'tdpq-badge' }, `${open} open`)),
    h('p', { class: 'description' }, 'Prices customers had emailed to them with "Email me this quote". Each is held until its date, whatever you do to your prices in the meantime.'),
    quotes.length > 0
      ? h('div', { class: 'tdpq-list' }, quotes.map((quote) => quoteRow(app, quote, pictured)))
      : h('p', { class: 'tdpq-requests-empty' }, 'No saved quotes yet. They show up here when a customer asks to be emailed a price.'),
  );
}
