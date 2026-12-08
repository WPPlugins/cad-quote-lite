import { fill, h } from '../dom.js';
import { focusBoxNamedIn } from './fields.js';
import { generalTab } from './general.js';
import { supportTab } from './support.js';
import { printerOf } from './machines.js';
import { requestsTab } from './requests.js';
import { discardSettings, saveSettings, takeServerState, unsavedSettings } from './settings.js';
import { setupGuide } from './setup.js';
import { statsTab } from './stats.js';

/** How often, and how many times, to ask whether a subscription that was just paid for is confirmed. */
const PENDING_CHECK_MS = 3000;
const PENDING_CHECKS = 40;

/** What a service's dot in the tab bar says, by who can see the service. */
const AVAILABILITY = { off: 'Off', testing: 'Testing', live: 'Live' };

/**
 * The tabs, as [id, label, builder, extra]. Every service has its tab whether or not the shop offers it,
 * so a service that is off can be found and switched on. `extra` is a service's availability, shown by greying
 * a service that is off and a small word beside one being tested, or the number of requests waiting.
 */
function tabsFor(app) {
  const { services, testing } = app.server.settings;
  const { waiting } = app.requests;
  // Testing is always possible. A live service that cannot be offered as things stand is off to customers.
  const availability = (id) => (!services[id] ? 'off' : testing[id] ? 'testing' : app.cover?.allows(app, id) === false ? 'off' : 'live');
  return [
    ['stats', 'Stats', statsTab, {}],
    ['requests', 'Requests', requestsTab, { count: waiting }],
    ...app.services.map(({ id, name, tab }) => [id, name, tab, { availability: availability(id) }]),
    ['general', 'General', generalTab, {}],
    ['support', 'Support', supportTab, {}],
  ];
}

/** The tab named in the page's address, which is how the WordPress menu opens one, or null. */
function tabInAddress() {
  return new URLSearchParams(window.location.search).get('tab');
}

/** The address of a tab, and of a page inside it where one is given, so that a reload, a bookmark or a link comes back to it. */
function addressOf(tab, section = null) {
  const address = new URL(window.location.href);
  address.searchParams.set('tab', tab);
  address.searchParams.delete('section');
  if (section) {
    address.searchParams.set('section', section);
  }
  return address;
}

/**
 * Keeps the page's address and the WordPress menu in step with the open tab and the page open inside it,
 * so a reload or a bookmark comes back to it and the menu marks where the shop owner is.
 */
function showPlaceInAddress(app) {
  window.history.replaceState(null, '', addressOf(app.tab, app.sections[app.tab]));
  for (const item of document.querySelectorAll('#adminmenu .wp-has-current-submenu .wp-submenu li')) {
    const link = item.querySelector('a');
    const opens = link && new URL(link.href, window.location.href).searchParams.get('tab');
    item.classList.toggle('current', opens === app.tab);
    link?.classList.toggle('current', opens === app.tab);
  }
}

/**
 * The items edited in a list, such as a machine or a template, that have changes waiting to be saved, each as
 * { key, name, tab, section }. The lists say where each one is as they draw it: see itemList in fields.js.
 * An answer to a request and a quote being written by hand are among them: see keepUnsent in requests.js.
 */
export function unsavedItems(app) {
  return [...app.places].filter(([key]) => app.drafts.has(key)).map(([key, place]) => ({ key, ...place, name: app.drafts.get(key).name || place.label }));
}

/** Whether anything typed into the screen would be lost by leaving it. */
export function hasUnsaved(app) {
  return unsavedSettings(app).length > 0 || unsavedItems(app).length > 0;
}

/**
 * A bar shown on every tab while anything is unsaved. Settings are spread over the tabs and saved together, and an
 * edited item waits in memory until its own Save is pressed, so what is waiting and the way to it have to be in sight
 * wherever the shop owner goes next. The settings are saved or thrown away from here. An item is opened from here,
 * because only its own form can say what is wrong with it.
 */
