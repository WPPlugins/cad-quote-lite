import { h } from '../dom.js';
import { checkbox, deletionWarning, field, itemList, moneyInput, numberInput, select, textInput } from './fields.js';
import { pricingAbove, pricingOverrides } from './pricing.js';
import { rowList } from './settings.js';

/**
 * What a service says about its machines, under `machines` where the service is described: what a machine
 * is called, how its size is described, where its materials come from, what its add button says, and what
 * its fees and extra costs feed into.
 * `thickest` is set for machines that can only cut material so thick.
 * `byHand` is set where the shop prices each job itself, so the rules for prices worked out on the spot do not apply.
 * `before(app, draft, edited, group)` and `after(app, draft, edited, group)` build what a service adds to the top and the
 * bottom of a machine's editor, each given `group`, which lays a set of fields out under a heading.
 * `shared` is set where one machine can do several services: `work` lists them as [service, what the machine does],
 * `label` names a material's service on such a machine, `summary` says what a machine doing them all does, and
 * `where` names the tabs it is then listed under.
 */
const about = (app, service) => app.services.find(({ id }) => id === service).machines;

/** Whether the shop has a machine on offer for a service. */
export function hasMachine(app, service) {
  return app.machines.some((machine) => machine.services.includes(service) && machine.enabled);
}

/** Each of several lists' entries once, going by id. */
const unique = (lists) => [...new Map(lists.flat().map((entry) => [entry.id, entry])).values()];

/**
 * The printer brand picked for a machine being edited. It is remembered here, not on the draft,
 * because it is only a step towards choosing a model and is not part of what is saved.
 */
const brands = new WeakMap();

/** Makers the slicer lists under a short name of its own, by the name a shop owner knows them by. */
const BRAND_NAMES = { BBL: 'Bambu Lab' };

/** The brand in a slicer printer id such as "BBL/Bambu Lab P1S 0.4 nozzle". */
const brandOf = (printerPreset) => printerPreset.split('/')[0];

/** The shop's first 3D printer that is on offer and has its slicer printer chosen, if there is one. */
export function printerOf(app) {
  return app.machines.find((machine) => machine.service === 'print' && machine.enabled && machine.printerPreset !== '');
}

/** The longest side the server takes for a machine: a hundred metres. */
const MOST_SIDE_MM = 100000;

const blank = (service) => ({
  id: null,
  service,
  services: [service],
  name: '',
  description: '',
  enabled: true,
  sizeMm: [0, 0, 0],
  setupFeeCents: 0,
  minimumUnitPriceCents: 0,
  orderFeeCents: null,
  quantityDiscounts: null,
  extraCosts: [],
  materialIds: null,
  printerPreset: '',
  maxThicknessMm: 0,
  minSideMm: 0,
  round: false,
  infills: null,
  defaultInfill: null,
  group: '',
  extras: {},
});

/** "256 × 256 × 250 mm", with "any" for a side that has no limit. A round bed is "⌀ 180 × 180 mm": its diameter and height. */
function sizeSummary(machine, sides) {
  if (machine.round) {
    const [diameter, , height] = machine.sizeMm;
    return `⌀ ${diameter || 'any'} × ${height || 'any'} mm`;
  }
  const sizes = machine.sizeMm.slice(0, sides.length);
  return sizes.some((size) => size > 0) ? `${sizes.map((size) => size || 'any').join(' × ')} mm` : 'Any size';
}

/** A group of fields inside the editor, with its own heading and a line of help. */
function group(label, help, ...content) {
  return h(
    'div',
    { class: 'tdpq-group', role: 'group', 'aria-label': label },
    h('span', { class: 'tdpq-field-label' }, label),
    content,
    help && h('span', { class: 'description' }, help),
  );
}

/** The slicer's printer for a 3D printing machine: brand first, then the models of that brand. */
function printerPicker(app, draft, edited) {
  const connected = !app.presetError && app.vendors.length > 0;
  const brand = { vendor: brands.get(draft) ?? brandOf(draft.printerPreset) };
  const models = app.presets[brand.vendor]?.machines ?? [];

  return group(
    'Printer',
    'This tells the slicer which printer to work out print time for.',
    h(
      'div',
      { class: 'tdpq-row' },
      field('Brand', select(brand, 'vendor', app.vendors.map((vendor) => [vendor, BRAND_NAMES[vendor] ?? vendor]), async (vendor) => {
        brands.set(draft, vendor);
        draft.printerPreset = '';
        await app.loadBrand(vendor);
        edited(true);
      }, connected ? 'Choose a brand' : 'Connect the slicing service first')),
      field('Model', select(draft, 'printerPreset', models.map((model) => [model.id, model.name]), (id) => {
        const bed = models.find((model) => model.id === id)?.bedMm;
        if (bed) {
          draft.sizeMm = bed.map(Math.floor);
        }
        edited(true);
      }, 'Choose a model')),
    ),
  );
}

