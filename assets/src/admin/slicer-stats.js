import { fill, h } from '../dom.js';

/** How often the figures refresh while the Slicer page is open. Waiting and running change by the second. */
const REFRESH_MS = 10_000;

const PERIODS = [
  ['lastHour', 'Last hour'],
  ['lastDay', 'Last 24 hours'],
  ['lastWeek', 'Last 7 days'],
];

const UNAVAILABLE = {
  hosted: 'The hosted service is shared by many shops, so its machine is not shown here. Your plan and how much of it is used are above.',
  unsupported: 'This slicing service does not report stats. Update it to a newer version to see them here.',
};

/** The last answer, kept while the admin is open so the page does not go blank each time it is drawn. */
let latest = { stats: null, error: null, loadedAt: 0, loading: false };
/** The panel on screen now, which the timer redraws. Null when the Slicer page is not showing. */
let showing = null;
let timer = null;

const count = (number) => number.toLocaleString();

function seconds(value) {
  if (value === null || value === undefined) {
    return '–';
  }
  if (value < 60) {
    return `${value.toLocaleString(undefined, { maximumFractionDigits: value < 10 ? 1 : 0 })} s`;
  }
  const minutes = Math.floor(value / 60);
  return `${minutes} min ${Math.round(value % 60)} s`;
}

function bytes(value) {
  const gigabytes = value / 1024 ** 3;
  return gigabytes >= 1 ? `${gigabytes.toLocaleString(undefined, { maximumFractionDigits: 1 })} GB` : `${Math.round(value / 1024 ** 2)} MB`;
}

function upFor(totalSeconds) {
  const days = Math.floor(totalSeconds / 86_400);
  const hours = Math.floor((totalSeconds % 86_400) / 3600);
  const minutes = Math.floor((totalSeconds % 3600) / 60);
  if (days > 0) {
    return `${days} ${days === 1 ? 'day' : 'days'} ${hours} h`;
  }
  return hours > 0 ? `${hours} h ${minutes} min` : `${minutes} min`;
}

function card(label, value, note) {
  return h(
    'div',
    { class: 'tdpq-stats-card' },
    h('span', { class: 'tdpq-stats-card-label' }, label),
    h('span', { class: 'tdpq-stats-card-value' }, value),
    note && h('span', { class: 'tdpq-stats-card-note' }, note),
  );
}

function activity(slices) {
  return h(
    'table',
    { class: 'widefat striped tdpq-slicer-activity' },
    h('thead', {}, h('tr', {}, ...['', 'Slices', 'Failed', 'Average time', 'Longest', 'Average wait', 'Busy'].map((label) => h('th', {}, label)))),
    h(
      'tbody',
      {},
      ...PERIODS.map(([key, label]) => {
        const period = slices[key];
        return h(
          'tr',
          {},
          h('th', { scope: 'row' }, label),
          h('td', {}, count(period.jobs)),
          h('td', { class: period.failed > 0 ? 'tdpq-status-bad' : '' }, count(period.failed)),
          h('td', {}, seconds(period.averageSeconds)),
          h('td', {}, seconds(period.longestSeconds)),
          h('td', {}, seconds(period.averageWaitSeconds)),
          h('td', {}, `${period.busyPercent}%`),
        );
      }),
    ),
  );
}

function draw(root, app) {
  const { stats, error, loading } = latest;
  const refresh = h('button', { type: 'button', class: 'button', disabled: loading, onClick: () => load(app) }, loading ? 'Refreshing…' : 'Refresh');
  const heading = h('div', { class: 'tdpq-stats-toolbar' }, h('h2', {}, 'How the slicer is doing'), stats?.available ? refresh : null);

  if (error) {
    return fill(root, heading, h('p', { class: 'tdpq-status-bad' }, error), refresh);
  }
  if (!stats) {
    return fill(root, heading, h('p', { class: 'tdpq-stats-loading' }, 'Loading…'));
  }
  if (!stats.available) {
    return fill(root, heading, h('p', { class: 'description' }, UNAVAILABLE[stats.reason]));
  }

  const { queue, slices, machine } = stats;
  const started = new Date(slices.since).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
  const [oneMinute, fiveMinutes, fifteenMinutes] = machine.loadAverage;
  return fill(
    root,
    heading,
    h('p', { class: 'description' }, 'Live from your slicing service. It refreshes every 10 seconds while this page is open.'),
    h(
      'div',
      { class: 'tdpq-stats-cards' },
      card('Waiting', count(queue.waiting), queue.waiting > 0 ? 'Customers are waiting for a price' : 'Nothing in the queue'),
      card('Slicing now', `${count(queue.running)} of ${count(queue.concurrency)}`, 'At most this many at once'),
      card('Busy, last hour', `${slices.lastHour.busyPercent}%`, 'Of the time it could slice'),
      card('Processors', machine.processors.toLocaleString(), `Of ${count(machine.serverProcessors)} on the server`),
      card('Memory', bytes(machine.memory.usedBytes), `Of ${bytes(machine.memory.limitBytes)} allowed`),
      card('Disk free', machine.disk ? bytes(machine.disk.freeBytes) : '–', machine.disk ? `Of ${bytes(machine.disk.totalBytes)}` : 'Not known'),
    ),
    h('div', { class: 'tdpq-slicer-activity-wrap' }, activity(slices)),
    h(
      'p',
      { class: 'description' },
      `Server load ${oneMinute} now, ${fiveMinutes} over 5 minutes and ${fifteenMinutes} over 15, on ${count(machine.serverProcessors)} processors. `,
      `Up for ${upFor(machine.upSeconds)}. Slice times are counted since it started, on ${started}.`,
    ),
  );
}

async function load(app) {
  latest.loading = true;
  if (showing) {
    draw(showing, app);
  }
  try {
    latest = { stats: await app.call('GET', '/slicer-stats'), error: null, loadedAt: Date.now(), loading: false };
  } catch (error) {
    latest = { stats: latest.stats, error: error.message, loadedAt: Date.now(), loading: false };
  }
  if (showing?.isConnected) {
    draw(showing, app);
  }
}

/**
 * The panel on the Slicer page that shows how the shop's own slicing service is doing.
 * It keeps itself fresh while it is on screen, and stops asking once the admin moves to another page.
 */
export function slicerStats(app) {
  const root = h('div', { class: 'tdpq-card tdpq-slicer-stats' });
  showing = root;
  draw(root, app);
  if (Date.now() - latest.loadedAt > REFRESH_MS && !latest.loading) {
    load(app);
  }
  clearInterval(timer);
  timer = setInterval(() => {
    if (!showing?.isConnected) {
      clearInterval(timer);
      showing = null;
      return;
    }
    if (!latest.loading && latest.stats?.available !== false) {
      load(app);
    }
  }, REFRESH_MS);
  return root;
}
