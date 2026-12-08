import { h } from './dom.js';
import { createPreview } from './preview.js';
import { pictureOf } from './ui.js';

/**
 * Makes small pictures of models that are not on show, for a quote's list of parts and for the shop. They are
 * drawn out of sight by a preview of their own, which is only made when the first picture is asked for: a quote
 * of one part never needs it.
 *
 * @param root The quote form, which the hidden preview is put in so that it takes the form's colours.
 * @returns A function that gives a picture of a model in a colour as an address an image can show, or an empty
 *          string when the browser cannot draw one.
 */
export function createStudio(root) {
  // The preview is drawn at the size of its stage, which a holder with no size of its own keeps out of sight.
  const stage = h('div');
  const holder = h('div', { class: 'tdpq-studio', 'aria-hidden': 'true' }, stage);
  let preview = null;
  let unavailable = false;

  return (geometry, colour, background) => {
    if (unavailable) {
      return '';
    }
    try {
      if (preview === null) {
        root.append(holder);
        preview = createPreview(stage, {});
      }
      preview.setGeometry(geometry);
      preview.setColour(colour);
      return pictureOf(preview.snapshot(), background);
    } catch (error) {
      console.error('CAD Quote: pictures of the parts could not be drawn.', error);
      unavailable = true;
      holder.remove();
      return '';
    }
  };
}