function unsavedBar(app) {
  const settings = unsavedSettings(app);
  const items = unsavedItems(app);
  const show = ({ key, tab, section }) => {
    app.tab = tab;
    app.sections[tab] = section;
    app.open.add(key);
    app.render();
  };
  return (settings.length > 0 || items.length > 0) && h(
    'div',
    { class: 'notice notice-warning inline tdpq-notice tdpq-unsaved' },
    settings.length > 0 && h(
      'div',
      { class: 'tdpq-unsaved-row' },
      h('p', {}, `Not saved yet: your changes to ${settings.join(', ')}.`),
      h('button', { type: 'button', class: 'button button-primary', onClick: () => saveSettings(app) }, 'Save'),
      h('button', { type: 'button', class: 'button', onClick: () => discardSettings(app) }, 'Discard'),
    ),
    app.settingsProblem && h('p', { class: 'tdpq-unsaved-problem', role: 'alert' }, app.settingsProblem),
    items.length > 0 && h(
      'div',
      { class: 'tdpq-unsaved-row' },
      h(
        'p',
        {},
        'Not saved yet: ',
        items.flatMap((item, index) => [index > 0 && ', ', h('button', { type: 'button', class: 'button-link', onClick: () => show(item) }, item.name)]),
        `. Open ${items.length === 1 ? 'it' : 'one'} to save or discard it.`,
      ),
    ),
  );
}

/**
 * Builds the admin screen inside its container.
 *
 * @param root     The container PHP rendered.
 * @param parts    services: the services this copy of the plugin has, each as print.js describes, in the order of their tabs.
 *                 state: what their tabs keep beside the main saved state, with its starting values.
 *                 loaders: what loads that state, each given the app.
 *                 generalCards: what builds anything they add to the top of the General tab, each given the app.
 *                 cover: where something besides the shop's own choice decides whether a service can be offered, what the screen
 *                 says about it: banners(app) above the tabs, allows(app, id) for a service, notice(app, id) on its tab, and live(app, id) for what choosing Live means.
 *                 ownSlicer: the Slicer page's words for running a slicing service of your own, where that is offered. See own-slicer.js.
 */
