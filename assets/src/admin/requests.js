import { h } from '../dom.js';
import { field, moneyInput, numberInput, textArea, textInput } from './fields.js';
import { savedQuotesList } from './saved-quotes.js';

/** Where the quote being created by hand is kept until it is sent or discarded. */
const NEW_QUOTE = 'request:new';
/** The most parts one quote can be for, which is the most the cart takes of one line (Quantity::MAX on the server). */
const MOST_QUANTITY = 9999;

/**
 * Notes an answer to a request, or a quote being written by hand, as work that is not sent yet, so the bar that
 * says what is unsaved lists it on every tab and the browser asks before the page is left. One put back
 * exactly as it started is not work to lose, and is no longer noted.
 *
 * @param untouched The draft as it started, as JSON.
 * @param label     What the bar calls it.
 * @returns {boolean} Whether there is now something unsent.
 */
export function keepUnsent(app, key, draft, untouched, label) {
  const unsent = JSON.stringify(draft) !== untouched;
  if (unsent) {
    app.drafts.set(key, draft);
    app.places.set(key, { tab: 'requests', label });
  } else {
    app.places.delete(key);
  }
  app.showUnsaved();
  return unsent;
}

/** Forgets what was being typed under a key, once it is sent or thrown away. */
function forget(app, key) {
  app.drafts.delete(key);
  app.places.delete(key);
}

/** A quote written by hand before anything is typed into it. */
const emptyQuote = () => ({ customerName: '', customerEmail: '', title: '', description: '', quantity: 1, totalCents: 0, message: '' });

/** What each status is called on its pill. */
const STATUS_LABELS = { new: 'Waiting', quoted: 'Quoted', declined: 'Declined', ordered: 'Ordered', expired: 'Expired' };

/** Where a request stands, in a sentence: what was quoted and until when, or how it ended. */
function outcome(request) {
  switch (request.status) {
    case 'quoted':
      return [
        `You quoted ${request.total}. The customer has until ${request.expiresOn} to accept. `,
        // The emailed link, in case the email went astray and the shop wants to pass it on another way.
        h('a', { href: request.payUrl }, 'Their link to pay'),
      ];
    case 'expired':
      return `You quoted ${request.total}, and that price ran out on ${request.expiresOn}.`;
    case 'declined':
      return 'You turned this request down.';
    case 'ordered':
      return ['The customer paid ', request.total, '. ', h('a', { href: request.orderUrl }, 'View order')];
    default:
      return null;
  }
}

/**
 * Saves an answer to a request and shows the inbox that comes back. When the site could not send the
 * email, it says so in place of the usual confirmation, since the customer has not been told anything.
 */
async function answer(app, path, body, saved, done, declined = false) {
  let emailFailed = false;
  await app.change('POST', path, body, (inbox) => {
    app.requests = inbox;
    emailFailed = inbox.emailFailed;
    saved();
  }, done);
  if (emailFailed) {
    const instead = declined ? 'tell them another way for now.' : 'pass the price on another way for now: open the request for the link to pay.';
    app.notice = { kind: 'warning', text: `Saved, but this site could not send the email, so the customer has not been told. Check your site's email settings, and ${instead}` };
    app.render();
  }
}

/** "Price for all 5", or just "Price" when there is one part to price. */
function priceLabel(quantity) {
  return quantity === 1 ? 'Price' : `Price for all ${quantity}`;
}

/** What the plugin would have charged, when it could work a price out. A starting point for the shop's own price. */
function estimateLine(request) {
  const forAll = request.quantity === 1 ? '' : ` for all ${request.quantity}`;
  return request.estimate !== null && h('p', { class: 'description' }, `The plugin's estimate: ${request.estimate}${forAll}`);
}

/** Everything known about the job, as label and value pairs. A quote created by hand has a title in place of a file. */
function facts(request) {
  const pairs = [
    ...request.details,
    ['Quantity', request.quantity],
    request.notes && ['Notes', request.notes],
    ['Customer', [`${request.customerName}, `, h('a', { href: `mailto:${request.customerEmail}` }, request.customerEmail)]],
    request.downloadUrl === null
      ? ['Job', request.fileName]
      : ['File', [`${request.fileName} `, h('a', { href: request.downloadUrl }, 'Download file')]],
  ].filter(Boolean);
  return h('dl', { class: 'tdpq-request-facts' }, pairs.flatMap(([label, value]) => [h('dt', {}, label), h('dd', {}, value)]));
}

