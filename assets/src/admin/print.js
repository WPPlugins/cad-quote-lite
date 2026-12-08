import { h } from '../dom.js';
import { checkbox, field, numberInput, select, textInput } from './fields.js';
import { machinesTab, printerOf } from './machines.js';
import { materialsTab } from './materials.js';
import { pricingPage } from './pricing.js';
import { profilesTab } from './profiles.js';
import { rowList, saveButton, serviceTab, settingsDraft } from './settings.js';
import { slicerStats } from './slicer-stats.js';
import { subscriptionPanel } from './subscription.js';

/** How 3D printing is sold: with the price on the page, by quote request, or whichever the customer prefers. */
const PRINT_CHECKOUTS = [
  ['instant', 'Show a price and add to cart'],
  ['either', 'Show a price, and let customers ask for a quote instead'],
  ['request', 'Quote requests only: you price every job'],
];

/** One line on the slicing plan in use: its name, how much of this month's allowance is used, and when it resets. */
function planSummary(account) {
  if (!account || account.problem) {
    return null;
  }
  const count = new Intl.NumberFormat();
  const date = (iso) => new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' });
  const parts = [`Plan: ${account.plan}`];
  if (account.monthlySlices === null) {
    parts.push('unlimited quotes');
  } else {
    parts.push(`${count.format(account.slicesUsed)} of ${count.format(account.monthlySlices)} quotes used this month`);
    parts.push(`resets ${date(account.resetsAt)}`);
  }
  if (account.expiresAt) {
    parts.push(`expires ${date(account.expiresAt)}`);
  }
  const nearlyOut = account.monthlySlices !== null && account.slicesUsed >= account.monthlySlices * 0.9;
  return h('p', { class: nearlyOut ? 'tdpq-status-bad' : 'description' }, parts.join(' \u00b7 '));
}

/** The slicing service the prices come from. */
function slicerPage(app) {
  const draft = settingsDraft(app);
  const edited = () => {};
  const connected = !app.presetError && app.vendors.length > 0;
  const { hosted } = app.server.subscription;
  const ownSlicer = app.server.settings.slicerUrl !== '';

  return [
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Slicing service'),
      h('p', { class: 'description' }, 'The service that works out print time and material for each upload.'),
      h('p', { class: connected ? 'tdpq-status-ok' : 'tdpq-status-bad' },
        connected ? `Connected. ${app.vendors.length} printer brands available.` : (app.presetError ?? 'Not connected yet.')),
      planSummary(app.server.account),
      // A shop whose service is not the hosted one is not nagged with plans; they stay one click away.
      // It stays open once the plans have been asked for, or showing them would fold them away again.
      ownSlicer && !hosted ? h('details', { open: app.plansAsked }, h('summary', {}, 'Use the hosted service instead'), subscriptionPanel(app)) : subscriptionPanel(app),
      h(
        'details',
        // Open too while an address or key has been typed and not saved, so a refusal is read beside the box at fault.
        { open: (ownSlicer && !hosted) || draft.slicerUrl !== app.server.settings.slicerUrl || draft.slicerApiKey !== '' },
        h('summary', {}, app.ownSlicer?.summary(hosted) ?? 'Advanced'),
        h('p', { class: 'description' }, app.ownSlicer?.help ?? 'The address and key of the slicing service this site uses. Connecting above fills these in for you.'),
        h(
          'div',
          { class: 'tdpq-row' },
          field('Address', textInput(draft, 'slicerUrl', edited, { placeholder: 'https://slicer.example.com' })),
          field('API key', textInput(draft, 'slicerApiKey', edited, {
            type: 'password',
            autocomplete: 'new-password',
            placeholder: app.server.settings.hasSlicerApiKey ? 'Saved. Type to replace it.' : '',
          })),
        ),
      ),
    ),
    saveButton(app),
    // Only once a service is connected: before that there is nothing to report on.
    connected && slicerStats(app),
  ];
}

