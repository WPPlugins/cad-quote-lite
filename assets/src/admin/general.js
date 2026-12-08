import { h } from '../dom.js';
import { checkbox, field, moneyInput, numberInput, select, textInput, toDollars } from './fields.js';
import { discountTiers } from './pricing.js';
import { saveButton, settingsDraft } from './settings.js';
import { turnaroundCard } from './turnaround.js';

/** The steps prices can be rounded to, in cents. */
const ROUNDING_STEPS = [1, 5, 10, 50, 100];

/**
 * How saved quotes are followed up. A price a customer had emailed to them from the quote form is held for the
 * same number of days as a price the shop sends, which is why this sits beside that setting.
 */
function savedQuoteSettings(draft, edited, redraw) {
  return [
    h('p', { class: 'description' }, 'A customer can also have an instant price emailed to them from the quote form. That price is held for the same number of days, and the quote is listed on the Requests tab.'),
    h('div', { class: 'tdpq-row tdpq-row-checks' }, checkbox(draft, 'quoteReminders', redraw, 'Email one reminder before a saved quote\'s price lapses')),
    draft.quoteReminders && h(
      'div',
      { class: 'tdpq-row' },
      field('Remind this many days before it lapses', numberInput(draft, 'quoteReminderDays', edited, { min: 1, max: 365 }), 'No reminder is sent when the price is held no longer than this.'),
    ),
  ];
}

/** The settings every service shares: pricing rules, quote requests, the quote page and how it looks. */
/** The figures a 3D printing customer can be shown about their model, in the order the form shows them. */
const FIGURES = [['size', 'Size'], ['volume', 'Volume'], ['weight', 'Weight'], ['printTime', 'Print time']];

/**
 * Which figures 3D printing customers see beside their model. Kept in the form's order whatever order they are ticked in.
 * Weight and print time a shop leaves out are not sent to the customer's browser at all.
 */
function figuresChoice(look, edited) {
  const ticked = (figure) => look.figures.includes(figure);
  return h(
    'div',
    { class: 'tdpq-group', role: 'group', 'aria-labelledby': 'tdpq-figures-label' },
    h('span', { class: 'tdpq-field-label', id: 'tdpq-figures-label' }, 'Figures shown under a 3D model'),
    h(
      'div',
      { class: 'tdpq-row tdpq-row-checks' },
      FIGURES.map(([figure, label]) => h(
        'label',
        { class: 'tdpq-check' },
        h('input', {
          type: 'checkbox',
          checked: ticked(figure),
          onChange: (event) => {
            look.figures = FIGURES.map(([each]) => each).filter((each) => (each === figure ? event.target.checked : ticked(each)));
            edited();
          },
        }),
        ` ${label}`,
      )),
    ),
    h('span', { class: 'description' }, 'Untick any you would rather keep to yourself, such as the print time. You always see them on the order and the job card.'),
  );
}

