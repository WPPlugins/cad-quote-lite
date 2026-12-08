import { fill, h } from '../dom.js';
import { moneyInput, numberInput, toDollars } from './fields.js';
import { rowList, saveButton, settingsDraft } from './settings.js';

/** Each choice between "use the one above" and "its own" needs a name no other choice on the screen has. */
let choices = 0;

/** The editor of a list of discount tiers: order at least this many, get this much off. */
export function discountTiers(tiers, onEdit, redraw) {
  return rowList(tiers, () => ({ quantity: 5, percent: 10 }), (row) => [
    numberInput(row, 'quantity', onEdit, { min: 2, max: 1000000, step: 1 }),
    'or more:',
    // Any discount above nothing, so the smallest allowed is the smallest the box can show.
    numberInput(row, 'percent', onEdit, { min: 0.01, max: 100, step: 'any' }),
    '% off',
  ], 'Add discount', redraw);
}

/** A list of discount tiers on one line, such as "5+ 10%, 20+ 15%". */
function tierSummary(tiers) {
  return tiers.length > 0 ? tiers.map((tier) => `${tier.quantity}+ ${tier.percent}%`).join(', ') : 'none';
}

/**
 * One pricing rule that is either left to the level above or set here.
 * `target[key]` is null while it is left to the level above. `above` is what applies then, as { owner, value },
 * where owner is "the shop's" or "the service's". `summary` puts that value into words and `editor` builds the
 * fields for a value set here.
 *
 * The block draws itself again when the choice changes, and puts the cursor back on the choice,
 * so picking one with the keyboard does not lose its place.
 */
function overrideBlock({ label, help, target, key, above, summary, editor, onEdit }) {
  const name = `tdpq-override-${(choices += 1)}`;
  const block = h('div', { class: 'tdpq-group', role: 'group', 'aria-label': label });

  const choose = (own) => {
    // Its own starts from what applied until now, so the shop owner only changes what differs.
    target[key] = own ? structuredClone(above.value) : null;
    onEdit();
    draw();
    block.querySelector('input:checked').focus();
  };
  const choice = (own, text) =>
    h('label', {}, h('input', { type: 'radio', name, checked: (target[key] !== null) === own, onChange: () => choose(own) }), ` ${text}`);
  const draw = () => fill(
    block,
    h('span', { class: 'tdpq-field-label' }, label),
    h('span', { class: 'description' }, help),
    h(
      'div',
      { class: 'tdpq-override-choices' },
      choice(false, `Use ${above.owner} (currently ${summary(above.value)})`),
      choice(true, 'Its own'),
    ),
    target[key] !== null && editor(draw),
  );

  draw();
  return block;
}

/**
 * The two pricing rules a service or a machine can have its own of: the startup cost per order and the quantity discounts.
 *
 * @param target  The service's or machine's pricing, with `orderFeeCents` and `quantityDiscounts`, each null to use the level above.
 * @param above   What applies when a rule is left alone, per rule, from `pricingAbove`.
 * @param symbol  The currency symbol.
 * @param onEdit  Told about every change.
 */
export function pricingOverrides(target, above, symbol, onEdit) {
  return [
    overrideBlock({
      label: 'Startup cost per order',
      help: 'Charged once per order, however many parts. When an order has work under different startup costs, each is charged once.',
      target,
      key: 'orderFeeCents',
      above: above.orderFeeCents,
      summary: (cents) => `${symbol}${toDollars(cents)}`,
      editor: () => h('div', { class: 'tdpq-override-own' }, moneyInput(target, 'orderFeeCents', onEdit, symbol)),
      onEdit,
    }),
    overrideBlock({
      label: 'Quantity discounts',
      help: 'A percentage off each part when a customer orders at least this many of it. Its own list replaces the one it would otherwise use.',
      target,
      key: 'quantityDiscounts',
      above: above.quantityDiscounts,
      summary: tierSummary,
      editor: (redraw) => [
        discountTiers(target.quantityDiscounts, onEdit, () => { onEdit(); redraw(); }),
        target.quantityDiscounts.length === 0 && h('span', { class: 'description' }, 'With nothing listed, there are no quantity discounts here.'),
      ],
      onEdit,
    }),
  ];
}

/**
 * What applies to each pricing rule when it is left alone: the shop's for a service, and for a machine
 * its service's own where the service has one, otherwise the shop's.
 * It reads the settings as they are being edited, so it agrees with what the other tabs show.
 */
export function pricingAbove(app, service = null) {
  const draft = settingsDraft(app);
  const shop = { orderFeeCents: draft.pricing.orderFeeCents, quantityDiscounts: draft.quantityDiscounts };
  const own = service ? draft.servicePricing[service] : {};
  const rule = (key) => ((own[key] ?? null) === null ? { owner: 'the shop\'s', value: shop[key] } : { owner: 'the service\'s', value: own[key] });
  return { orderFeeCents: rule('orderFeeCents'), quantityDiscounts: rule('quantityDiscounts') };
}

/** The Pricing page of a service that is priced on the spot: its own startup cost and quantity discounts, if it has them. */
export function pricingPage(app, service) {
  const draft = settingsDraft(app);

  return [
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Pricing'),
      h('p', { class: 'description' }, 'This service uses the shop\'s pricing rules from the General tab unless you give it its own here. A machine can have its own too, set on the machine.'),
      pricingOverrides(draft.servicePricing[service], pricingAbove(app), app.config.currencySymbol, () => {}),
    ),
    saveButton(app),
  ];
}
