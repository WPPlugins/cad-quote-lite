import { h } from '../dom.js';

export const toDollars = (cents) => (cents / 100).toFixed(2);
/** What was typed as it stands, in cents. An amount that is not allowed is for the server to refuse by name, never for this to change. */
export const toCents = (dollars) => Math.round(Number.parseFloat(dollars) * 100) || 0;

/** The most any one price or fee can be, in the shop's currency, as the server holds it to. */
const MOST_MONEY = 1000000;

/**
 * Whether every number box inside `scope` holds something its limits allow. The first that does not is brought
 * into view with the browser's own message beside it, which says what is allowed there.
 * A box's step only sets what its arrows do, so a number between two steps is fine.
 */
export function numbersAllowed(scope) {
  const wrong = [...scope.querySelectorAll('input[type="number"]')]
    .find(({ validity }) => validity.rangeUnderflow || validity.rangeOverflow || validity.badInput);
  wrong?.reportValidity();
  return !wrong;
}

/** Every field's label and help carry an id of their own, for its box to be named and described by. */
let fields = 0;

/**
 * A labelled control, with a line of help under it where one is given.
 * The box is named by the label alone and described by the help. Left to itself a screen reader would read the
 * whole of both, and any currency sign between them, as the box's name.
 */
export function field(label, control, hint) {
  const id = `tdpq-field-${(fields += 1)}`;
  const box = control.matches?.('input, select, textarea') ? control : control.querySelector?.('input, select, textarea');
  box?.setAttribute('aria-labelledby', `${id}-label`);
  if (box && hint) {
    box.setAttribute('aria-describedby', `${id}-help`);
  }
  return h('label', { class: 'tdpq-field' }, h('span', { class: 'tdpq-field-label', id: `${id}-label` }, label), control, hint && h('span', { class: 'description', id: `${id}-help` }, hint));
}

/** A text input bound to `target[key]`. `onEdit` is told about every change. */
export function textInput(target, key, onEdit, props = {}) {
  return h('input', {
    type: 'text',
    class: 'regular-text',
    value: target[key] ?? '',
    onInput: (event) => {
      target[key] = event.target.value;
      onEdit();
    },
    ...props,
  });
}

/**
 * A money input shown in dollars and stored in cents on `target[key]`.
 * With `optional`, an empty box is stored as null, meaning there is no price at all, which is not the same as a price of 0.
 */
export function moneyInput(target, key, onEdit, symbol, { optional = false } = {}) {
  const none = optional && target[key] === null;
  return h(
    'span',
    { class: 'tdpq-money' },
    symbol,
    h('input', {
      type: 'number',
      min: 0,
      max: MOST_MONEY,
      step: 0.01,
      value: none ? '' : toDollars(target[key] ?? 0),
      onInput: (event) => {
        target[key] = optional && event.target.value.trim() === '' ? null : toCents(event.target.value);
        onEdit();
      },
    }),
  );
}

/** A multi-line text box bound to `target[key]`. */
export function textArea(target, key, onEdit, props = {}) {
  return h('textarea', {
    class: 'large-text',
    rows: 3,
    value: target[key] ?? '',
    onInput: (event) => {
      target[key] = event.target.value;
      onEdit();
    },
    ...props,
  });
}

export function numberInput(target, key, onEdit, props = {}) {
  return h('input', {
    type: 'number',
    class: 'small-text',
    value: target[key] ?? 0,
    onInput: (event) => {
      target[key] = Number(event.target.value);
      onEdit();
    },
    ...props,
  });
}

export function checkbox(target, key, onEdit, label) {
  return h(
    'label',
    { class: 'tdpq-check' },
    h('input', {
      type: 'checkbox',
      checked: Boolean(target[key]),
      onChange: (event) => {
        target[key] = event.target.checked;
        onEdit();
      },
    }),
    ` ${label}`,
  );
}

/**
 * A dropdown bound to `target[key]`. `options` is a list of [value, label] pairs. A saved value that is
 * no longer on offer stays visible, marked as unavailable, rather than silently changing.
 */
export function select(target, key, options, onEdit, placeholder) {
  const current = target[key] ?? '';
  const known = options.some(([value]) => value === current);
  return h(
    'select',
    {
      onChange: (event) => {
        target[key] = event.target.value;
        onEdit(event.target.value);
      },
    },
    placeholder && h('option', { value: '', selected: current === '' }, placeholder),
    !known && current !== '' && h('option', { value: current, selected: true }, `${current} (unavailable)`),
    options.map(([value, label]) => h('option', { value, selected: value === current }, label)),
  );
}

/** Dollars per gram, shown with at least two decimals, from the stored cents per kilogram. */
export const perGram = (centsPerKg) => (centsPerKg / 100000).toFixed(3).replace(/0$/, '');