/** The form that answers a request: a price and a message to send, or the message alone to turn it down. */
function answerForm(app, request, key) {
  // A request nobody has priced yet starts from the plugin's estimate, for the shop to accept or change.
  const startCents = request.status === 'new' && request.estimateCents > 0 ? request.estimateCents : request.totalCents ?? 0;
  const untouched = { totalCents: startCents, message: request.shopMessage ?? '' };
  const draft = app.drafts.get(key) ?? { ...untouched };
  const discardButton = h('button', {
    type: 'button',
    class: 'button-link button-link-delete',
    hidden: !app.places.has(key),
    onClick: () => {
      forget(app, key);
      app.render();
    },
  }, 'Discard');
  const edited = () => {
    discardButton.hidden = !keepUnsent(app, key, draft, JSON.stringify(untouched), `your answer to ${request.customerName}`);
  };
  const answered = request.status !== 'new';

  /** Sends an answer once: the buttons are switched off so a second click cannot email the customer twice. */
  const send = (action, body, done) => {
    sendButton.disabled = true;
    declineButton.disabled = true;
    answer(app, `/requests/${request.id}/${action}`, body, () => forget(app, key), done, action === 'decline');
  };

  const sendButton = h('button', {
    type: 'button',
    class: 'button button-primary',
    onClick: () => send('quote', draft, answered ? 'New price sent' : 'Quote sent'),
  }, answered ? 'Send new price' : 'Send quote');
  const declineButton = h('button', {
    type: 'button',
    class: 'button',
    onClick: () => {
      if (window.confirm(`Tell ${request.customerName} you cannot do this job?`)) {
        send('decline', { message: draft.message }, 'Request declined');
      }
    },
  }, 'Decline');

  return h(
    'div',
    { class: 'tdpq-request-answer' },
    h(
      'div',
      { class: 'tdpq-row' },
      field(
        priceLabel(request.quantity),
        moneyInput(draft, 'totalCents', edited, app.config.currencySymbol),
        'Before tax and delivery.',
      ),
    ),
    field('Message to the customer', textArea(draft, 'message', edited), 'Sent in the email with your price, or with your reason when you decline.'),
    // Turning down a request twice would only email the customer again.
    h('div', { class: 'tdpq-actions' }, sendButton, request.status !== 'declined' && declineButton, discardButton),
  );
}

/** The form for a quote the shop starts itself, for work agreed away from the quote page. */
function createForm(app) {
  const draft = app.drafts.get(NEW_QUOTE);
  const edited = () => keepUnsent(app, NEW_QUOTE, draft, JSON.stringify(emptyQuote()), 'the quote you are writing');
  const discard = () => {
    forget(app, NEW_QUOTE);
    app.render();
  };
  const price = field(priceLabel(draft.quantity), moneyInput(draft, 'totalCents', edited, app.config.currencySymbol), 'Before tax and delivery.');

  return h(
    'div',
    { class: 'tdpq-card tdpq-request-answer' },
    h('h2', {}, 'Create a quote'),
    h('p', { class: 'description' }, 'For work agreed by phone or email. The customer gets a link to pay.'),
    h(
      'div',
      { class: 'tdpq-row' },
      field('Customer name', textInput(draft, 'customerName', edited)),
      field('Customer email', textInput(draft, 'customerEmail', edited, { type: 'email' })),
    ),
    h(
      'div',
      { class: 'tdpq-row' },
      field('What the job is', textInput(draft, 'title', edited, { placeholder: 'Replacement gearbox cover' })),
      // The price label names the quantity, and is changed in place so typing keeps its focus.
      field('Quantity', numberInput(draft, 'quantity', () => {
        price.firstChild.textContent = priceLabel(draft.quantity);
        edited();
      }, { min: 1, max: MOST_QUANTITY })),
      price,
    ),
    field('Description', textArea(draft, 'description', edited), 'Optional. Anything that helps you both remember what was agreed.'),
    field('Message to the customer', textArea(draft, 'message', edited), 'Optional. Sent in the email with your price.'),
    h(
      'div',
      { class: 'tdpq-actions' },
      h('button', {
        type: 'button',
        class: 'button button-primary',
        onClick: (event) => {
          // Switched off so a second click cannot email the customer twice.
          event.target.disabled = true;
          answer(app, '/requests', draft, () => {
            forget(app, NEW_QUOTE);
            // The new quote is not waiting on the shop, so only the full list shows it.
            app.requestFilter = 'all';
          }, 'Quote sent');
        },
      }, 'Send quote'),
      h('button', { type: 'button', class: 'button-link button-link-delete', onClick: discard }, 'Discard'),
    ),
  );
}

