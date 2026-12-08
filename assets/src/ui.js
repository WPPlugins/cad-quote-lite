import { fill, format, h } from './dom.js';
import { icon } from './icons.js';
import { MAX_PARTS, sortFiles } from './parts.js';

/**
 * Pieces of the quote form that the forms of different services share, built to look the same as the
 * 3D printing form's own.
 */

/** The most of one part in an order. WooCommerce's cart takes no more of a line, and the shop's server refuses more. */
export const MAX_QUANTITY = 9999;

/** The quantity that is priced for whatever was typed in a quantity box: a whole number from 1 to the most allowed. */
export function wholeQuantity(typed) {
  return Math.min(MAX_QUANTITY, Math.max(1, Math.round(Number(typed)) || 1));
}

/** File types an iPhone's or iPad's file chooser knows by their ending. Models and drawings are not among them. */
const KNOWN_TO_APPLE_PHONES = ['svg', 'png', 'jpg', 'jpeg', 'pdf'];

/**
 * What a file input is told it accepts, so the chooser can leave out other files.
 *
 * An iPhone or iPad greys out every file of a type it does not know once it is given such a list, so a model
 * or drawing could not be picked there at all. On those the list is left off: the file is still checked by
 * its name once chosen, and again by the shop's server.
 */
export function acceptedBy(extensions) {
  const onApplePhone = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  return onApplePhone && extensions.some((extension) => !KNOWN_TO_APPLE_PHONES.includes(extension)) ? null : extensions.map((extension) => `.${extension}`).join(',');
}

/**
 * The area a customer drops files on or chooses them from.
 * Returns the element, functions that open the file chooser, one that says how an upload is going and ones that
 * say why a file was turned away. Progress and problems are told apart because only a problem is an error, and is drawn as one.
 *
 * A form hides the drop zone once a file is loaded, and more files are still uploaded, and can still be turned
 * away, after that. So everything is said a second time in `note`, which the form puts where the customer is then looking.
 *
 * @param onFile  Called with one file that passed the checks here.
 * @param several For a form that takes several files at once: `room()` gives how many more it has room for, and
 *                `onFiles` is called with the files that passed. `onFile` is then only for `chooseOne`.
 */
export function dropzone({ t, title, extensions, maxUploadBytes, onFile, several = null }) {
  const megabytes = `${Math.round(maxUploadBytes / 1048576)} MB`;
  const input = h('input', {
    type: 'file',
    accept: acceptedBy(extensions),
    multiple: several !== null,
    hidden: true,
    onChange: () => input.files.length > 0 && take([...input.files], input.multiple),
  });
  const open = (many) => {
    input.multiple = many;
    input.click();
  };
  const message = h('p', { class: 'tdpq-upload-lines', role: 'alert' });
  const note = h('p', { class: 'tdpq-upload-lines tdpq-upload-note', role: 'status' });
  const element = h(
    'div',
    { class: 'tdpq-drop' },
    input,
    h('span', { class: 'tdpq-drop-mark' }, icon('upload')),
    h('p', { class: 'tdpq-drop-title' }, title),
    h('p', { class: 'tdpq-muted' }, format(several === null ? t.dropHint : t.dropHintSeveral, megabytes)),
    h('button', { type: 'button', class: 'tdpq-button tdpq-primary', onClick: () => open(several !== null) }, several === null ? t.chooseFile : t.chooseFiles),
    h('p', { class: 'tdpq-types', 'aria-label': t.accepted }, extensions.map((extension) => h('span', {}, extension.toUpperCase()))),
    message,
  );

  let progress = '';
  let problems = [];
  const draw = () => {
    for (const place of [message, note]) {
      fill(place, progress && h('span', { class: 'tdpq-muted' }, progress), problems.map((line) => h('span', { class: 'tdpq-error' }, line)));
    }
  };
  /** Says how an upload is going, or nothing when given nothing. What was said of files turned away stays. */
  const showProgress = (text) => {
    // Said once, not again each time the form is drawn: a screen reader would read it out every time.
    if (text !== progress) {
      progress = text;
      draw();
    }
  };
  /** Says why the one file was turned away, in place of anything said before, or clears it all when given nothing. */
  const showProblem = (text) => {
    progress = '';
    problems = text ? [text] : [];
    draw();
  };
  /** Says why one more file was turned away, under what was said of the others handed over with it. */
  const addProblem = (text) => {
    problems = [...problems, text];
    draw();
  };

  /**
   * Checks the files handed over, says why any are turned away, and passes on the rest.
   *
   * @param many Whether every file is wanted. Otherwise only the first is looked at.
   */
  function take(files, many = several !== null) {
    input.value = '';
    const handed = many ? files : files.slice(0, 1);
    const { taken, refused } = sortFiles(handed, { extensions, maxBytes: maxUploadBytes, room: many ? several.room() : 1 });
    const why = {
      type: format(t.wrongTypes, extensions.map((extension) => extension.toUpperCase()).join(', ')),
      size: format(t.tooLarge, megabytes),
    };
    // A file is named only where the customer handed over more than one and could not otherwise tell which is meant.
    const about = (file, text) => (handed.length > 1 ? format(t.fileProblem, file.name, text) : text);
    const noRoom = refused.filter((item) => item.why === 'room').map((item) => item.file.name);
    progress = '';
    problems = [
      ...refused.filter((item) => item.why !== 'room').map((item) => about(item.file, why[item.why])),
      ...(noRoom.length > 0 ? [format(t.partsFull, MAX_PARTS, noRoom.join(', '))] : []),
    ];
    draw();
    if (many && taken.length > 0) {
      several.onFiles(taken);
    } else if (taken.length > 0) {
      onFile(taken[0]);
    }
  }
  acceptDrops(element, take);

  return {
    element,
    note,
    /** Opens the file chooser: for as many files as the form takes. */
    choose: () => open(several !== null),
    /** Opens the file chooser for one file, which goes to `onFile` whatever else the form takes. */
    chooseOne: () => open(false),
    acceptDropsOn: (target) => acceptDrops(target, take),
    showProblem,
    addProblem,
    showProgress,
  };
}