function start(root, { services, state = {}, loaders = [], generalCards = [], ownSlicer = null, cover = null }) {
  const config = JSON.parse(root.dataset.config);

  /**
   * Everything the tabs share. `server` is what is saved; `drafts` holds unsaved edits per item so that
   * saving one card never throws away what is being typed in another.
   */
  const app = {
    config,
    server: null,
    // The slicer's presets for each printer brand the shop's machines use, by brand.
    presets: {},
    presetError: null,
    vendors: [],
    plans: null,
    // Whether the plans have been asked for, which waits for the shop owner until the site is connected.
    plansAsked: false,
    planError: null,
    services,
    generalCards,
    ownSlicer,
    cover,
    ...state,
    machines: [],
    // What a machine's extra cost can be charged per, for each service.
    units: {},
    requests: { waiting: 0, requests: [] },
    savedQuotes: { open: 0, quotes: [] },
    requestFilter: null,
    drafts: new Map(),
    // Where each listed item with a draft is found, by its key, for the bar that says what is unsaved.
    places: new Map(),
    // Each listed item as it was when its editor was opened, by its key, to tell an edit from an edit put back.
    asSaved: new Map(),
    // Why the settings were last refused, until they are saved or discarded.
    settingsProblem: null,
    showUnsaved,
    open: new Set(),
    dragging: null,
    tab: 'stats',
    // The page open inside each service's tab.
    sections: {},
    notice: null,
    render,

    async call(method, path, body) {
      const response = await fetch(config.api + path, {
        method,
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': config.nonce, ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : undefined,
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok) {
        throw new Error(payload.message || 'Something went wrong. Try again.');
      }
      return payload;
    },

    /**
     * Sends a change, then shows the result. `store` is given the response and runs only when it worked.
     * `done` is what to say when it did: "Saved", or "Deleted" for a deletion, unless told otherwise.
     * `at` names the thing being saved, such as an item's key. A refusal is then shown beside that thing, where
     * the shop owner is looking, and not at the top of the screen. See placedNotice().
     */
    async change(method, path, body, store, done = method === 'DELETE' ? 'Deleted' : 'Saved', at = null) {
      try {
        store(await app.call(method, path, body));
        app.notice = { kind: 'success', text: done };
      } catch (error) {
        app.notice = { kind: 'error', text: error.message, at };
      }
      render();
    },

    /** Runs a save or delete, then shows the result. `after` runs only when it worked. `at` is as for change(). */
    save(method, path, body, after, at) {
      return app.change(method, path, body, (server) => {
        app.server = server;
        after?.();
      }, undefined, at);
    },

    /** The message about the thing called `at`, for that thing to show beside itself, or nothing when there is none. */
    placedNotice(at) {
      return app.notice?.at === at
        && h('div', { class: `notice notice-${app.notice.kind} inline tdpq-notice tdpq-notice-placed`, role: 'alert' }, h('p', {}, app.notice.text));
    },

    /**
     * Loads what the tabs need beyond the main state: the machines, the inbox of quote requests, and whatever each
     * service keeps of its own, whether the service is on or not. Asked for once at startup and again when settings are saved, never polled.
     * Failure is shown, not thrown.
     */
    async loadServiceData() {
      try {
        [{ machines: app.machines, units: app.units }, app.requests, app.savedQuotes] = await Promise.all([
          app.call('GET', '/machines'),
          app.call('GET', '/requests'),
          app.call('GET', '/saved-quotes'),
          ...loaders.map((load) => load(app)),
        ]);
      } catch (error) {
        app.notice = { kind: 'error', text: error.message };
      }
    },

    /** Loads the slicer's presets for one printer brand, unless they are already here. */
    async loadBrand(vendor) {
      if (vendor && !app.presets[vendor]) {
        app.presets[vendor] = await app.call('GET', `/presets?vendor=${encodeURIComponent(vendor)}`).catch(() => null);
      }
    },

    /** Loads the slicer's printer brands, and its presets for the brand of each of the shop's printers. Failure is shown, not thrown. */
    async loadPresets() {
      app.presets = {};
      app.presetError = null;
      if (!app.server.settings.slicerUrl) {
        app.presetError = ownSlicer?.notConnected ?? 'Not connected yet. Start free or subscribe below.';
        return;
      }
      // The server has already tried the address and key. When that failed there is nothing to ask for, and its reason is the one to show.
      if (app.server.account?.problem) {
        app.vendors = [];
        app.presetError = app.server.account.problem;
        return;
      }
      try {
        app.vendors = (await app.call('GET', '/presets')).vendors;
        await Promise.all(app.machines.map((machine) => app.loadBrand(machine.printerPreset.split('/')[0])));
      } catch (error) {
        app.presetError = error.message;
      }
    },

    /** Loads the hosted service's plans, for a shop that has not subscribed. Failure is shown, not thrown. */
    async loadPlans() {
      app.plansAsked = true;
      try {
        app.plans = (await app.call('GET', '/subscription/plans')).plans;
      } catch (error) {
        app.planError = error.message;
      }
    },

    /** Presets of one kind that work with a printer, named by its slicer id such as "BBL/Bambu Lab P1S 0.4 nozzle", as [id, label] pairs. */
    compatible(kind, printerPreset) {
      const [vendor, ...model] = printerPreset.split('/');
      const printer = model.join('/');
      const suited = (app.presets[vendor]?.[kind] ?? []).filter((preset) => preset.compatiblePrinters.includes(printer));
      // The slicer ends a preset's name with the printer it was first written for, such as "@BBL X1C", which reads as the
      // wrong printer on any other it suits. That ending is left off, unless two presets would then be called the same.
      const short = (preset) => preset.name.replace(/\s*@.*$/, '');
      const shared = (preset) => suited.filter((other) => short(other) === short(preset)).length > 1;
      return suited.map((preset) => [preset.id, shared(preset) ? preset.name : short(preset)]);
    },
  };

  /** Holds the bar that says what is unsaved. It is kept from one drawing of the screen to the next, so it can change while a box is being typed in. */
  const unsaved = h('div', {});
  /** What the bar last said, so it is only drawn again when that changes. */
  let unsavedSays = '';

  /** Shows what is unsaved as it stands now, without drawing the screen again, which would take the cursor out of the box being typed in. */
  function showUnsaved() {
    const bar = unsavedBar(app);
    // Drawn again only when it would say something different. Leaving a box tells this function too, and a bar
    // replaced at that moment would take its Save button from under the pointer that is pressing it.
    const says = bar ? bar.textContent : '';
    if (says !== unsavedSays) {
      unsavedSays = says;
      fill(unsaved, bar);
    }
  }

  function render() {
    const tabs = tabsFor(app);
    const [, , tab] = tabs.find(([id]) => id === app.tab) ?? tabs[0];
    showPlaceInAddress(app);

    fill(
      root,
      setupGuide(app),
      app.cover?.banners(app),
      h(
        'nav',
        { class: 'tdpq-tabbar', 'aria-label': 'CAD Quote' },
        tabs.map(([id, label, , { availability, count }]) =>
          h(
            'a',
            {
              // A real address, so the tab can be opened in a new window. A plain click only changes what is shown.
              href: addressOf(id, app.sections[id]).href,
              class: `tdpq-tabbar-tab ${id === app.tab ? 'tdpq-tabbar-current' : ''} ${availability === 'off' ? 'tdpq-tabbar-off' : ''}`,
              'aria-current': id === app.tab ? 'page' : false,
              onClick: (event) => {
                // A click that asks for a new tab or window is the browser's to follow.
                if (event.metaKey || event.ctrlKey || event.shiftKey) {
                  return;
                }
                event.preventDefault();
                app.tab = id;
                app.notice = null;
                render();
              },
            },
            label,
            // A live service needs no remark and one that is off is greyed. One being tested says so, as that is the state to remember.
            availability === 'testing' && h('span', { class: 'tdpq-state' }, AVAILABILITY.testing),
            availability === 'off' && h('span', { class: 'screen-reader-text' }, `, ${AVAILABILITY.off}`),
            count > 0 && h('span', { class: 'tdpq-count' }, String(count)),
          )),
      ),
      unsaved,
      // A message about one thing on the page is shown beside it. Any other stays in sight at the top of the window.
      app.notice && !app.notice.at && h('div', { class: `notice notice-${app.notice.kind} inline tdpq-notice tdpq-notice-top`, role: 'status' }, h('p', {}, app.notice.text)),
      tab(app),
    );
    app.notice = null;
    showUnsaved();
    // What is being saved may be taller than the window, so its message is brought to where it can be read.
    const placed = root.querySelector('.tdpq-notice-placed');
    if (placed) {
      placed.scrollIntoView({ block: 'center' });
      focusBoxNamedIn(placed.parentElement, placed.textContent);
    }
  }

  /** Tells a shop owner coming back from checkout how it went. */
  function showSubscriptionOutcome() {
    const { justConnected, problem } = app.server.subscription;
    if (justConnected) {
      app.notice = { kind: 'success', text: 'Subscribed. This site is now connected to the slicing service.' };
    } else if (problem) {
      app.notice = { kind: 'error', text: problem };
    }
  }

  /**
   * After checkout the payment provider confirms the payment a few seconds later.
   * Until then the server says the subscription is pending, so keep asking for a while.
   */
  async function connectWhenPaid() {
    for (let attempt = 0; attempt < PENDING_CHECKS && app.server.subscription.pending; attempt += 1) {
      await new Promise((resolve) => setTimeout(resolve, PENDING_CHECK_MS));
      takeServerState(app, await app.call('GET', '/state'));
      if (!app.server.subscription.pending) {
        await app.loadPresets();
        showSubscriptionOutcome();
        render();
      }
    }
  }

  // Typing into a settings page changes the settings draft and nothing else, so the bar is told from here.
  // A refusal of the settings has been read once they are being put right, so it goes with the first change.
  const settingsTouched = () => {
    app.settingsProblem = null;
    showUnsaved();
  };
  root.addEventListener('input', settingsTouched);
  root.addEventListener('change', settingsTouched);
  // The browser asks before the page is left or reloaded with work unsaved. What it says is its own.
  window.addEventListener('beforeunload', (event) => {
    if (hasUnsaved(app)) {
      event.preventDefault();
    }
  });

  (async () => {
    root.textContent = 'Loading…';
    try {
      app.server = await app.call('GET', '/state');
      // The machines say which printer brands to load presets for, so they come first.
      await app.loadServiceData();
      await app.loadPresets();
      if (app.server.settings.services.print && (app.presetError || !printerOf(app))) {
        app.tab = 'print';
        app.sections.print = app.presetError ? 'slicer' : 'machines';
      }
      // A link to this screen can ask for the General tab.
      if (window.location.hash === '#general') {
        app.tab = 'general';
      }
      // The WordPress menu opens a tab by naming it in the address, and that is what the shop owner asked for.
      if (tabsFor(app).some(([id]) => id === tabInAddress())) {
        app.tab = tabInAddress();
        // The address may name a page inside the tab too. One the tab does not have opens its first page.
        const section = new URLSearchParams(window.location.search).get('section');
        if (section) {
          app.sections[app.tab] = section;
        }
      }
      showSubscriptionOutcome();
      render();
      // A shop on the hosted service with a monthly limit is shown the plans it could move to. A shop that has
      // not connected asks to see them, so nothing is sent to the hosted service before its owner chooses to.
      if (app.server.subscription.hosted && !app.server.account?.billed && app.server.account?.monthlySlices !== null) {
        app.loadPlans().then(render);
      }
      await connectWhenPaid();
    } catch (error) {
      root.textContent = error.message;
    }
  })();
}

/** Starts the admin screen, when this page is the plugin's own. `parts` is what start() takes. */
export function startAdmin(parts) {
  const root = document.getElementById('tdpq-admin');
  if (root) {
    start(root, parts);
  }
}
