import { h } from '../dom.js';
import { focusBoxNamedIn, numbersAllowed } from './fields.js';

const KEY = 'settings';

/**
 * The one draft of the shop's settings. Every settings page edits it and every Save button posts it whole,
 * so an edit made on one tab is still there, and still saved, from any other.
 */
export function settingsDraft(app) {
  if (!app.drafts.has(KEY)) {
    app.drafts.set(KEY, { ...structuredClone(app.server.settings), slicerApiKey: '' });
  }
  return app.drafts.get(KEY);
}

/** Who can see a service, going by a set of settings: "off", "testing" (the shop's own staff) or "live" (customers). */
export function availability(settings, id) {
  return !settings.services[id] ? 'off' : settings.testing[id] ? 'testing' : 'live';
}

/**
 * What has been changed in the settings and not saved yet, as the names the bar gives them: each service whose
 * availability or own pricing differs from what is saved, and "the settings" for anything else.
 * The settings sit on every tab and are saved together, so the screen says so on every tab until they are.
 * Putting a value back as it was is not a change.
 */
export function unsavedSettings(app) {
  const draft = app.drafts.get(KEY);
  if (!draft) {
    return [];
  }
  const saved = { ...app.server.settings, slicerApiKey: '' };
  const same = (one, other) => JSON.stringify(one) === JSON.stringify(other);
  const ofService = (settings, id) => [availability(settings, id), settings.servicePricing[id]];
  const shared = ({ services, testing, servicePricing, ...rest }) => rest;
  const names = app.services.filter(({ id }) => !same(ofService(draft, id), ofService(saved, id))).map(({ name }) => name);
  return same(shared(draft), shared(saved)) ? names : [...names, 'the settings'];
}

/** Throws away every unsaved change to the settings. */
export function discardSettings(app) {
  app.drafts.delete(KEY);
  app.settingsProblem = null;
  app.render();
}

/**
 * Takes the saved state afresh from the server. Settings being edited are kept, but a draft nobody has touched
 * is dropped, so that a setting the server changed by itself does not look like an unsaved edit.
 */
export function takeServerState(app, server) {
  const edited = unsavedSettings(app).length > 0;
  app.server = server;
  if (!edited) {
    app.drafts.delete(KEY);
  }
}

/**
 * Saves the whole settings draft, then shows the result.
 * A number on the open page that its box does not allow stops the save there, with the browser saying what is allowed.
 * A refusal from the server is kept for the bar that says the settings are unsaved, which is in sight on every tab.
 */
export async function saveSettings(app) {
  const draft = settingsDraft(app);
  if (!numbersAllowed(document.getElementById('tdpq-admin'))) {
    return;
  }
  const changedSlicer = draft.slicerUrl !== app.server.settings.slicerUrl || draft.slicerApiKey !== '';
  try {
    app.server = await app.call('POST', '/settings', draft);
    app.drafts.delete(KEY);
    app.settingsProblem = null;
    // The server keeps 3D printing on when every service is switched off, which would otherwise look like a save that did not take.
    app.notice = !draft.services.print && app.server.settings.services.print
      ? { kind: 'warning', text: 'Saved. 3D printing stays on, because at least one service has to be.' }
      : { kind: 'success', text: 'Saved' };
    // The settings may point at another slicing service now, so what was said about the last one is forgotten.
    app.planError = null;
    // Services may have been switched on, and theirs is the data their tabs and setup steps show.
    await Promise.all([app.loadPresets(), app.loadServiceData()]);
    // A new address or key that does not connect is saved all the same, but never under a plain "Saved".
    if (changedSlicer && app.presetError && app.server.settings.slicerUrl) {
      app.notice = { kind: 'warning', text: `Saved, but the slicing service is not connected. ${app.presetError}` };
    }
  } catch (error) {
    if (unsavedSettings(app).length > 0) {
      app.settingsProblem = error.message;
    } else {
      app.notice = { kind: 'error', text: error.message };
    }
  }
  app.render();
  if (app.settingsProblem) {
    focusBoxNamedIn(document.getElementById('tdpq-admin'), app.settingsProblem, true);
  }
}

