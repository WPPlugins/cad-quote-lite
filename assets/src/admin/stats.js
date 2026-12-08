import { fill, h } from '../dom.js';

const PERIODS = [
  [7, '7 days'],
  [30, '30 days'],
  [90, '90 days'],
  [365, '12 months'],
];

const STAGES = [
  ['uploaded', 'Uploaded'],
  ['quoted', 'Quoted'],
  ['carted', 'Added to cart'],
  ['ordered', 'Ordered'],
];

const SVG = 'http://www.w3.org/2000/svg';
const CHART = { width: 960, height: 260, left: 40, right: 24, top: 12, bottom: 30 };

/** The period last looked at, kept while the page is open so switching tabs does not reset it. */
let days = 30;

/** Creates an SVG element. `h` cannot, because SVG elements live in their own namespace. */
function svg(tag, attributes = {}, ...children) {
  const element = document.createElementNS(SVG, tag);
  for (const [name, value] of Object.entries(attributes)) {
    element.setAttribute(name, value);
  }
  element.append(...children.flat().filter((child) => child !== false && child !== null && child !== undefined));
  return element;
}

export const count = (number) => number.toLocaleString();
export const percent = (rate) => (rate === null || rate === undefined ? 'n/a' : `${rate}%`);
export const plural = (number, one, many) => `${count(number)} ${number === 1 ? one : many}`;

/**
 * The top of a chart's value axis and the gap between its gridlines, chosen so every gridline is a
 * whole number of models and there are at most four of them.
 */
export function axis(largest) {
  const steps = [];
  for (let power = 1; power <= 1e9; power *= 10) {
    steps.push(power, 2 * power, 5 * power);
  }
  const step = steps.find((candidate) => largest / candidate <= 4) ?? steps.at(-1);
  return { step, top: Math.max(step, Math.ceil(largest / step) * step) };
}

/** A bar with a flat base on the axis and a slightly rounded top. */
function barPath(x, y, width, height) {
  const radius = Math.min(2, width / 2, height);
  return `M${x},${y + height}V${y + radius}Q${x},${y} ${x + radius},${y}H${x + width - radius}Q${x + width},${y} ${x + width},${y + radius}V${y + height}Z`;
}

const dayLabel = (date, options) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, options);

/**
 * Uploads per day as bars, with the part of each day's uploads that was ordered drawn darker inside the same bar.
 * Both share one axis, because ordered models are a subset of uploaded ones.
 */
function dailyChart(series) {
  const plotWidth = CHART.width - CHART.left - CHART.right;
  const plotHeight = CHART.height - CHART.top - CHART.bottom;
  const baseline = CHART.top + plotHeight;
  const { step, top } = axis(Math.max(...series.map((day) => day.uploads)));
  const y = (value) => baseline - (value / top) * plotHeight;
  const band = plotWidth / series.length;
  const barWidth = Math.max(1, Math.min(28, band * 0.7));
  const labelEvery = Math.ceil(series.length / 7);

  const totalUploads = series.reduce((sum, day) => sum + day.uploads, 0);
  const totalOrders = series.reduce((sum, day) => sum + day.orders, 0);
  const busiest = series.reduce((best, day) => (day.uploads > best.uploads ? day : best), series[0]);

  const gridlines = [];
  for (let value = 0; value <= top; value += step) {
    gridlines.push(
      svg('line', { class: value === 0 ? 'tdpq-stats-axis' : 'tdpq-stats-grid', x1: CHART.left, x2: CHART.width - CHART.right, y1: y(value), y2: y(value) }),
      svg('text', { class: 'tdpq-stats-tick', x: CHART.left - 8, y: y(value) + 4, 'text-anchor': 'end' }, count(value)),
    );
  }

  const columns = series.map((day, index) => {
    const x = CHART.left + band * index + (band - barWidth) / 2;
    // Labels are counted back from today, so the most recent day is always named.
    const labelled = (series.length - 1 - index) % labelEvery === 0;
    return svg(
      'g',
      { class: 'tdpq-stats-day' },
      svg('title', {}, `${dayLabel(day.date, { weekday: 'short', day: 'numeric', month: 'short' })}: ${plural(day.uploads, 'upload', 'uploads')}, ${count(day.orders)} ordered`),
      svg('rect', { class: 'tdpq-stats-hit', x: CHART.left + band * index, y: CHART.top, width: band, height: plotHeight }),
      day.uploads > 0 && svg('path', { class: 'tdpq-stats-bar-uploads', d: barPath(x, y(day.uploads), barWidth, baseline - y(day.uploads)) }),
      day.orders > 0 && svg('path', { class: 'tdpq-stats-bar-orders', d: barPath(x, y(day.orders), barWidth, baseline - y(day.orders)) }),
      labelled && svg('text', { class: 'tdpq-stats-tick', x: x + barWidth / 2, y: baseline + 18, 'text-anchor': 'middle' }, dayLabel(day.date, { day: 'numeric', month: 'short' })),
    );
  });

  return svg(
    'svg',
    { class: 'tdpq-stats-chart', viewBox: `0 0 ${CHART.width} ${CHART.height}`, role: 'img', 'aria-labelledby': 'tdpq-stats-chart-title tdpq-stats-chart-desc' },
    svg('title', { id: 'tdpq-stats-chart-title' }, `Uploads per day over the last ${series.length} days`),
    svg(
      'desc',
      { id: 'tdpq-stats-chart-desc' },
      `${plural(totalUploads, 'file was', 'files were')} uploaded and ${count(totalOrders)} of them ordered. `
        + `The busiest day was ${dayLabel(busiest.date, { day: 'numeric', month: 'long' })} with ${plural(busiest.uploads, 'upload', 'uploads')}.`,
    ),
    gridlines,
    columns,
  );
}

