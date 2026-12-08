import { h } from '../dom.js';
import { checkbox, deletionWarning, field, gramPriceInput, itemList, perGram, select, textInput } from './fields.js';
import { printerOf } from './machines.js';

/** Common filament colours, offered as one-click additions. */
const PALETTE = [
  ['Black', '#1a1a1a'], ['White', '#f4f4f4'], ['Grey', '#8a8a8a'], ['Red', '#d93030'], ['Orange', '#ff8a00'],
  ['Yellow', '#f2d21b'], ['Green', '#35a83a'], ['Blue', '#1e5fd8'], ['Purple', '#7b3fc4'], ['Pink', '#ea5fb5'],
];

/** Starting points for a new material: name, description, and words to look for in the slicer's filament names. */
const STARTERS = [
  ['PLA', 'Easy to print with a great finish. Best for most parts.', ['PLA Basic', 'PLA']],
  ['PETG', 'Tough and weather resistant. Good for functional parts.', ['PETG Basic', 'PETG']],
  ['ABS', 'Handles heat up to about 100°C and takes knocks.', ['ABS']],
  ['TPU', 'Flexible and shock absorbing.', ['TPU 95A', 'TPU']],
];

const blank = () => ({ id: null, name: '', description: '', priceCentsPerKg: 0, filamentPreset: '', enabled: true, colours: [] });

function colourEditor(draft, edited) {
  const has = (name) => draft.colours.some((colour) => colour.name.toLowerCase() === name.toLowerCase());
  const add = (name, hex) => {
    if (name.trim() && !has(name.trim())) {
      draft.colours.push({ name: name.trim(), hex, inStock: true });
      edited(true);
    }
  };
  const custom = { name: '', hex: '#3b82f6' };
  /** Adds the colour being typed, or says at the box why it cannot be added, so the button never does nothing in silence. */
  const addCustom = () => {
    const name = custom.name.trim();
    nameInput.setCustomValidity(name === '' ? 'Give the colour a name first.' : has(name) ? `This material already has a colour called ${name}.` : '');
    if (nameInput.reportValidity()) {
      add(name, custom.hex);
    }
  };
  const nameInput = h('input', {
    type: 'text',
    placeholder: 'Colour name',
    'aria-label': 'Colour name',
    onInput: (event) => {
      custom.name = event.target.value;
      nameInput.setCustomValidity('');
    },
    onKeydown: (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        addCustom();
      }
    },
  });

  return h(
    'div',
    { class: 'tdpq-colours' },
    h('span', { class: 'tdpq-field-label' }, 'Colours'),
    h(
      'div',
      { class: 'tdpq-chips' },
      draft.colours.length === 0 && h('span', { class: 'description' }, 'No colours yet. Add at least one so customers can order this material.'),
      draft.colours.map((colour, index) =>
        h(
          'span',
          { class: `tdpq-chip ${colour.inStock ? '' : 'tdpq-chip-out'}` },
          h('input', {
            type: 'color',
            class: 'tdpq-chip-swatch',
            value: colour.hex,
            title: 'Change colour',
            'aria-label': `Colour of ${colour.name}`,
            onInput: (event) => { colour.hex = event.target.value; edited(); },
          }),
          h('button', {
            type: 'button',
            class: 'tdpq-chip-name',
            title: colour.inStock ? 'In stock. Click to mark out of stock.' : 'Out of stock. Click to mark in stock.',
            onClick: () => { colour.inStock = !colour.inStock; edited(true); },
          }, colour.name, !colour.inStock && h('em', {}, ' out of stock')),
          h('button', {
            type: 'button',
            class: 'tdpq-chip-remove',
            'aria-label': `Remove ${colour.name}`,
            onClick: () => { draft.colours.splice(index, 1); edited(true); },
          }, '×'),
        )),
    ),
    h(
      'div',
      { class: 'tdpq-add-colour' },
      PALETTE.filter(([name]) => !has(name)).map(([name, hex]) =>
        h('button', { type: 'button', class: 'tdpq-quick', title: `Add ${name}`, 'aria-label': `Add ${name}`, style: `background:${hex}`, onClick: () => add(name, hex) })),
      h('span', { class: 'tdpq-custom' },
        h('input', { type: 'color', value: custom.hex, 'aria-label': 'Custom colour', onInput: (event) => { custom.hex = event.target.value; } }),
        nameInput,
        h('button', { type: 'button', class: 'button', onClick: addCustom }, 'Add colour')),
    ),
  );
}

/** The closed line for a material: its price and a dot per colour, hollow when out of stock. */
function summary(app, material) {
  return [
    h('span', {}, `${app.config.currencySymbol}${perGram(material.priceCentsPerKg)} per gram`),
    h(
      'span',
      { class: 'tdpq-dots', title: material.colours.map((colour) => colour.name).join(', ') },
      material.colours.map((colour) =>
        h('span', { class: `tdpq-dot ${colour.inStock ? '' : 'tdpq-dot-out'}`, style: `--dot:${colour.hex}` })),
    ),
    material.colours.length === 0 && h('span', { class: 'tdpq-badge tdpq-badge-warn' }, 'No colours'),
  ];
}

export function materialsTab(app) {
  // A material has one slicer filament, so the choices are the ones for the shop's first printer.
  const filaments = app.compatible('filaments', printerOf(app)?.printerPreset ?? '');

  const startNew = (name = '', description = '', hints = []) => {
    const match = hints.map((hint) => filaments.find(([, label]) => label.includes(hint))).find(Boolean);
    app.drafts.set(`material:new${Date.now()}`, { ...blank(), name, description, filamentPreset: match?.[0] ?? '' });
    app.render();
  };

  return h(
    'div',
    { class: 'tdpq-tab' },
    h('p', { class: 'description' }, 'Customers see materials in this order. Drag a line to move it, and click one to edit its price and colours.'),
    itemList(app, {
      kind: 'material',
      path: '/materials',
      items: app.server.materials,
      newLabel: 'New material',
      summary: (material) => summary(app, material),
      deleteQuestion: (material) => deletionWarning(`${material.name} and all its colours`),
      body: (draft, edited) => [
        h(
          'div',
          { class: 'tdpq-row' },
          field('Name', textInput(draft, 'name', edited, { placeholder: 'PLA' })),
          field('Price', gramPriceInput(draft, 'priceCentsPerKg', edited, app.config.currencySymbol)),
          field('Slicer filament', select(draft, 'filamentPreset', filaments, () => edited(), 'Choose a filament'), 'For your first printer. If you run different printer models, add a material for each model.'),
          checkbox(draft, 'enabled', edited, 'Offer to customers'),
        ),
        field('Description', textInput(draft, 'description', edited, { class: 'large-text', placeholder: 'One line customers see when they pick this material' })),
        colourEditor(draft, edited),
      ],
    }),
    h(
      'div',
      { class: 'tdpq-add' },
      h('button', { type: 'button', class: 'button button-secondary', onClick: () => startNew() }, 'Add material'),
      h('span', { class: 'description' }, 'or start from:'),
      STARTERS.map(([name, description, hints]) =>
        h('button', { type: 'button', class: 'button-link', onClick: () => startNew(name, description, hints) }, name)),
    ),
  );
}
