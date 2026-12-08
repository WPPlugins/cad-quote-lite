import { fill, format, h } from './dom.js';
import { icon } from './icons.js';
import { roughly } from './ui.js';

/**
 * The list of a quote's parts, which a form puts under its preview: each part with its picture, its name, what was
 * chosen for it and its price, or how far it has got, and a way to take it out. Picking one puts it in the
 * preview and the options. Under the list are the ways to add files and to give every part the selected one's choices.
 *
 * A quote of one part has no list. A customer with one file sees the form as it always was, with a way to add
 * another file beside the way to change the one they have.
 *
 * @param parts     The quote's parts (see createParts).
 * @param stateOf   Gives where a part has got to (see order.js).
 * @param cautionOf Gives a few words on what the customer should check about a part before ordering, or nothing.
 * @param choicesOf Gives a part's choices in a few words, such as "PLA · Black · Standard".
 * @param pictureOf Gives a small picture of a part as an address an image can show, or an empty string for none.
 * @param note      Where the form says how uploads are going and why a file was turned away (see dropzone).
 * @param onPick, onRemove Called with a part.
 * @param onAdd, onReplace, onShare Called to add files, to swap the one file for another, and to give every part the selected one's choices.
 */
export function partsList({ t, parts, stateOf, choicesOf, cautionOf, pictureOf, note, onPick, onRemove, onAdd, onReplace, onShare }) {
  const count = h('span', { class: 'tdpq-label-value' });
  const heading = h('h3', { class: 'tdpq-label' }, t.partsTitle, count);
  const list = h('ul', { class: 'tdpq-parts-list' });
  // The buttons are made once and stay, so that one being pressed from the keyboard is not replaced under the customer.
  const replace = h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: onReplace }, icon('upload'), t.uploadAnother);
  const addLabel = h('span');
  const add = h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: onAdd }, icon('plus'), addLabel);
  const share = h('button', { type: 'button', class: 'tdpq-button tdpq-quiet', onClick: onShare }, t.partsShare);
  // Read out by a screen reader when the list changes, and seen by nobody: the change itself is what sighted customers see.
  const said = h('p', { class: 'tdpq-said', role: 'status' });
  const element = h('section', { class: 'tdpq-parts', 'aria-label': t.partsLabel }, heading, list, h('div', { class: 'tdpq-parts-actions' }, replace, add, share), note, said);
  /** Each part's row as last drawn, and the part that was selected then. */
  let rows = new Map();
  let shown = null;

  function row(part) {
    const state = stateOf(part);
    const selected = part === parts.selected();
    const picture = part.ready ? pictureOf(part) : '';
    const under = {
      reading: () => h('span', { class: 'tdpq-part-note' }, t.uploading),
      problem: () => h('span', { class: 'tdpq-part-note tdpq-error' }, icon('alert'), h('span', {}, state.message)),
      sent: () => h('span', { class: 'tdpq-part-note tdpq-part-done' }, icon('check'), h('span', {}, t.requestSentTitle)),
    }[state.kind] ?? (() => {
      // What needs a look comes before the choices: in a list of twenty, it is the only sign that this part does.
      const caution = cautionOf(part);
      return caution
        ? h('span', { class: 'tdpq-part-note tdpq-part-caution' }, icon('alert'), h('span', {}, caution))
        : h('span', { class: 'tdpq-part-note' }, choicesOf(part));
    });
    const figures = {
      // The shop's guess while the exact price is worked out, written as one.
      pricing: () => [state.guess ? h('strong', {}, roughly(t, state.guess.total)) : h('span', { class: 'tdpq-skeleton', 'aria-label': t.calculating })],
      priced: () => [h('strong', {}, state.price.total), h('span', {}, format(t.partsEach, state.price.quantity, state.price.unit))],
      added: () => [h('strong', {}, state.price.total), h('span', { class: 'tdpq-part-done' }, icon('check'), t.partsInCart)],
      unpriced: () => [h('span', {}, format(t.partsQuantity, part.quantity))],
    }[state.kind]?.();
    const body = [
      h('span', { class: `tdpq-part-picture${part.ready ? '' : ' tdpq-skeleton'}` }, picture ? h('img', { src: picture, alt: '' }) : part.ready && icon('cube')),
      h('span', { class: 'tdpq-part-text' }, h('span', { class: 'tdpq-part-name', title: part.fileName }, part.fileName), under()),
      figures && h('span', { class: 'tdpq-part-figures' }, figures),
    ];
    return h(
      'li',
      { class: `tdpq-part${selected ? ' tdpq-part-selected' : ''}` },
      // A part still being read has nothing to show yet, so it cannot be picked.
      part.ready
        ? h('button', { type: 'button', class: 'tdpq-part-pick', 'aria-current': selected ? 'true' : null, onClick: () => onPick(part) }, body)
        : h('div', { class: 'tdpq-part-pick' }, body),
      h('button', { type: 'button', class: 'tdpq-part-remove', title: t.partsRemove, 'aria-label': format(t.partsRemoveNamed, part.fileName), onClick: () => onRemove(part) }, icon('close')),
    );
  }

  /** Where the keyboard is in the list, as a function that puts it back there once the rows have been drawn again. */
  function heldFocus() {
    const at = [...rows].findIndex(([, item]) => item.contains(document.activeElement));
    if (at < 0) {
      return () => {};
    }
    const part = [...rows.keys()][at];
    const control = document.activeElement.className;
    return () => {
      // The row of a part that was taken out gives its place to the one that moved up into it.
      const item = rows.get(part) ?? [...rows.values()][Math.min(at, rows.size - 1)];
      (item?.getElementsByClassName(control)[0] ?? item?.querySelector('button') ?? add).focus();
    };
  }

  /** Scrolls the list, and never the page, until a row is in sight. */
  function reveal(item) {
    list.scrollTop = Math.min(item.offsetTop, Math.max(list.scrollTop, item.offsetTop + item.offsetHeight - list.clientHeight));
    list.scrollLeft = Math.min(item.offsetLeft, Math.max(list.scrollLeft, item.offsetLeft + item.offsetWidth - list.clientWidth));
  }

  return {
    element,
    /** Says something to a customer who is listening and not looking, such as which part is now on show. */
    say(text) {
      said.textContent = text;
    },
    draw() {
      const all = parts.all();
      const several = all.length > 1;
      const refocus = heldFocus();
      rows = new Map(several ? all.map((part) => [part, row(part)]) : []);
      count.textContent = all.length;
      fill(list, ...rows.values());
      heading.hidden = !several;
      list.hidden = !several;
      replace.hidden = several;
      share.hidden = !several;
      addLabel.textContent = several ? t.partsAdd : t.partsAddAnother;
      refocus();
      if (shown !== parts.selected() && rows.has(parts.selected())) {
        reveal(rows.get(parts.selected()));
      }
      shown = parts.selected();
    },
  };
}