/** How customers order a print, and the strengths they can pick. */
function optionsPage(app) {
  const draft = settingsDraft(app);
  const edited = () => {};
  const redraw = () => app.render();

  return [
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Checkout'),
      h('p', { class: 'description' }, 'Whether customers buy at the price shown, or ask you for a quote.'),
      h(
        'div',
        { class: 'tdpq-row' },
        field(
          '3D printing checkout',
          select(draft.pricing, 'printCheckout', PRINT_CHECKOUTS, edited),
          'With quote requests only, customers do not see a price. You still see the plugin\'s estimate.',
        ),
      ),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Which way up'),
      h('p', { class: 'description' }, 'Models are often drawn standing the way they are used. Printed like that, some need a lot of support, which adds plastic, print time and cost. Supports are only ever added where the slicer finds an overhang.'),
      h('div', { class: 'tdpq-row tdpq-row-checks' }, checkbox(draft, 'orientParts', edited, 'Turn each part the way up that needs the least support before pricing it')),
      h('p', { class: 'description' }, 'A part that already prints well is left as drawn. Customers see the part turned in the preview.'),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Strength options'),
      h('p', { class: 'description' }, 'The infill levels customers can pick, in the order shown.'),
      rowList(draft.strengths, () => ({ label: '', infill: 20 }), (row) => [
        textInput(row, 'label', edited, { placeholder: 'Strong' }),
        numberInput(row, 'infill', edited, { min: 0, max: 100 }),
        '% infill',
      ], 'Add strength option', redraw),
    ),
    saveButton(app),
  ];
}

/** Everything about 3D printing: what is printed with, at what quality, on which printer, and how it is ordered. */
export function printTab(app) {
  return serviceTab(app, {
    id: 'print',
    name: '3D printing',
    pricing: 'Customers upload a 3D model and get a price straight away. A slicer works out the print time and material, and you set what each costs.',
    sections: [
      ['machines', 'Machines', () => machinesTab(app, 'print')],
      ['materials', 'Materials', () => materialsTab(app)],
      ['quality', 'Quality levels', () => profilesTab(app)],
      ['pricing', 'Pricing', () => pricingPage(app, 'print')],
      ['slicer', 'Slicer', () => slicerPage(app)],
      ['options', 'Options', () => optionsPage(app)],
    ],
  });
}

/** What 3D printing needs before it can give a price. */
function printSteps(app) {
  const { materials, profiles } = app.server;
  const connected = !app.presetError && app.vendors.length > 0;
  return [
    { label: 'Connect the slicing service', done: connected, tab: 'print', section: 'slicer' },
    { label: 'Add your printer', done: Boolean(printerOf(app)), tab: 'print', section: 'machines' },
    { label: 'Add a material with at least one colour', done: materials.some((material) => material.enabled && material.colours.some((colour) => colour.inStock)), tab: 'print', section: 'materials' },
    { label: 'Add a quality level', done: profiles.some((profile) => profile.enabled), tab: 'print', section: 'quality' },
  ];
}

/**
 * 3D printing as the admin screen knows it. Every service is described this way: its id, its name on a tab
 * and inside a sentence, what builds its tab, what its machines are like (see machines.js) and its setup steps.
 */
export const printService = {
  id: 'print',
  name: '3D printing',
  inSentence: '3D printing',
  tab: printTab,
  steps: printSteps,
  machines: {
    example: 'Bambu Lab P1S',
    newLabel: 'New printer',
    addLabel: 'Add printer',
    intro: 'The printers you run. Each quality level is printed on one of them.',
    size: 'Build volume',
    sides: ['Width', 'Depth', 'Height'],
    materials: (app) => app.server.materials,
    feesHelp: 'These are added to, and compared with, the ones on the quality level: the setup fees add up and the higher minimum applies.',
    extraHelp: 'Anything else it costs you to run this machine, such as power per hour or handling per part. Customers see these inside the machine cost, not as separate lines.',
  },
};
