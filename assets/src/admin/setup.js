import { h } from '../dom.js';
/**
 * The steps a new shop has to finish before customers can get quotes, in order, for the services it offers.
 * Each returns whether it is done and where to go to do it: a service's tab and the page inside it.
 */
function steps(app) {
  const { settings, quotePage } = app.server;
  return [
    ...app.services.filter(({ id }) => settings.services[id]).flatMap((service) => service.steps(app).map((step) => ({ ...step, service }))),
    quotePage === null
      ? { label: 'Create the quote page', done: false, action: 'create-page' }
      : { label: 'Publish the quote page', done: quotePage.status === 'publish', action: 'publish-page' },
  ];
}

const HIDDEN_KEY = 'tdpq-setup-hidden';

/** Whether this person folded the checklist away in this browser. A browser that keeps nothing shows it open. */
function isHidden() {
  try {
    return window.localStorage.getItem(HIDDEN_KEY) === '1';
  } catch {
    return false;
  }
}

function setHidden(hidden) {
  try {
    if (hidden) {
      window.localStorage.setItem(HIDDEN_KEY, '1');
    } else {
      window.localStorage.removeItem(HIDDEN_KEY);
    }
  } catch {
    // Nothing to remember it in: it stays as it is until the page is loaded again.
  }
}

/** True once every setup step is finished. */
export function setupComplete(app) {
  return steps(app).every((step) => step.done);
}

/**
 * A checklist shown above the tabs until setup is finished, and a warning when uploaded models
 * can be downloaded by strangers, with the exact server rule that fixes it.
 */
export function setupGuide(app) {
  const list = steps(app);
  const next = list.find((step) => !step.done);
  const page = app.server.quotePage;
  const uploads = app.server.uploads;

  const act = (step) => {
    if (step.action === 'create-page') {
      return h('button', { type: 'button', class: 'button button-primary button-small', onClick: () => app.save('POST', '/quote-page') }, 'Create it for me');
    }
    if (step.action === 'publish-page') {
      // The page exists but is hidden: only people who run the site can open it. Try it first, then publish.
      return [
        h('a', { class: 'button button-small', href: page.viewUrl, target: '_blank', rel: 'noopener' }, 'Try it first'),
        h('button', { type: 'button', class: 'button button-primary button-small', onClick: () => window.confirm('Show the quote page to customers now?') && app.save('POST', '/quote-page/publish') }, 'Publish it'),
        h('a', { href: page.editUrl }, 'Edit page'),
      ];
    }
    return h('button', {
      type: 'button',
      class: 'button button-small',
      onClick: () => openTab(step.tab, step.section),
    }, 'Open');
  };
  // A step for a service the shop does not sell leaves the list once that service is set to Off, at the top of its own tab.
  // One service always stays on, so a shop with a single service has nothing to switch off.
  const several = Object.values(app.server.settings.services).filter(Boolean).length > 1;
  const skip = (step) => step.service && several && h(
    'button',
    { type: 'button', class: 'button-link tdpq-setup-skip', onClick: () => openTab(step.service.id) },
    `Not offering ${step.service.inSentence}? Set it to Off`,
  );

  const openTab = (tab, section) => {
    app.tab = tab;
    if (section) {
      app.sections[tab] = section;
    }
    app.render();
  };
  const fold = (hidden) => h('button', {
    type: 'button',
    class: 'button-link tdpq-setup-fold',
    'aria-expanded': hidden ? 'false' : 'true',
    onClick: () => {
      setHidden(!hidden);
      app.render();
    },
  }, hidden ? 'Show steps' : 'Hide');
  const progress = `${list.filter((step) => step.done).length} of ${list.length} steps done.`;

  return [
    next && isHidden() && h(
      'div',
      { class: 'tdpq-setup tdpq-setup-folded' },
      h('p', {}, h('strong', {}, 'Setup: '), `${progress} Next: ${next.label}.`),
      fold(true),
    ),
    next && !isHidden() && h(
      'div',
      { class: 'tdpq-setup' },
      h('div', { class: 'tdpq-setup-head' }, h('h2', {}, 'Finish setting up'), fold(false)),
      h('p', { class: 'description' }, `${progress} Each service gives quotes once its own steps are done.`),
      h('ol', { class: 'tdpq-setup-steps' }, list.map((step) =>
        h(
          'li',
          { class: step.done ? 'tdpq-setup-done' : step === next ? 'tdpq-setup-next' : '' },
          h('span', { class: 'tdpq-setup-mark', 'aria-hidden': 'true' }, step.done ? '✓' : ''),
          h('span', { class: 'tdpq-setup-label' }, step.label, step.done && h('span', { class: 'screen-reader-text' }, ' (done)')),
          step === next && act(step),
          step === next && skip(step),
        ))),
    ),
    !next && page && h(
      'p',
      { class: 'tdpq-setup-ready' },
      'Your quote page is live: ',
      h('a', { href: page.viewUrl, target: '_blank', rel: 'noopener' }, page.title),
      ' · ',
      h('a', { href: page.editUrl }, 'Edit page'),
    ),
    uploads.exposed === true && h(
      'div',
      { class: 'notice notice-warning inline tdpq-notice' },
      h('p', {}, h('strong', {}, 'Uploaded models can be downloaded by anyone who has their address. '), 'Addresses are long and random, so they cannot be guessed, but your web server should block the folder outright. On nginx, add this inside your site\'s server block and reload nginx:'),
      h('pre', { class: 'tdpq-code' }, `location ^~ ${uploads.path} {\n    deny all;\n}`),
      h('p', {}, h('button', { type: 'button', class: 'button button-small', onClick: () => app.save('POST', '/uploads-check') }, 'Check again')),
    ),
  ];
}