/** Machines with each group's together, in the order the groups first appear, so each group has one heading. */
function grouped(machines) {
  const groups = [...new Set(machines.map((machine) => machine.group))];
  return groups.flatMap((name) => machines.filter((machine) => machine.group === name));
}

/**
 * Which of the shop's strengths a printer offers, and which a customer starts on.
 * The strengths themselves, with their names, are the shop's and are set under Options.
 */
function strengthPicker(app, draft, edited) {
  const strengths = app.server.settings.strengths;
  const all = draft.infills === null;
  const offered = strengths.filter((strength) => all || draft.infills.includes(strength.infill));
  const name = (strength) => `${strength.label} (${strength.infill}%)`;
  return group(
    'Strengths it offers',
    null,
    h(
      'div',
      { class: 'tdpq-ticks' },
      tick('All strengths', all, (checked) => {
        draft.infills = checked ? null : strengths.map((strength) => strength.infill);
        edited(true);
      }),
      !all && strengths.map((strength) => tick(name(strength), draft.infills.includes(strength.infill), (offers) => {
        draft.infills = strengths.map((item) => item.infill).filter((infill) => (infill === strength.infill ? offers : draft.infills.includes(infill)));
        // The strength customers start on has to be one the printer still offers.
        if (!draft.infills.includes(draft.defaultInfill)) {
          draft.defaultInfill = null;
        }
        edited(true);
      })),
    ),
    h(
      'div',
      { class: 'tdpq-row' },
      field('Customers start on', select(draft, 'defaultInfill', offered.map((strength) => [strength.infill, name(strength)]), (infill) => {
        draft.defaultInfill = infill === null || infill === '' ? null : Number(infill);
        edited();
      }, 'The first one')),
    ),
  );
}

/** One tick box that is not bound to a field of its own. */
function tick(label, checked, onChange) {
  return h('label', {}, h('input', { type: 'checkbox', checked, onChange: (event) => onChange(event.target.checked) }), ` ${label}`);
}

/**
 * What a machine that can do several services does: any of them, but at least one. A machine that does
 * more than one is one machine, listed under each service, so its size, fees and costs are set once.
 */
function sharedWork(draft, edited, { work, where }) {
  return group(
    'What it does',
    draft.services.length > 1 ? `It is listed under ${where}, and is the same machine in each.` : null,
    h(
      'div',
      { class: 'tdpq-ticks' },
      work.map(([service, label]) => {
        const does = draft.services.includes(service);
        // The last one stays ticked, as a machine that does nothing is not a machine.
        return h('label', {}, h('input', {
          type: 'checkbox',
          checked: does,
          disabled: does && draft.services.length === 1,
          onChange: (event) => {
            draft.services = work.map(([id]) => id).filter((id) => (id === service ? event.target.checked : draft.services.includes(id)));
            edited(true);
          },
        }), ` ${label}`);
      }),
    ),
  );
}

/** The materials a machine can be given: those of every service it does, told apart when there are two. */
function materialsFor(app, services) {
  return services.flatMap((service) =>
    about(app, service).materials(app).map((material) => (services.length > 1 ? { ...material, name: `${material.name} (${about(app, service).shared.label})` } : material)));
}

/** Which of the service's materials a machine takes: all of them, or the ones ticked. */
function materialPicker(draft, edited, materials) {
  const all = draft.materialIds === null;
  const toggle = (id, taken) => {
    draft.materialIds = taken ? [...draft.materialIds, id] : draft.materialIds.filter((other) => other !== id);
    edited();
  };

  return group(
    'Materials it takes',
    null,
    h(
      'div',
      { class: 'tdpq-ticks' },
      // Unticking "All materials" starts from every material ticked, so the shop only unticks the exceptions.
      tick('All materials', all, (checked) => {
        draft.materialIds = checked ? null : materials.map((material) => material.id);
        edited(true);
      }),
      !all && materials.map((material) => tick(material.name, draft.materialIds.includes(material.id), (taken) => toggle(material.id, taken))),
      !all && materials.length === 0 && h('span', { class: 'description' }, 'There are no materials yet. Add them under Materials.'),
    ),
  );
}

/** The other running costs of a machine, each charged per some unit of work. */
function extraCosts(draft, edited, units, symbol, help) {
  const choices = units.map((unit) => [unit.id, unit.label]);
  return group(
    'Extra costs',
    help,
    rowList(draft.extraCosts, () => ({ label: '', cents: 0, per: choices[0]?.[0] ?? '' }), (row) => [
      textInput(row, 'label', edited, { placeholder: 'Power', 'aria-label': 'Name' }),
      moneyInput(row, 'cents', edited, symbol),
      'per',
      select(row, 'per', choices, () => edited()),
    ], 'Add extra cost', () => edited(true)),
  );
}

/**
 * The machines a shop runs for one service: one line each, opened to edit what the machine can take
 * and what it costs to run.
 */
