import { h } from '../dom.js';
import { checkbox, deletionWarning, field, gramPriceInput, itemList, moneyInput, perGram, select, textInput, toDollars } from './fields.js';

const blank = (machineId) => ({
  id: null,
  machineId,
  name: '',
  detail: '',
  processPreset: '',
  machineCentsPerHour: 0,
  setupFeeCents: 0,
  minimumUnitPriceCents: 0,
  materialSurchargeCentsPerKg: 0,
  enabled: true,
});

/** "BBL/0.16mm Optimal @BBL X1C" gives "0.16 mm", the layer height customers see beside the name. */
function layerHeightFrom(processId) {
  const match = /(\d+(?:\.\d+)?)mm/.exec(processId);
  return match ? `${match[1]} mm` : '';
}

/** The quality levels customers pick from. Each belongs to one printer, which decides the slicer processes on offer. */
export function profilesTab(app) {
  const symbol = app.config.currencySymbol;
  const printers = app.machines.filter((machine) => machine.service === 'print');
  const printer = (id) => printers.find((machine) => machine.id === id);

  if (printers.length === 0) {
    return h(
      'div',
      { class: 'tdpq-tab' },
      h('p', { class: 'description' }, 'A quality level is printed on one of your printers, so add a printer first. ', h('button', {
        type: 'button',
        class: 'button-link',
        onClick: () => {
          app.sections.print = 'machines';
          app.render();
        },
      }, 'Open Machines')),
    );
  }

  return h(
    'div',
    { class: 'tdpq-tab' },
    h('p', { class: 'description' }, 'Customers see quality levels in this order. Finer layers take longer, so the slicer works out the time and you set what an hour of printing costs.'),
    itemList(app, {
      kind: 'profile',
      path: '/profiles',
      items: app.server.profiles,
      newLabel: 'New quality level',
      summary: (profile) => [
        // Only worth saying which printer when there is more than one.
        printers.length > 1 && h('span', {}, printer(profile.machineId)?.name),
        profile.detail && h('span', {}, profile.detail),
        h('span', {}, `${symbol}${toDollars(profile.machineCentsPerHour)} per hour`),
        profile.materialSurchargeCentsPerKg > 0 && h('span', {}, `+${symbol}${perGram(profile.materialSurchargeCentsPerKg)} per gram`),
        profile.minimumUnitPriceCents > 0 && h('span', {}, `minimum ${symbol}${toDollars(profile.minimumUnitPriceCents)}`),
      ],
      deleteQuestion: (profile) => deletionWarning(`the ${profile.name} quality level`),
      body: (draft, edited) => {
        const detail = textInput(draft, 'detail', edited, { class: 'small-text tdpq-detail', placeholder: '0.16 mm' });
        return [
          h(
            'div',
            { class: 'tdpq-row' },
            field('Name', textInput(draft, 'name', edited, { placeholder: 'Standard' })),
            field('Shown beside name', detail),
            // A dropdown gives its value back as text, and a machine's id is a number. The processes on offer follow the printer.
            field('Machine', select(draft, 'machineId', printers.map((machine) => [machine.id, machine.name]), (id) => {
              draft.machineId = Number(id);
              edited(true);
            })),
            field('Slicer process', select(draft, 'processPreset', app.compatible('processes', printer(draft.machineId)?.printerPreset ?? ''), (value) => {
              if (draft.detail === '') {
                draft.detail = layerHeightFrom(value);
                detail.value = draft.detail;
              }
              edited();
            }, 'Choose a process')),
            checkbox(draft, 'enabled', edited, 'Offer to customers'),
          ),
          h(
            'div',
            { class: 'tdpq-row' },
            field('Machine time per hour', moneyInput(draft, 'machineCentsPerHour', edited, symbol)),
            field('Minimum price per part', moneyInput(draft, 'minimumUnitPriceCents', edited, symbol), 'The printer has a minimum too. The higher of the two applies.'),
            field('Extra material charge', gramPriceInput(draft, 'materialSurchargeCentsPerKg', edited, symbol), 'Added to every material at this quality. Leave at 0 to charge the same for plastic at every level.'),
            field('Setup fee per order line', moneyInput(draft, 'setupFeeCents', edited, symbol), 'Shared across the quantity ordered, and added to the printer\'s own setup fee.'),
          ),
        ];
      },
    }),
    h(
      'div',
      { class: 'tdpq-add' },
      h('button', {
        type: 'button',
        class: 'button button-secondary',
        onClick: () => {
          app.drafts.set(`profile:new${Date.now()}`, blank(printers[0].id));
          app.render();
        },
      }, 'Add quality level'),
    ),
  );
}