function card(label, value, note) {
  return h(
    'div',
    { class: 'tdpq-stats-card' },
    h('span', { class: 'tdpq-stats-card-label' }, label),
    h('strong', { class: 'tdpq-stats-card-value' }, value),
    h('span', { class: 'tdpq-stats-card-note' }, note),
  );
}

function section(title, hint, ...children) {
  return h(
    'section',
    { class: 'tdpq-stats-panel' },
    h('div', { class: 'tdpq-stats-panel-head' }, h('h2', {}, title), hint && h('p', { class: 'description' }, hint)),
    children.flat(),
  );
}

function funnel(summary) {
  const uploaded = summary.funnel.uploaded;
  return h(
    'ol',
    { class: 'tdpq-stats-funnel' },
    STAGES.map(([stage, label], index) => {
      const reached = summary.funnel[stage];
      const share = uploaded > 0 ? (reached / uploaded) * 100 : 0;
      return h(
        'li',
        { class: `tdpq-stats-step tdpq-stats-step-${stage}` },
        h('span', { class: 'tdpq-stats-step-label' }, label),
        h('strong', { class: 'tdpq-stats-step-count' }, count(reached)),
        h('div', { class: 'tdpq-stats-step-track', 'aria-hidden': 'true' }, h('div', { class: 'tdpq-stats-step-bar', style: `height: ${reached > 0 ? Math.max(share, 2) : 0}%` })),
        h(
          'span',
          { class: 'tdpq-stats-step-rate' },
          index === 0 ? 'Every file uploaded' : [h('b', {}, percent(summary.rates[stage])), ` of ${STAGES[index - 1][1].toLowerCase()}`],
        ),
      );
    }),
  );
}

/** A ranked list. Each bar is as long as the item's count, with the ordered part of it drawn darker. */
function breakdown(title, items, noun, name = (value) => value) {
  const largest = Math.max(1, ...items.map((item) => item.count));
  return h(
    'div',
    { class: 'tdpq-stats-breakdown' },
    h('h3', {}, title),
    items.length === 0 && h('p', { class: 'description' }, 'Nothing quoted yet.'),
    h(
      'ol',
      {},
      items.map((item) =>
        h(
          'li',
          {},
          h('span', { class: 'tdpq-stats-rank-name' }, name(item.name)),
          h('span', { class: 'tdpq-stats-rank-numbers' }, `${count(item.count)} ${noun} · ${count(item.orders)} ordered`),
          h(
            'span',
            { class: 'tdpq-stats-rank-track', 'aria-hidden': 'true' },
            h('span', { class: 'tdpq-stats-rank-bar', style: `width: ${(item.count / largest) * 100}%` }),
            h('span', { class: 'tdpq-stats-rank-bar tdpq-stats-rank-bar-orders', style: `width: ${(item.orders / largest) * 100}%` }),
          ),
        )),
    ),
  );
}