function acceptDrops(target, take) {
  target.addEventListener('dragover', (event) => {
    event.preventDefault();
    target.classList.add('tdpq-dragging');
  });
  target.addEventListener('dragleave', () => target.classList.remove('tdpq-dragging'));
  target.addEventListener('drop', (event) => {
    event.preventDefault();
    target.classList.remove('tdpq-dragging');
    if (event.dataTransfer.files.length > 0) {
      take([...event.dataTransfer.files]);
    }
  });
}

export function section(label, ...children) {
  return h('section', { class: 'tdpq-section' }, h('h3', { class: 'tdpq-label' }, label), ...children);
}

export function tile(title, detail, selected, onClick) {
  return h(
    'button',
    { type: 'button', class: 'tdpq-tile', 'aria-pressed': String(selected), onClick },
    h('span', { class: 'tdpq-tile-title' }, title),
    detail && h('span', { class: 'tdpq-tile-detail' }, detail),
  );
}

/** A figure that is only a guess: written with a tilde, and read out as "About ..." by a screen reader. */
export function roughly(t, value) {
  return h('span', { class: 'tdpq-guess', 'aria-label': format(t.about, value) }, `~${value}`);
}

/** Why a quantity discount has not lowered the price, when the shop's minimum price has taken it back. */
export function minimumNote(price) {
  return price.minimumNote && h('p', { class: 'tdpq-hint tdpq-minimum-note' }, price.minimumNote);
}

/** A quantity stepper, with the shop's quantity discounts beside it as shortcuts when it has any. */
export function quantityField({ t, quantity, discounts = {}, onChange }) {
  const set = (value) => onChange(wholeQuantity(value));
  // The box is put back to the quantity being priced every time. The form is only drawn again when that quantity
  // changes, which would leave "-3" or "2.5" in the box beside a price for 1 or 3.
  const typed = (event) => {
    event.target.value = wholeQuantity(event.target.value);
    set(event.target.value);
  };
  const tiers = Object.entries(discounts).map(([amount, percent]) => [Number(amount), percent]).sort(([a], [b]) => a - b);
  const reached = tiers.filter(([amount]) => quantity >= amount).pop()?.[0];
  return h(
    'div',
    { class: 'tdpq-quantity' },
    h(
      'div',
      { class: 'tdpq-stepper' },
      h('button', { type: 'button', 'aria-label': t.decrease, disabled: quantity <= 1, onClick: () => set(quantity - 1) }, '−'),
      h('input', { type: 'number', min: 1, max: MAX_QUANTITY, value: quantity, 'aria-label': t.quantity, onChange: typed }),
      h('button', { type: 'button', 'aria-label': t.increase, onClick: () => set(quantity + 1) }, '+'),
    ),
    tiers.map(([amount, percent]) =>
      h('button', { type: 'button', class: 'tdpq-tier', 'aria-pressed': String(amount === reached), onClick: () => set(amount) }, format(t.tier, amount, percent))),
  );
}