/** The Save button that ends every page of settings. */
export function saveButton(app) {
  return h('p', {}, h('button', { type: 'button', class: 'button button-primary button-large', onClick: () => saveSettings(app) }, 'Save settings'));
}

/**
 * An editable list of small rows, such as strength options or discount tiers. `buildRow` is given the row and its position.
 * With `most`, no more rows than that can be added.
 */
export function rowList(rows, makeBlank, buildRow, addLabel, redraw, most = Infinity) {
  return h(
    'div',
    { class: 'tdpq-rows' },
    rows.map((row, index) =>
      h('div', { class: 'tdpq-mini-row' }, buildRow(row, index), h('button', {
        type: 'button',
        class: 'button-link button-link-delete',
        onClick: () => { rows.splice(index, 1); redraw(); },
      }, 'Remove'))),
    rows.length < most && h('button', { type: 'button', class: 'button', onClick: () => { rows.push(makeBlank()); redraw(); } }, addLabel),
  );
}

/**
 * The pages inside a service's tab, as a row of small buttons, and the page that is open.
 * `sections` is a list of [id, label, build]. The choice is kept per service on `app.sections`.
 */
function sectionPages(app, service, sections) {
  const [current, , build] = sections.find(([id]) => id === app.sections[service]) ?? sections[0];
  return [
    h(
      'div',
      { class: 'tdpq-sections', role: 'group', 'aria-label': 'Pages' },
      sections.map(([id, label]) =>
        h('button', {
          type: 'button',
          class: `tdpq-section ${id === current ? 'tdpq-section-active' : ''}`,
          'aria-pressed': String(id === current),
          onClick: () => {
            app.sections[service] = id;
            app.render();
          },
        }, label)),
    ),
    // A page is one element or a list of cards.
    build(),
  ].flat();
}

/** The choices of who can see a service, as [value, label, what it means]. */
const AVAILABILITY = [
  ['off', 'Off', 'Nobody sees it. You can still set everything up below.'],
  ['testing', 'Testing', 'Only signed-in shop managers see it on the quote page.'],
  ['live', 'Live', 'Customers can use it.'],
];

/**
 * The one choice of who sees a service: nobody, the shop's own staff, or customers.
 * It is stored as two switches, on and testing, but a shop owner thinks of it as these three states.
 */
function availabilityChoice(app, draft, id) {
  const current = availability(draft, id);
  return h(
    'div',
    { class: 'tdpq-availability', role: 'radiogroup', 'aria-label': 'Who can see this service' },
    AVAILABILITY.map(([value, label, said]) => {
      // Something besides the shop's own choice may decide whether a service can go live, and then it says what Live means for now.
      const meaning = (value === 'live' && app.cover?.live(app, id)) || said;
      return h(
        'label',
        { class: `tdpq-availability-option ${value === current ? 'tdpq-availability-chosen' : ''}` },
        h('input', {
          type: 'radio',
          name: `tdpq-availability-${id}`,
          checked: value === current,
          onChange: () => {
            draft.services[id] = value !== 'off';
            draft.testing[id] = value === 'testing';
            app.render();
          },
        }),
        h('span', {}, h('strong', {}, label), h('span', { class: 'description' }, meaning)),
      );
    }),
  );
}

/**
 * A service's tab: what it is, who can see it, then its pages.
 * That choice has no Save button of its own: the screen shows one on every tab while any is unsaved.
 * The pages are there whether or not the service is on, so a shop can set a service up fully before testing it or offering it.
 *
 * @param app      Shared admin state.
 * @param options  id: the service, such as "print".
 *                 name: what the service is called.
 *                 pricing: one or two sentences on how the service is priced.
 *                 sections: the pages as [id, label, build].
 */
export function serviceTab(app, { id, name, pricing, sections }) {
  const draft = settingsDraft(app);

  return h(
    'div',
    { class: 'tdpq-tab' },
    app.cover?.notice(app, id),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', { class: 'tdpq-service-name' }, name),
      h('p', { class: 'description' }, pricing),
      // Changing it brings up the Save bar, which stays in sight on every tab until the change is saved.
      availabilityChoice(app, draft, id),
      h('p', { class: 'description' }, 'At least one service is always testing or live.'),
    ),
    sectionPages(app, id, sections),
  );
}
