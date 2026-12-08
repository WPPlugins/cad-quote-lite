import { createApi } from './api.js';
import { fill, format, h } from './dom.js';
import { savedQuote } from './saved-quote.js';

/** The colour actually painted behind an element: its own background, or the nearest ancestor's. */
function backdropOf(element) {
  for (let node = element; node; node = node.parentElement) {
    const colour = getComputedStyle(node).backgroundColor;
    if (colour && colour !== 'transparent' && !/,\s*0\)$/.test(colour)) {
      return colour;
    }
  }
  return null;
}

/** How many quote forms have been built on the page, so the tabs and panel of each can have ids of their own. */
let mounted = 0;

/**
 * Builds the quote form inside one container put on the page by the shortcode or block.
 * A shop offering more than one service gets a row of tabs to choose between them.
 */
function mount(root, forms) {
  const config = JSON.parse(root.dataset.config);
  // Floating labels and the sticky price bar need an opaque colour that matches whatever the theme paints behind us.
  const backdrop = backdropOf(root);
  if (backdrop !== null && !root.matches('.tdpq-scheme-light, .tdpq-scheme-dark')) {
    root.style.setProperty('--tdpq-page', backdrop);
  }

  const form = h('div', { class: 'tdpq-form' });
  // Shown only to the shop's own staff, who are the only ones served a service that is still being tested.
  const testing = h('p', { class: 'tdpq-testing', role: 'note', hidden: true });
  /** `restore` is the work of a saved quote for the form to open on, where the customer came for that. */
  const show = (service, restore = null) => {
    tabList.hidden = false;
    // Each form gets the settings every service shares, plus its own.
    forms[service](form, { ...config, ...config[service], service, restore });
    for (const tab of tabs) {
      const selected = tab.dataset.service === service;
      tab.setAttribute('aria-selected', String(selected));
      // Only the open tab is a stop for the Tab key. The arrow keys move between the rest, as in any tab list.
      tab.tabIndex = selected ? 0 : -1;
      if (selected) {
        form.setAttribute('aria-labelledby', tab.id);
      }
    }
    // Only the open service's notice: a shop testing four services would otherwise see four on every tab.
    const { testing: beingTested, label } = config.services.find(({ id }) => id === service);
    testing.hidden = !beingTested;
    testing.textContent = beingTested ? format(config.text.testingNotice, label) : '';
  };
  mounted += 1;
  const panelId = `tdpq-panel-${mounted}`;
  const tabs = config.services.length < 2 ? [] : config.services.map(({ id, label }) => {
    const tab = h('button', { type: 'button', class: 'tdpq-tab', role: 'tab', id: `tdpq-tab-${mounted}-${id}`, 'aria-controls': panelId, onClick: () => show(id), onKeydown: step }, label);
    tab.dataset.service = id;
    return tab;
  });
  const tabList = h('div', { class: 'tdpq-tabs', role: 'tablist' }, tabs);
  if (tabs.length > 0) {
    form.id = panelId;
    form.setAttribute('role', 'tabpanel');
  }

  /** Left and Right move to the tab beside this one and open it, Home and End to the first and last. */
  function step(event) {
    const at = tabs.indexOf(event.currentTarget);
    const to = { ArrowRight: (at + 1) % tabs.length, ArrowLeft: (at - 1 + tabs.length) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key];
    if (to === undefined) {
      return;
    }
    event.preventDefault();
    show(tabs[to].dataset.service);
    tabs[to].focus();
  }

  fill(
    root,
    (config.copy.heading || config.copy.intro) && h(
      'header',
      { class: 'tdpq-header' },
      config.copy.heading && h('h2', { class: 'tdpq-heading' }, config.copy.heading),
      config.copy.intro && h('p', { class: 'tdpq-muted' }, config.copy.intro),
    ),
    tabs.length > 0 && tabList,
    testing,
    form,
  );
  if (!config.saved) {
    return show(config.services[0].id);
  }
  // A customer who followed the link in their quote email sees that quote first. The forms wait behind it.
  tabList.hidden = true;
  const service = config.saved.service;
  savedQuote(form, {
    t: config.text,
    saved: config.saved,
    api: createApi(config.api, config.text.networkError, config.nonce),
    openForm: forms[service] && config[service] ? (restore) => leaveSaved(() => show(service, restore)) : null,
    startNew: () => leaveSaved(() => show(config.services[0].id)),
  });
}

/**
 * Builds every quote form on the page.
 *
 * @param forms What builds each service's form, by service id.
 */
/**
 * Moves on from a saved quote to a form. The quote's token is taken out of the address first, so that a reload
 * or a shared link opens the form and not the saved quote again.
 */
function leaveSaved(open) {
  const address = new URL(window.location.href);
  address.searchParams.delete('tdpq_saved');
  window.history.replaceState(null, '', address);
  return open();
}

export function mountQuoteForms(forms) {
  for (const root of document.querySelectorAll('.tdpq[data-config]')) {
    mount(root, forms);
  }
}