/** Whether a machine works with a material. A machine with no list takes every material of its service. */
export function takesMaterial(machine, materialId) {
  return machine.materialIds === null || machine.materialIds.includes(materialId);
}

/**
 * A choice of machine, for shops with more than one. A shop with a single machine has nothing to choose,
 * so the form does not mention it.
 */
export function machineChoice({ t, machines, selectedId, onChoose }) {
  const selected = machines.find((machine) => machine.id === selectedId);
  const tiles = (list) => h('div', { class: 'tdpq-tiles' }, list.map((machine) => tile(machine.name, '', machine.id === selectedId, () => onChoose(machine.id))));
  // A shop that groups its machines shows each group under its heading, in the order the groups first appear.
  const groups = [...new Set(machines.map((machine) => machine.group))];
  return machines.length > 1 && section(
    t.machine,
    groups.length < 2 ? tiles(machines) : groups.flatMap((group) => [
      group && h('p', { class: 'tdpq-group-name' }, group),
      tiles(machines.filter((machine) => machine.group === group)),
    ]),
    selected.description && h('p', { class: 'tdpq-hint' }, selected.description),
  );
}

/**
 * A choice of turnaround, for shops that offer any: how soon the work is ready and what that does to the price.
 * Under it is the day the chosen one would be ready. A shop that offers none has nothing to choose,
 * so the form does not mention it.
 */
export function turnaroundChoice({ t, turnarounds, selectedId, onChoose }) {
  // With none chosen the shop prices its first, which is the case on a page built before the shop offered any.
  const selected = turnarounds.find((item) => item.id === selectedId) ?? turnarounds[0];
  return turnarounds.length > 0 && section(
    t.turnaround,
    h('div', { class: 'tdpq-tiles tdpq-turnarounds' }, turnarounds.map((item) =>
      tile([item.name, item.percent && h('span', { class: 'tdpq-tile-change' }, item.percent)], item.readyBy, item === selected, () => onChoose(item.id)))),
    h('p', { class: 'tdpq-hint' }, format(t.readyBy, selected.readyBy)),
  );
}

export function problem(message) {
  // The words are kept in one piece beside the icon: WordPress swaps an emoji for a picture, which would otherwise split them into columns.
  return h('p', { class: 'tdpq-error tdpq-problem', role: 'alert' }, icon('alert'), h('span', {}, message));
}

/**
 * The fields for asking the shop to price something by hand: notes and who to send the quote to.
 * `details` is what the customer has chosen so far; it is sent along with what they type here.
 * `onSent` is given the name and email typed, so the next request can start with them.
 */
export function requestForm({ t, api, customer, details, onSent, onCancel }) {
  const notes = h('textarea', { class: 'tdpq-input', rows: 4, maxLength: 2000, placeholder: t.notesHint });
  const name = h('input', { class: 'tdpq-input', type: 'text', required: true, maxLength: 100, autocomplete: 'name', value: customer.name });
  const email = h('input', { class: 'tdpq-input', type: 'email', required: true, autocomplete: 'email', value: customer.email });
  // Hidden from people. Programs that fill in every field give themselves away by filling this one.
  const trap = h('input', { type: 'text', name: 'website', tabIndex: -1, autocomplete: 'off', class: 'tdpq-trap', 'aria-hidden': 'true' });
  const message = h('p', { class: 'tdpq-error', role: 'alert' });
  const send = h('button', { type: 'submit', class: 'tdpq-button tdpq-primary tdpq-cta' }, t.sendRequest);
  const field = (label, control) => h('label', { class: 'tdpq-field' }, h('span', { class: 'tdpq-label' }, label), control);

  return h(
    'form',
    {
      class: 'tdpq-request',
      onSubmit: async (event) => {
        event.preventDefault();
        send.disabled = true;
        message.textContent = '';
        try {
          await api.sendRequest({ ...details(), notes: notes.value, name: name.value, email: email.value, website: trap.value });
          onSent({ name: name.value, email: email.value });
        } catch (error) {
          send.disabled = false;
          message.textContent = error.message;
        }
      },
    },
    field(t.notes, notes),
    h('div', { class: 'tdpq-field-row' }, field(t.yourName, name), field(t.yourEmail, email)),
    trap,
    message,
    send,
    onCancel && h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: onCancel }, t.backToPrice),
    h('p', { class: 'tdpq-note' }, t.requestNote),
  );
}