export function machinesTab(app, service) {
  const its = about(app, service);
  const symbol = app.config.currencySymbol;
  // The two are easy to mix up, so the difference is spelled out where both are set.
  const feesHelp = [!its.byHand && 'The setup fee is charged on every line of an order. The startup cost below is charged once per order.', its.feesHelp].filter(Boolean).join(' ');
  const store = (after) => (response) => {
    app.machines = response.machines;
    app.units = response.units;
    after?.();
  };

  return h(
    'div',
    { class: 'tdpq-tab' },
    h('p', { class: 'description' }, `${its.intro} Drag a line to move it, and click one to edit it.`),
    itemList(app, {
      kind: `machine-${service}`,
      path: '/machines',
      items: grouped(app.machines.filter((machine) => machine.services.includes(service))),
      newLabel: its.newLabel,
      heading: (machine) => machine.group,
      summary: (machine) => [
        h('span', {}, sizeSummary(machine, its.sides)),
        machine.services.length > 1 && h('span', {}, its.shared.summary),
        machine.extraCosts.length > 0 && h('span', {}, machine.extraCosts.length === 1 ? '1 extra cost' : `${machine.extraCosts.length} extra costs`),
      ],
      deleteQuestion: (machine) => deletionWarning(machine.name, { also: machine.services.length > 1 ? `It is removed from ${its.shared.where}.` : null, byHand: its.byHand }),
      // Machines are kept beside the main saved state, so their changes are stored there too.
      save: (method, path, body, after, at) => app.change(method, path, body, store(after), undefined, at),
      body: (draft, edited) => [
        its.before?.(app, draft, edited, group),
        h(
          'div',
          { class: 'tdpq-row' },
          field('Name', textInput(draft, 'name', edited, { placeholder: its.example })),
          field('Group', textInput(draft, 'group', edited, { placeholder: 'None' }), 'Optional. A heading it is listed under, here and for customers.'),
          checkbox(draft, 'enabled', edited, 'Offer to customers'),
        ),
        field('Description', textInput(draft, 'description', edited, { class: 'large-text', placeholder: 'One line customers see when choosing this machine' })),
        service === 'print' && printerPicker(app, draft, edited),
        its.shared && sharedWork(draft, edited, its.shared),
        group(draft.services.length > 1 ? 'Working area' : its.size, 'Leave a size at 0 for no limit.', h(
          'div',
          { class: 'tdpq-row' },
          service === 'print' && field('Bed shape', select(draft, 'round', [[false, 'Rectangle'], [true, 'Circle']], (round) => {
            draft.round = round === true || round === 'true';
            // A round bed has one size across, kept as both its width and its depth.
            if (draft.round) {
              draft.sizeMm[1] = draft.sizeMm[0];
            }
            edited(true);
          })),
          draft.round
            ? [
              field('Diameter (mm)', numberInput(draft.sizeMm, 0, () => { draft.sizeMm[1] = draft.sizeMm[0]; edited(); }, { min: 0, max: MOST_SIDE_MM })),
              field('Height (mm)', numberInput(draft.sizeMm, 2, edited, { min: 0, max: MOST_SIDE_MM })),
            ]
            : its.sides.map((side, index) => field(`${side} (mm)`, numberInput(draft.sizeMm, index, edited, { min: 0, max: MOST_SIDE_MM }))),
          service === 'print' && field('Smallest part (mm)', numberInput(draft, 'minSideMm', edited, { min: 0, max: 1000, step: 0.1 }), 'A model with any side under this is turned away. 0 for no limit.'),
        )),
        service === 'print' && strengthPicker(app, draft, edited),
        draft.services.some((id) => about(app, id).thickest) && h(
          'div',
          { class: 'tdpq-row' },
          field('Thickest material (mm)', numberInput(draft, 'maxThicknessMm', edited, { min: 0, max: 1000, step: 0.1 }), 'Leave at 0 for no limit.'),
        ),
        materialPicker(draft, edited, materialsFor(app, draft.services)),
        group('Fees', feesHelp, h(
          'div',
          { class: 'tdpq-row' },
          field('Setup fee per order line', moneyInput(draft, 'setupFeeCents', edited, symbol), 'Shared across the quantity ordered.'),
          field('Minimum price per part', moneyInput(draft, 'minimumUnitPriceCents', edited, symbol)),
        )),
        ...(its.byHand ? [] : pricingOverrides(draft, pricingAbove(app, service), symbol, edited)),
        extraCosts(draft, edited, unique(draft.services.map((id) => app.units[id] ?? [])), symbol, its.extraHelp),
        its.after?.(app, draft, edited, group),
      ],
    }),
    h(
      'div',
      { class: 'tdpq-add' },
      h('button', {
        type: 'button',
        class: 'button button-secondary',
        onClick: () => {
          app.drafts.set(`machine-${service}:new${Date.now()}`, blank(service));
          app.render();
        },
      }, its.addLabel),
    ),
  );
}