function stagePill(row) {
  if (row.failed) {
    return h('span', { class: 'tdpq-stats-pill tdpq-stats-pill-failed', title: row.failureReason }, 'Quote failed');
  }
  const [, label] = STAGES.find(([stage]) => stage === row.stage) ?? [null, row.stage];
  return h('span', { class: `tdpq-stats-pill tdpq-stats-pill-${row.stage}` }, label);
}

export function statsTab(app) {
  const money = (cents) => `${app.config.currencySymbol}${(cents / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const root = h('div', { class: 'tdpq-tab tdpq-stats' });
  const state = { summary: null, quotes: null, busy: true, error: null, exporting: false };
  // Answers can arrive out of order when the period is changed quickly; only the latest request may draw.
  let latest = 0;

  async function load(page = 1, withSummary = true) {
    const request = ++latest;
    state.busy = true;
    state.error = null;
    draw();
    try {
      const [summary, quotes] = await Promise.all([
        withSummary ? app.call('GET', `/stats/summary?days=${days}`) : state.summary,
        app.call('GET', `/stats/quotes?days=${days}&page=${page}`),
      ]);
      if (request !== latest) {
        return;
      }
      state.summary = summary;
      state.quotes = quotes;
    } catch (error) {
      if (request !== latest) {
        return;
      }
      state.error = error.message;
    }
    state.busy = false;
    draw();
  }

  /** Fetches the file with the admin's credentials, then hands it to the browser as a download. */
  async function exportCsv() {
    state.exporting = true;
    state.error = null;
    draw();
    try {
      const response = await fetch(`${app.config.api}/stats/export?days=${days}`, { credentials: 'same-origin', headers: { 'X-WP-Nonce': app.config.nonce } });
      if (!response.ok) {
        throw new Error('The export could not be created. Try again.');
      }
      const name = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? 'cad-quotes.csv';
      const url = URL.createObjectURL(await response.blob());
      h('a', { href: url, download: name }).click();
      URL.revokeObjectURL(url);
    } catch (error) {
      state.error = error.message;
    }
    state.exporting = false;
    draw();
  }

  function toolbar() {
    return h(
      'div',
      { class: 'tdpq-stats-toolbar' },
      h(
        'div',
        { class: 'button-group', role: 'group', 'aria-label': 'Period' },
        PERIODS.map(([length, label]) =>
          h('button', {
            type: 'button',
            class: `button ${length === days ? 'active' : ''}`,
            'aria-pressed': String(length === days),
            onClick: () => {
              days = length;
              load();
            },
          }, label)),
      ),
      h('button', { type: 'button', class: 'button', disabled: state.exporting || !state.summary?.funnel.uploaded, onClick: exportCsv }, state.exporting ? 'Exporting…' : 'Export CSV'),
    );
  }

  function emptyState() {
    return h(
      'div',
      { class: 'tdpq-stats-empty' },
      h('h2', {}, `No files were uploaded in the last ${PERIODS.find(([length]) => length === days)[1]}`),
      h('p', {}, `When a customer uploads a file on your quote page it appears here, along with how far it got: quoted, added to the cart, or ordered. Your quote page is any page with the ${app.config.shortcode} shortcode.`),
      h('p', { class: 'description' }, 'Counting started when this version was installed. No cookies are set and nothing about your visitors is stored.'),
    );
  }

  function headline(summary) {
    const { funnel: reached, rates } = summary;
    return h(
      'div',
      { class: 'tdpq-stats-cards' },
      card('Uploads', count(reached.uploaded), `${count(reached.quoted)} quoted`),
      card('Conversion', percent(rates.overall), `${count(reached.ordered)} of ${plural(reached.uploaded, 'upload', 'uploads')} ordered`),
      card('Revenue', money(summary.revenueCents), `from ${plural(reached.ordered, 'ordered item', 'ordered items')}`),
      card('Average order line', summary.averageOrderedCents === null ? 'n/a' : money(summary.averageOrderedCents), 'per ordered item'),
      card('Quoted value', money(summary.quotedValueCents), `across ${plural(reached.quoted, 'quote', 'quotes')}`),
      card('Failed quotes', count(summary.failed), summary.failed === 0 ? 'every file could be priced' : 'could not be priced'),
    );
  }

  function quotesTable(quotes) {
    const cell = (text, className) => h('td', { class: className ?? null }, text);
    const turn = (label, page) => h('button', { type: 'button', class: 'button', disabled: page < 1 || page > quotes.pages || state.busy, onClick: () => load(page, false) }, label);

    return [
      h(
        'table',
        { class: 'widefat striped tdpq-stats-table' },
        h('thead', {}, h('tr', {}, ['Uploaded', 'File', 'Material', 'Quality', 'Quantity', 'Quoted price', 'Stage', 'Order'].map((heading) =>
          h('th', { scope: 'col', class: ['Quantity', 'Quoted price'].includes(heading) ? 'tdpq-stats-number' : null }, heading)))),
        h('tbody', {}, quotes.rows.map((row) => {
          const quoted = row.unitPriceCents !== null;
          return h(
            'tr',
            {},
            cell([row.date, h('span', { class: 'tdpq-stats-each' }, row.time)], 'tdpq-stats-date'),
            // Uploads that never became an order are deleted after a while, so an older row may have no file left.
            cell(row.downloadUrl
              ? h('a', { class: 'tdpq-stats-file', href: row.downloadUrl, title: `Download ${row.fileName}` }, row.fileName)
              : h('span', { class: 'tdpq-stats-file', title: `${row.fileName} (no longer stored)` }, row.fileName)),
            cell(quoted && [row.material, h('span', { class: 'tdpq-stats-each' }, row.colour)]),
            cell(row.quality),
            cell(quoted ? count(row.quantity) : '', 'tdpq-stats-number'),
            cell(quoted && [
              money(row.unitPriceCents * row.quantity),
              row.quantity > 1 && h('span', { class: 'tdpq-stats-each' }, `${money(row.unitPriceCents)} each`),
            ], 'tdpq-stats-number'),
            cell(stagePill(row)),
            cell(row.orderId && [
              h('a', { href: row.orderUrl }, `#${row.orderId}`),
              h('span', { class: 'tdpq-stats-each' }, `${count(row.orderedQuantity)} for ${money(row.orderedTotalCents)}`),
              h('a', { class: 'tdpq-stats-each', href: row.jobCardsUrl, target: '_blank', rel: 'noopener' }, 'Job card'),
            ]),
          );
        })),
      ),
      h(
        'div',
        { class: 'tdpq-stats-paging' },
        h('span', { class: 'tdpq-stats-paging-total' }, plural(quotes.total, 'file', 'files')),
        quotes.pages > 1 && [turn('Previous', quotes.page - 1), h('span', {}, `Page ${quotes.page} of ${quotes.pages}`), turn('Next', quotes.page + 1)],
      ),
    ];
  }

  function body() {
    const { summary, quotes } = state;
    if (!summary) {
      return state.busy ? h('p', { class: 'tdpq-stats-loading' }, 'Loading…') : null;
    }
    if (summary.funnel.uploaded === 0) {
      return emptyState();
    }
    return h(
      'div',
      { class: `tdpq-stats-body ${state.busy ? 'tdpq-stats-busy' : ''}`, 'aria-busy': String(state.busy) },
      headline(summary),
      section('Funnel', 'How many uploaded files reached each step, and the share that carried on from the step before.', funnel(summary)),
      section(
        'Uploads per day',
        'Each bar is the files uploaded that day. The darker part is the ones that went on to be ordered.',
        h(
          'div',
          { class: 'tdpq-stats-legend' },
          h('span', {}, h('i', { class: 'tdpq-stats-key tdpq-stats-key-uploads' }), 'Uploaded'),
          h('span', {}, h('i', { class: 'tdpq-stats-key tdpq-stats-key-orders' }), 'Ordered'),
        ),
        dailyChart(summary.series),
      ),
      section(
        'What customers choose',
        null,
        h(
          'div',
          { class: 'tdpq-stats-breakdowns' },
          // Work the shop priced on request has no catalogue material or quality level of its own.
          breakdown('Materials', summary.materials, 'quoted', (value) => value || 'Priced on request'),
          breakdown('Quality, thickness or size', summary.qualities, 'quoted', (value) => value || 'Work with none of these'),
          breakdown('File types', summary.fileTypes, 'uploaded', (extension) => extension.toUpperCase()),
        ),
      ),
      section('Recent quotes', 'One line per uploaded file, newest first, showing the options it was last quoted with.', quotesTable(quotes)),
    );
  }

  function draw() {
    fill(
      root,
      toolbar(),
      state.error && h(
        'div',
        { class: 'notice notice-error inline tdpq-notice', role: 'alert' },
        h('p', {}, `${state.error} `, h('button', { type: 'button', class: 'button-link', onClick: () => load() }, 'Try again')),
      ),
      body(),
    );
  }

  load();
  return root;
}