/**
 * The way to be emailed the price on show, offered under "Add to cart": a quiet button that opens a small form
 * asking for an email address. The price is already there to read, and is never held back for an address.
 *
 * `kept` is an object the form holds on to, as for priceBreakdown: the price panel is drawn afresh with every new
 * price, and what was typed, and whether this price has been sent, must outlast that. `key` tells one price from
 * another, so only the price that was emailed is said to have been. `details()` gives what is sent, and may take
 * its time over a picture. `label` and `hint` are the button's words and the form's, for a form that words them its own way.
 */
export function emailQuote({ t, api, customer, kept, key, details, label = t.emailQuote, hint = t.emailQuoteHint }) {
  const box = h('div', { class: 'tdpq-email-quote' });
  const typed = { email: customer.email, name: customer.name, ...kept.typed };

  function draw() {
    if (kept.sent?.key === key) {
      return fill(box, h('p', { class: 'tdpq-email-quote-sent', role: 'status' }, icon('check'), h('span', {}, format(t.emailQuoteSent, kept.sent.heldUntil))));
    }
    if (!kept.open) {
      return fill(box, h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: () => { kept.open = true; draw(); box.querySelector('input').focus(); } }, icon('mail'), label));
    }
    const keep = (name) => (event) => { kept.typed = { ...typed, ...kept.typed, [name]: event.target.value }; };
    const email = h('input', { class: 'tdpq-input', type: 'email', required: true, autocomplete: 'email', value: typed.email, onInput: keep('email') });
    const name = h('input', { class: 'tdpq-input', type: 'text', maxLength: 100, autocomplete: 'name', value: typed.name, onInput: keep('name') });
    // Hidden from people. Programs that fill in every field give themselves away by filling this one.
    const trap = h('input', { type: 'text', name: 'website', tabIndex: -1, autocomplete: 'off', class: 'tdpq-trap', 'aria-hidden': 'true' });
    const message = h('p', { class: 'tdpq-error', role: 'alert' });
    const send = h('button', { type: 'submit', class: 'tdpq-button', disabled: kept.sending === key }, icon('mail'), t.emailQuoteSend);
    const field = (label, control) => h('label', { class: 'tdpq-field' }, h('span', { class: 'tdpq-label' }, label), control);

    fill(box, h(
      'form',
      {
        class: 'tdpq-email-quote-form',
        onSubmit: async (event) => {
          event.preventDefault();
          send.disabled = true;
          kept.sending = key;
          message.textContent = '';
          try {
            const { heldUntil } = await api.saveQuote({
              ...(await details()),
              email: email.value,
              name: name.value,
              website: trap.value,
              // Where the customer's link will open: this page, without whatever followed its address this time.
              page: window.location.origin + window.location.pathname,
            });
            Object.assign(kept, { sent: { key, heldUntil }, open: false, sending: null });
            // The panel may have been drawn again while the email was on its way, and this box left behind.
            kept.draw();
          } catch (error) {
            kept.sending = null;
            send.disabled = false;
            message.textContent = error.message;
          }
        },
      },
      h('p', { class: 'tdpq-hint' }, hint),
      h('div', { class: 'tdpq-field-row' }, field(t.yourEmail, email), field(t.emailQuoteName, name)),
      trap,
      message,
      h(
        'div',
        { class: 'tdpq-email-quote-actions' },
        send,
        h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: () => { kept.open = false; draw(); } }, t.emailQuoteCancel),
      ),
    ));
  }
  kept.draw = draw;
  draw();
  return box;
}

/** What a customer sees once their request has gone to the shop. */
export function requestSent({ t, onAnother }) {
  return h(
    'div',
    { class: 'tdpq-sent', role: 'status' },
    h('span', { class: 'tdpq-drop-mark' }, icon('check')),
    h('p', { class: 'tdpq-drop-title' }, t.requestSentTitle),
    h('p', { class: 'tdpq-muted' }, t.requestSentBody),
    h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: onAnother }, icon('upload'), t.uploadAnother),
  );
}

/**
 * What takes the price panel's place once something is in the cart: the way to the cart, and the way to quote
 * the next part without leaving the page. Someone ordering five parts would otherwise be sent to the cart and
 * have to find their way back five times.
 *
 * `title` is what it says was added, and `note` a line under that, for a quote of several parts where not every one went in.
 */
