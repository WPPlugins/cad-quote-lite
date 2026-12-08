import { h } from '../dom.js';
import { availability } from './settings.js';

/** The facts about this site worth sending with a question, as [label, value] rows: the server's, then which services are on. */
function siteDetails(app) {
  const services = app.services.map(({ id, name }) => `${name} ${availability(app.server.settings, id)}`).join(', ');
  return [...app.config.support.site, ['Services', services]];
}

const asText = (rows) => rows.map(([label, value]) => `${label}: ${value}`).join('\n');

/** An email to support with the site's details already under where the question goes. */
function emailAddress(app) {
  const body = `\n\n\n--- Details of my site (please leave these in) ---\n${asText(siteDetails(app))}\n`;
  return `mailto:${app.config.support.email}?subject=${encodeURIComponent('CAD Quote support')}&body=${encodeURIComponent(body)}`;
}

/**
 * Where to get help: the documentation, an email to support, and this site's details to send with it.
 * Nothing is sent from here; the shop owner's own email program does the sending.
 */
export function supportTab(app) {
  const { support } = app.config;
  const rows = siteDetails(app);
  const copied = h('span', { class: 'tdpq-support-copied', role: 'status' });
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(asText(rows));
      copied.textContent = 'Copied.';
    } catch {
      copied.textContent = 'Could not copy. Select the details and copy them by hand.';
    }
  };

  return h(
    'div',
    { class: 'tdpq-tab' },
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Documentation'),
      h('p', { class: 'description' }, 'Setting up, machines, materials, pricing and updates, step by step.'),
      h('p', {}, h('a', { class: 'button', href: support.documentation, target: '_blank', rel: 'noopener' }, 'Open the documentation')),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Email support'),
      h('p', { class: 'description' }, 'Say what you were doing, what you expected and what happened instead. A screenshot helps. Replies come by email.'),
      h(
        'p',
        { class: 'tdpq-support-actions' },
        h('a', { class: 'button button-primary', href: emailAddress(app) }, 'Write to support'),
        h('a', { href: `mailto:${support.email}` }, support.email),
      ),
      h('p', { class: 'description' }, 'The button opens your email program with the details below already written in. Nothing is sent from this screen.'),
    ),
    h(
      'div',
      { class: 'tdpq-card' },
      h('h2', {}, 'Details of your site'),
      h('p', { class: 'description' }, 'These answer the first questions support would ask. They hold no passwords, keys or customer details.'),
      h('table', { class: 'tdpq-support-details' }, h('tbody', {}, rows.map(([label, value]) => h('tr', {}, h('th', { scope: 'row' }, label), h('td', {}, value))))),
      h('p', { class: 'tdpq-support-actions' }, h('button', { type: 'button', class: 'button', onClick: copy }, 'Copy details'), copied),
    ),
  );
}