/**
 * One request: a single line that opens to show what was asked for and the form to answer it.
 * `pictured` says whether any line in the list has a picture, so all of them leave room and stay lined up.
 */
function requestRow(app, request, pictured) {
  const key = `request:${request.id}`;
  const open = app.open.has(key);
  const toggle = () => {
    open ? app.open.delete(key) : app.open.add(key);
    app.render();
  };
  const result = outcome(request);

  return h(
    'div',
    { class: `tdpq-item ${open ? 'tdpq-item-open' : ''}` },
    h(
      'div',
      { class: 'tdpq-item-head', onClick: toggle },
      pictured && h('span', { class: 'tdpq-request-thumb' }, request.thumbnail && h('img', { src: request.thumbnail, alt: '' })),
      h('span', { class: `tdpq-pill tdpq-pill-${request.status}` }, STATUS_LABELS[request.status]),
      h('strong', { class: 'tdpq-item-name' }, request.customerName),
      h(
        'span',
        { class: 'tdpq-item-summary' },
        h('span', {}, request.service),
        h('span', { class: 'tdpq-request-file' }, request.fileName),
        h('span', {}, `Quantity ${request.quantity}`),
        app.places.has(key) && h('span', { class: 'tdpq-badge tdpq-badge-warn' }, 'Not sent yet'),
      ),
      // Written by the server in the site's own timezone and date format, so it reads the same as on the Stats tab.
      h('span', { class: 'tdpq-request-date' }, request.createdOn),
      h('button', { type: 'button', class: 'button button-small', onClick: (event) => { event.stopPropagation(); toggle(); } }, open ? 'Close' : 'Open'),
    ),
    open && h(
      'div',
      { class: 'tdpq-item-body' },
      h(
        'div',
        { class: 'tdpq-request-detail' },
        request.thumbnail && h('img', { class: 'tdpq-request-picture', src: request.thumbnail, alt: `Preview of ${request.fileName}` }),
        facts(request),
      ),
      estimateLine(request),
      result && h('p', { class: 'tdpq-request-outcome' }, result),
      request.status !== 'ordered' && answerForm(app, request, key),
    ),
  );
}

/** The inbox of quote requests: work priced by hand, whether a customer asked or the shop created the quote, newest first. */
export function requestsTab(app) {
  const { waiting, requests } = app.requests;
  // Until the shop picks a view, show what needs an answer, or everything when nothing does.
  const filter = app.requestFilter ?? (waiting > 0 ? 'waiting' : 'all');
  // An answer that is being typed is waiting on the shop too, so the bar that lists it can always open it.
  const shown = filter === 'waiting' ? requests.filter((request) => request.status === 'new' || app.places.has(`request:${request.id}`)) : requests;
  const pictured = shown.some((request) => request.thumbnail);
  const views = [['waiting', waiting > 0 ? `Waiting (${waiting})` : 'Waiting'], ['all', 'All']];

  return h(
    'div',
    { class: 'tdpq-tab' },
    h(
      'div',
      { class: 'tdpq-requests-toolbar' },
      h(
        'div',
        { class: 'button-group', role: 'group', 'aria-label': 'Requests to show' },
        views.map(([id, label]) =>
          h('button', {
            type: 'button',
            class: `button ${id === filter ? 'active' : ''}`,
            'aria-pressed': String(id === filter),
            onClick: () => {
              app.requestFilter = id;
              app.render();
            },
          }, label)),
      ),
      h('span', { class: 'description' }, 'Send a price and the customer gets an email with a link to pay.'),
      !app.drafts.has(NEW_QUOTE) && h('button', {
        type: 'button',
        class: 'button button-secondary tdpq-requests-create',
        onClick: () => {
          app.drafts.set(NEW_QUOTE, emptyQuote());
          app.render();
        },
      }, 'Create a quote'),
    ),
    app.drafts.has(NEW_QUOTE) && createForm(app),
    shown.length > 0
      ? h('div', { class: 'tdpq-list' }, shown.map((request) => requestRow(app, request, pictured)))
      : h('p', { class: 'tdpq-requests-empty' }, requests.length > 0
        ? 'Nothing is waiting for a price.'
        : 'No requests yet. They show up here when a customer asks you for a price, or when you create a quote yourself.'),
    savedQuotesList(app),
  );
}
