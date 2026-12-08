import { h } from '../dom.js';

const FULL_VERSION_URL = 'https://www.bxprecision.com.au/cad-quote';

/**
 * The one place the free edition's own screen mentions the full version: a plain line on the General tab.
 * It is information, not a control, and nothing else on the screen points to it.
 */
export function fullVersionNote() {
  return h(
    'p',
    { class: 'description' },
    'Quoting for laser cutting, laser marking and engraving, CNC cutting and CNC machining is in the full version of CAD Quote, a separate paid plugin from BX Precision. ',
    h('a', { href: FULL_VERSION_URL, target: '_blank', rel: 'noopener' }, 'About the full version'),
  );
}