/** A price per gram input, stored on `target[key]` as cents per kilogram so no precision is lost. */
export function gramPriceInput(target, key, onEdit, symbol) {
  return h(
    'span',
    { class: 'tdpq-money' },
    symbol,
    h('input', {
      type: 'number',
      min: 0,
      max: MOST_MONEY / 1000,
      step: 0.001,
      value: perGram(target[key] ?? 0),
      onInput: (event) => {
        target[key] = Math.round(Number.parseFloat(event.target.value) * 100000) || 0;
        onEdit();
      },
    }),
    'per gram',
  );
}

/**
 * Puts the cursor in the box a refusal is about, where the refusal names one: the box inside `scope` whose label
 * the message holds, and the longest such label when several do. A message that names no box moves nothing.
 * `bringIntoView` is for when the message itself stays in sight wherever the page is scrolled to.
 */
export function focusBoxNamedIn(scope, message, bringIntoView = false) {
  const named = [...scope.querySelectorAll('label.tdpq-field')]
    .map((label) => ({ label, name: label.querySelector('.tdpq-field-label')?.textContent ?? '' }))
    .filter(({ name }) => name !== '' && message.includes(name))
    .sort((one, other) => other.name.length - one.name.length)[0];
  named?.label.querySelector('input, select, textarea')?.focus({ preventScroll: !bringIntoView });
}

/**
 * What the shop owner is asked before deleting something customers order from: what deleting does, which a bare
 * "Delete?" does not say, and the gentler way to stop offering it.
 *
 * @param what    What is being deleted, such as its name.
 * @param options also: one more sentence about this deletion.
 *                byHand: set where the shop prices each job itself, so nothing of it is ever in a cart.
 */
export function deletionWarning(what, { also = null, byHand = false } = {}) {
  return [
    [`Delete ${what}?`, also].filter(Boolean).join(' '),
    byHand
      ? 'Customers can no longer ask for it. Requests and orders you already have keep their own copy.'
      : 'It is removed from any customer\'s cart that holds it. Orders already placed keep their own copy.',
    'To stop offering it without deleting it, cancel this and untick "Offer to customers".',
  ].join('\n\n');
}

/**
 * A compact, reorderable list of items, one line each. Clicking a line opens it for editing in place.
 *
 * Unsaved edits live in `app.drafts` under the item's key from the first change until they are saved or
 * discarded, so saving or reordering never discards what is being typed elsewhere. An item put back exactly
 * as it was saved has nothing unsaved. Where each item with a draft is found is noted in `app.places`, for
 * the bar that says what is unsaved on every tab.
 *
 * @param app      Shared admin state.
 * @param options  kind: key prefix, such as "material".
 *                 path: API path for the collection, such as "/materials".
 *                 items: saved items in display order.
 *                 newLabel: heading for an item that has no name yet.
 *                 summary(item): what to show on the closed line, after the name.
 *                 body(draft, edited): the fields. Call edited() after changing the draft,
 *                                      or edited(true) when the fields need drawing again.
 *                 deleteQuestion(item): the confirmation shown before deleting.
 *                 heading(item): the heading an item is listed under, or '' for none. A heading is shown
 *                                above the first of each run of items that share it.
 *                 save(method, path, body, after, at): how changes are sent, for a list that is not part
 *                                                      of the main saved state. Defaults to app.save. `at` is
 *                                                      passed on to app.change, so a refusal is shown in the item.
 */