export function generalTab(app) {
  const draft = settingsDraft(app);
  const look = draft.appearance;
  const edited = () => {};
  const redraw = () => app.render();
  const symbol = app.config.currencySymbol;

  return h(
    'div',
    { class: 'tdpq-tab' },
    h('p', { class: 'description' }, 'Switch services on and off in their own tabs.'),
    app.generalCards.map((card) => card(app)),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Pricing'),
      h('p', { class: 'description' }, 'Rules that apply to every price the plugin works out for you.'),
      h(
        'div',
        { class: 'tdpq-row' },
        field('Startup cost per order', moneyInput(draft.pricing, 'orderFeeCents', edited, symbol)),
        checkbox(draft.pricing, 'orderFeeTaxable', edited, 'Charge tax on it'),
      ),
      h('p', { class: 'description' }, 'The shop\'s startup cost, used for every service and machine that does not have its own. Charged once on any order with instantly priced work, however many parts. It is added in the cart, and customers see it under the price before they add to cart.'),
      h(
        'div',
        { class: 'tdpq-row' },
        field(
          'Round prices to the nearest',
          // A dropdown gives its value back as text, and the amount is stored as a number.
          select(draft.pricing, 'roundingCents', ROUNDING_STEPS.map((cents) => [cents, `${symbol}${toDollars(cents)}`]), (cents) => { draft.pricing.roundingCents = Number(cents); }),
        ),
      ),
      h(
        'div',
        { class: 'tdpq-row tdpq-row-checks' },
        h(
          'div',
          { class: 'tdpq-check-hint' },
          checkbox(draft.pricing, 'setupDiscountable', edited, 'Quantity discounts also reduce setup fees'),
          h('span', { class: 'description' }, 'When off, discounts apply to material and machine cost only.'),
        ),
      ),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Quantity discounts'),
      h('p', { class: 'description' }, 'A percentage off each part when a customer orders at least this many of it. These are the shop\'s discounts, used for every service and machine that does not have its own.'),
      discountTiers(draft.quantityDiscounts, edited, redraw),
    ),
    turnaroundCard(draft.turnaround, redraw),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Quote requests'),
      h('p', { class: 'description' }, 'Work you price by hand lives on the Requests tab. You send a price by email and the customer pays from a link in it.'),
      h(
        'div',
        { class: 'tdpq-row' },
        field('Your price stays open for (days)', numberInput(draft, 'quoteValidDays', edited, { min: 1, max: 365 }), 'After that the customer needs a new price from you.'),
      ),
      savedQuoteSettings(draft, edited, redraw),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Quote page'),
      h('p', { class: 'description' }, 'Put the quote form anywhere on your site. In the block editor, add the "CAD Quote" block to a page, a widget area or a template, and choose in its settings what it shows. Anywhere else, including page builders, use a shortcode:'),
      // One page for everything, or a page per service: each service the shop offers gets its own shortcode.
      h(
        'ul',
        { class: 'tdpq-shortcodes' },
        h('li', {}, h('code', {}, app.config.shortcode), ' shows every service you offer, with tabs to choose between them.'),
        app.services.filter(({ id }) => app.server.settings.services[id]).map(({ id, inSentence }) =>
          h('li', {}, h('code', {}, app.config.shortcode.replace(']', ` service="${id}"]`)), ` shows ${inSentence} only.`)),
      ),
      h(
        'div',
        { class: 'tdpq-row' },
        field('Largest upload (MB)', numberInput(draft, 'maxUploadMb', edited, { min: 1, max: 1024 })),
        field('Keep unordered uploads for (days)', numberInput(draft, 'keepUploadsDays', edited, { min: 1, max: 3650 }), 'Files that belong to an order are always kept.'),
      ),
      checkbox(draft, 'deleteDataOnUninstall', edited, 'Delete all data when the plugin is deleted, including stored models'),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Appearance'),
      h('p', { class: 'description' }, 'The page uses your theme\'s font. These options control everything else about how it looks.'),
      h(
        'div',
        { class: 'tdpq-row' },
        field('Accent colour', h('input', { type: 'color', value: look.accent, onInput: (event) => { look.accent = event.target.value; } })),
        field('Colours', select(look, 'scheme', [['auto', 'Match my theme'], ['light', 'Always light'], ['dark', 'Always dark']], edited)),
        field('Corners', select(look, 'corners', [['soft', 'Soft'], ['sharp', 'Square'], ['round', 'Rounded']], edited)),
        field('Buttons', select(look, 'button', [['filled', 'Filled'], ['outline', 'Outlined']], edited)),
        field('Spacing', select(look, 'density', [['comfortable', 'Comfortable'], ['compact', 'Compact']], edited)),
        field('3D preview', select(look, 'layout', [['preview-left', 'On the left'], ['preview-right', 'On the right']], edited)),
      ),
      figuresChoice(look, edited),
      h(
        'div',
        { class: 'tdpq-row tdpq-row-checks' },
        checkbox(look, 'showBreakdown', edited, 'Let customers see how the price is made up'),
        checkbox(look, 'showBed', edited, 'Show the printer bed under the part'),
        checkbox(look, 'autoRotate', edited, 'Slowly turn the part until it is touched'),
      ),
      field('Heading above the page', textInput(look, 'heading', edited, { class: 'large-text', placeholder: 'Leave empty for no heading' })),
      field('Introduction under the heading', textInput(look, 'intro', edited, { class: 'large-text', placeholder: 'For example: Upload a model for an instant price.' })),
      field('Note under the Add to cart button', textInput(look, 'note', edited, { class: 'large-text', placeholder: 'For example: Printed and shipped within 3 to 5 business days.' })),
      field(
        'Custom CSS',
        h('textarea', {
          class: 'large-text code',
          rows: 5,
          value: look.customCss,
          placeholder: '.tdpq { --tdpq-radius: 6px; }',
          onInput: (event) => { look.customCss = event.target.value; },
        }),
        'For anything the options above do not cover. Every part of the page has a class starting with tdpq-.',
      ),
    ),
    saveButton(app),
  );
}
