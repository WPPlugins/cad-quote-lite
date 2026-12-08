import { h } from '../dom.js';
import { numberInput, textInput } from './fields.js';
import { rowList } from './settings.js';

/** The most options a shop can offer, which is as many as fit in one row of the quote form. */
const MOST_OPTIONS = 4;
/** The days of the week, numbered as they are stored: 1 for Monday to 7 for Sunday. */
const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'].map((name, index) => [index + 1, name]);

/**
 * The Turnaround card: the choices of how soon work is ready, what each does to the price, and the days
 * the shop works, which the ready-by date is counted in.
 *
 * @param turnaround  The shop's turnaround settings as they are being edited: `options` and `weekdays`.
 * @param redraw      Draws the screen again, after a row is added or removed.
 */
export function turnaroundCard(turnaround, redraw) {
  const edited = () => {};
  const works = (day) => turnaround.weekdays.includes(day);

  return h(
    'div',
    { class: 'tdpq-card' },
    h('h2', {}, 'Turnaround'),
    h('p', { class: 'description' }, 'Let customers choose how soon they need their order, such as Standard, Express or Economy. Each option takes a number of working days and can make every part cost more or less. You can offer up to four, and customers start on the first one. With no options, customers are not asked and nothing changes.'),
    h('p', { class: 'description' }, 'A price change of 25% adds a quarter to each part, and -10% takes a tenth off. It applies after quantity discounts and the minimum price, and not to the startup cost. Customers see the date their order will be ready next to each option. That is when the job is finished at your shop, not when it is delivered.'),
    // A new option has no id: the plugin gives it one when it is saved.
    rowList(turnaround.options, () => ({ id: '', name: '', days: 5, percent: 0 }), (row) => [
      textInput(row, 'name', edited, { placeholder: 'Express', maxLength: 40, 'aria-label': 'Name' }),
      numberInput(row, 'days', edited, { min: 0, max: 365, step: 1, 'aria-label': 'Working days' }),
      'working days, price',
      numberInput(row, 'percent', edited, { min: -90, max: 500, step: 1, 'aria-label': 'Price change in percent' }),
      '%',
    ], 'Add turnaround option', redraw, MOST_OPTIONS),
    h(
      'div',
      { class: 'tdpq-group', role: 'group', 'aria-label': 'Days you work' },
      h('span', { class: 'tdpq-field-label' }, 'Days you work'),
      h('span', { class: 'description' }, 'Working days are counted on these days only.'),
      h('div', { class: 'tdpq-ticks' }, WEEKDAYS.map(([day, name]) =>
        h('label', {}, h('input', {
          type: 'checkbox',
          checked: works(day),
          onChange: (event) => {
            turnaround.weekdays = WEEKDAYS.map(([id]) => id).filter((id) => (id === day ? event.target.checked : works(id)));
          },
        }), ` ${name}`))),
    ),
  );
}