export function addedToCart({ t, cartUrl, panel, title = t.addedToCart, note = null, anotherLabel = t.quoteAnother, onAnother }) {
  cartChanged();
  return h(
    'div',
    // As tall as what it takes the place of, read from the panel before that is cleared. A panel that
    // shrank would pull up everything measured against it, and the preview beside it would jump.
    { class: 'tdpq-added', role: 'status', style: `--tdpq-kept-height:${contentHeight(panel)}px` },
    h('p', { class: 'tdpq-added-title' }, icon('check'), h('span', {}, title)),
    note && h('p', { class: 'tdpq-hint' }, note),
    h('a', { class: 'tdpq-button tdpq-primary tdpq-cta', href: cartUrl }, icon('cart'), t.viewCart),
    h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: onAnother }, anotherLabel),
  );
}

/** Tells the rest of the page that the cart has something new in it. */
export function cartChanged() {
  // WooCommerce's cart icon in the site's header counts again when it hears this, since the page is not reloaded.
  document.body.dispatchEvent(new CustomEvent('wc-blocks_added_to_cart', { bubbles: true }));
}

/** How tall the inside of an element is as it stands on the page, without its padding. */
function contentHeight(element) {
  const style = getComputedStyle(element);
  return Math.max(0, element.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom));
}

/**
 * The bar a narrow screen keeps at the bottom while the form is scrolled: the total and the main button on
 * one row, always in reach. The price panel itself is drawn the same on every screen and stays in the flow
 * of the page. On a narrow one the style sheet shows the panel's total and button here instead (see
 * .tdpq-bar in quote.css), so the two are never on screen together, and a wide one never shows the bar.
 *
 * A panel with no total, such as one that says what is still needed for a price, has no bar and keeps its
 * own button beside its message.
 *
 * @param panel The price panel. Call `draw` each time it has been drawn.
 */
export function priceBar(panel) {
  const element = h('div', { class: 'tdpq-bar', 'aria-live': 'polite' });
  // The bar's button presses the panel's own, so only the panel says what the button does.
  const pressing = (button) => {
    const copy = button.cloneNode(true);
    if (button instanceof HTMLButtonElement) {
      copy.addEventListener('click', () => button.click());
    }
    return copy;
  };
  return {
    element,
    draw() {
      const total = panel.querySelector(':scope > .tdpq-total, :scope > .tdpq-added > .tdpq-added-title');
      const button = panel.querySelector(':scope > .tdpq-cta, :scope > .tdpq-added > .tdpq-cta');
      fill(element, total && button && [total.cloneNode(true), pressing(button)]);
    },
  };
}

const PICTURE_WIDTH = 480;

/**
 * Copies what a preview is showing into a small picture, as text a request can carry to the shop.
 * `background` fills in behind a preview that is see-through. Returns an empty string if the browser refuses.
 */
export function pictureOf(source, background) {
  try {
    const picture = document.createElement('canvas');
    picture.width = Math.min(PICTURE_WIDTH, source.width);
    picture.height = Math.max(1, Math.round((picture.width / source.width) * source.height));
    const context = picture.getContext('2d');
    context.fillStyle = background;
    context.fillRect(0, 0, picture.width, picture.height);
    context.drawImage(source, 0, 0, picture.width, picture.height);
    return picture.toDataURL('image/jpeg', 0.82);
  } catch {
    return '';
  }
}

/** The lines that make up a price, which every instantly priced service shows the same way. */
function priceRows({ t, price, machineLabel }) {
  const row = (label, value, className = '') => value && h('div', { class: `tdpq-row ${className}` }, h('span', {}, label), h('span', {}, value));
  return [
    row(t.material, price.material),
    row(machineLabel, price.machine),
    row(t.setup, price.setup),
    row(format(t.discount, price.discountPercent), price.discount && `−${price.discount}`, 'tdpq-saving'),
    row(t.minimum, price.minimumTopUp),
    price.turnaround && row(price.turnaround.label, price.turnaround.amount),
    row(t.rounding, price.rounding),
  ];
}

/**
 * The lines of a price, folded away under "How this price is made up".
 * `kept` is an object the form holds on to. It remembers whether the customer left the details open, because the
 * price panel is drawn afresh with every new price and would otherwise close them each time.
 */
export function priceBreakdown({ t, price, machineLabel, kept }) {
  return h(
    'details',
    { class: 'tdpq-breakdown', open: kept.open === true, onToggle: (event) => { kept.open = event.target.open; } },
    h('summary', {}, t.priceDetails),
    priceRows({ t, price, machineLabel }),
  );
}

/** A line under the price telling the customer about the shop's once-per-order charge, when it has one. */
export function orderFeeNote({ t, orderFee }) {
  return orderFee && h('p', { class: 'tdpq-note tdpq-fee-note' }, format(t.orderFeeNote, orderFee));
}