export function itemList(app, { kind, path, items, newLabel, summary, body, deleteQuestion, heading = () => '', save = app.save }) {
  const rows = items.map((item) => ({ item, key: `${kind}:${item.id}` }));
  for (const [key, draft] of app.drafts) {
    if (key.startsWith(`${kind}:new`)) {
      rows.push({ item: draft, key });
    }
  }
  const savedIds = items.map((item) => item.id);
  const saveOrder = (ids) => save('POST', `${path}/order`, { ids });

  /** Moves one saved item to sit before another, or to the end when `beforeId` is null. */
  const move = (id, beforeId) => {
    const ids = savedIds.filter((other) => other !== id);
    ids.splice(beforeId === null ? ids.length : ids.indexOf(beforeId), 0, id);
    if (ids.join() !== savedIds.join()) {
      saveOrder(ids);
    }
  };

  const row = ({ item, key }, index) => {
    const isNew = item.id === null;
    const open = isNew || app.open.has(key);
    const draft = app.drafts.get(key) ?? structuredClone(item);
    // It goes by its saved name there while its name box is empty, and a new one by what its kind is called.
    const note = () => app.places.set(key, { tab: app.tab, section: app.sections[app.tab], label: item.name || newLabel });
    if (app.drafts.has(key)) {
      note();
    }
    const toggle = () => {
      app.open.has(key) ? app.open.delete(key) : app.open.add(key);
      app.render();
    };

    const saveButton = h('button', {
      type: 'button',
      class: 'button button-primary',
      disabled: !app.drafts.has(key),
      onClick: (event) => {
        if (!numbersAllowed(event.currentTarget.closest('.tdpq-item'))) {
          return;
        }
        // Switched off at once, so a double click cannot save a new item twice. A refused save redraws the list, which brings the button back.
        event.currentTarget.disabled = true;
        save('POST', path, draft, () => {
          app.drafts.delete(key);
          app.open.delete(key);
        }, key);
      },
    }, 'Save');
    const badge = h('span', { class: 'tdpq-badge tdpq-badge-warn', hidden: isNew || !app.drafts.has(key) }, 'Unsaved changes');
    const discardButton = h('button', {
      type: 'button',
      class: 'button',
      hidden: isNew || !app.drafts.has(key),
      onClick: () => {
        app.drafts.delete(key);
        app.render();
      },
    }, 'Discard changes');
    // Why the last save or delete was refused, beside the buttons that were pressed, until the item is edited again.
    const problem = app.placedNotice(key);
    const edited = (redraw = false) => {
      if (problem) {
        problem.remove();
      }
      const changed = isNew || JSON.stringify(draft) !== app.asSaved.get(key);
      if (changed) {
        app.drafts.set(key, draft);
        note();
      } else {
        app.drafts.delete(key);
      }
      saveButton.disabled = !changed;
      badge.hidden = isNew || !changed;
      discardButton.hidden = isNew || !changed;
      app.showUnsaved();
      if (redraw) {
        app.render();
      }
    };
    const remove = () => {
      if (isNew) {
        app.drafts.delete(key);
        app.render();
      } else if (window.confirm(deleteQuestion(item))) {
        save('DELETE', `${path}/${item.id}`, null, () => {
          app.drafts.delete(key);
          app.open.delete(key);
        }, key);
      }
    };

    const stepper = (label, symbol, beforeId, available) =>
      h('button', {
        type: 'button',
        class: 'tdpq-move',
        'aria-label': `${label} ${item.name}`,
        title: label,
        disabled: !available,
        onClick: (event) => {
          event.stopPropagation();
          move(item.id, beforeId);
        },
      }, symbol);

    const fields = open && body(draft, edited);
    // The item as it was saved is noted once its fields are built, because building them may fill in what an older item lacks.
    if (open && !app.drafts.has(key)) {
      app.asSaved.set(key, JSON.stringify(draft));
    }

    const element = h(
      'div',
      { class: `tdpq-item ${open ? 'tdpq-item-open' : ''} ${item.enabled ? '' : 'tdpq-item-hidden'}` },
      h(
        'div',
        { class: 'tdpq-item-head', draggable: !isNew && !open, onClick: isNew ? null : toggle },
        !isNew && h('span', { class: 'tdpq-grip', title: 'Drag to reorder', 'aria-hidden': 'true' }, '⠇'),
        h('strong', { class: 'tdpq-item-name' }, item.name || newLabel),
        h('span', { class: 'tdpq-item-summary' }, isNew ? null : summary(item)),
        !isNew && !item.enabled && h('span', { class: 'tdpq-badge' }, 'Not offered'),
        badge,
        !isNew && stepper('Move up', '↑', savedIds[index - 1] ?? null, index > 0),
        !isNew && stepper('Move down', '↓', savedIds[index + 2] ?? null, index < savedIds.length - 1),
        !isNew && h('button', { type: 'button', class: 'button button-small', onClick: (event) => { event.stopPropagation(); toggle(); } }, open ? 'Close' : 'Edit'),
      ),
      open && h(
        'div',
        { class: 'tdpq-item-body' },
        fields,
        problem,
        h('div', { class: 'tdpq-actions' }, saveButton, discardButton, h('button', { type: 'button', class: 'button-link button-link-delete', onClick: remove }, isNew ? 'Discard' : 'Delete')),
      ),
    );

    if (!isNew) {
      const head = element.firstChild;
      head.addEventListener('dragstart', (event) => {
        app.dragging = { kind, id: item.id };
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(item.id));
      });
      head.addEventListener('dragend', () => { app.dragging = null; });
      element.addEventListener('dragover', (event) => {
        if (app.dragging?.kind !== kind || app.dragging.id === item.id) {
          return;
        }
        event.preventDefault();
        const box = element.getBoundingClientRect();
        const after = event.clientY > box.top + box.height / 2;
        element.classList.toggle('tdpq-drop-before', !after);
        element.classList.toggle('tdpq-drop-after', after);
      });
      element.addEventListener('dragleave', () => element.classList.remove('tdpq-drop-before', 'tdpq-drop-after'));
      element.addEventListener('drop', (event) => {
        event.preventDefault();
        const after = element.classList.contains('tdpq-drop-after');
        element.classList.remove('tdpq-drop-before', 'tdpq-drop-after');
        if (app.dragging?.kind === kind) {
          move(app.dragging.id, after ? savedIds[index + 1] ?? null : item.id);
        }
      });
    }
    return element;
  };

  return h('div', { class: 'tdpq-list' }, rows.flatMap((entry, index) => {
    const title = heading(entry.item) ?? '';
    const startsRun = title !== '' && (index === 0 || (heading(rows[index - 1].item) ?? '') !== title);
    return startsRun ? [h('div', { class: 'tdpq-list-heading' }, title), row(entry)] : [row(entry)];
  }));
}
