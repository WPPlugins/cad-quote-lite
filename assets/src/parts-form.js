import { fill, format, h } from './dom.js';
import { createParts, UPLOADS_AT_ONCE } from './parts.js';
import { partsList } from './parts-list.js';
import { pricePanel } from './price-panel.js';
import { aFewAtATime } from './queue.js';
import { dropzone, requestSent } from './ui.js';

/**
 * The frame of a quote form that takes several files: the drop zone, then the preview with the list of parts under
 * it beside the options and the price panel, and what happens when files are added and parts are picked, taken
 * out or sent to the shop. Each file is a part with choices and a price of its own, and the preview and options
 * show the selected one.
 *
 * What a part is belongs to the form that uses this: how its file is read and priced, and what its preview and
 * options are. The frame keeps two things on every part, `ready` (there is something of it to show) and `reading`
 * (the file on its way into it, if any), and the price panel counts on a few more: see pricePanel.
 *
 * @param title   The drop zone's heading.
 * @param preview What the form shows of the selected part, above the list of parts.
 * @param options Where the form draws the selected part's options.
 * @param form    What only the form knows. Besides what pricePanel and partsList ask for:
 *   newPart(fileName, like)  makes a part, with the choices of the part `like` where there is one.
 *   load(part, file)         reads a file into a part, then calls `arrived`, or `turnAway` with why it cannot be
 *                            read. Returns a promise that settles, and never rejects, once the file is with the
 *                            shop, which is when the next waiting file starts.
 *   show(part)               puts a part in the preview.
 *   render(part)             draws the preview's details and the options for a part.
 *   forget(part)             drops whatever is still on its way from the shop for a part.
 *   share(from, to)          gives one part the choices of another.
 */
export function partsForm(root, { t, config, api, title, preview, options, form }) {
  /** The quote's parts, one for each file. The selected one is what the preview and the options show. */
  const parts = createParts();
  const inTurn = aFewAtATime(UPLOADS_AT_ONCE);
  const drop = dropzone({
    t,
    title,
    extensions: config.extensions,
    maxUploadBytes: config.maxUploadBytes,
    // One file chosen on its own takes the place of the selected part's.
    onFile: (file) => read(parts.selected(), file, false),
    several: { room: parts.room, onFiles: addFiles },
  });
  const list = partsList({
    t,
    parts,
    stateOf: form.stateOf,
    choicesOf: form.choicesOf,
    cautionOf: form.cautionOf,
    pictureOf: form.pictureOf,
    // Where a later file's progress and problems are said: the drop zone, which says them at first, is hidden by then.
    note: drop.note,
    onPick: pick,
    onRemove: remove,
    onAdd: drop.choose,
    onReplace: drop.chooseOne,
    onShare: shareChoices,
  });
  const panel = pricePanel({ t, config, api, parts, form: { ...form, onChange: () => list.draw(), pick, startOver, allSent: showSent } });
  const workspace = h(
    'div',
    { class: 'tdpq-workspace', hidden: true },
    h('div', { class: 'tdpq-preview-column' }, preview, list.element),
    h('div', { class: 'tdpq-config-column' }, options, panel.element),
    panel.bar,
  );
  const sent = h('div', { hidden: true });
  drop.acceptDropsOn(workspace);
  fill(root, drop.element, workspace, sent);

  /** Takes the files a customer handed over as new parts of the quote, each starting with the selected part's choices. */
  function addFiles(files) {
    const added = files.map((file) => form.newPart(file.name, parts.selected()));
    parts.add(added);
    added.forEach((part, index) => read(part, files[index], files.length > 1));
    list.say(format(t.partsAddedFiles, files.map((file) => file.name).join(', ')));
  }

  /**
   * Has the form read a file into a part when its turn comes. Only a few files are read and sent at once.
   *
   * @param named Whether to name the file if it cannot be read, as when it was handed over with others.
   */
  function read(part, file, named) {
    part.reading = { file, named };
    draw();
    // One taken out of the quote while it waited is passed over.
    inTurn(async () => parts.has(part) && form.load(part, file));
  }

  /** Puts the selected part in the preview, the options and the price panel. */
  function show() {
    drop.element.hidden = true;
    sent.hidden = true;
    workspace.hidden = false;
    form.show(parts.selected());
    render();
  }

  /** Shows the quote as it now stands: its selected part, or the drop zone while there is no part to show. */
  function showQuote() {
    if (parts.selected() !== null) {
      return show();
    }
    workspace.hidden = true;
    drop.element.hidden = false;
    return draw();
  }

  function render() {
    form.render(parts.selected());
    draw();
  }

  /** Draws the list of parts and the price panel, which are about every part of the quote. */
  function draw() {
    // The list says which files are still being read. Until it is on show, with a part to show and another beside it, this does.
    const unlisted = parts.selected() === null || parts.all().length === 1;
    drop.showProgress(unlisted && parts.all().some((part) => part.reading) ? t.uploading : '');
    list.draw();
    panel.draw();
  }

  function pick(part) {
    if (part !== parts.selected()) {
      parts.select(part);
      list.say(format(t.partsShowing, part.fileName));
      show();
    }
  }

  function remove(part) {
    const onShow = part === parts.selected();
    form.forget(part);
    parts.remove(part);
    list.say(format(t.partsRemoved, part.fileName));
    if (onShow) {
      showQuote();
    } else {
      draw();
    }
  }

  /** Empties the quote, for a customer who is starting another. */
  function startOver() {
    parts.all().forEach(form.forget);
    parts.clear();
    // What was said of the last quote's files is not about the next one's.
    drop.showProblem('');
    showQuote();
  }

  /** Gives every other part the selected part's choices. One the shop has already been asked about is left as it was sent. */
  function shareChoices() {
    for (const part of parts.all().filter((other) => other !== parts.selected() && other.mode !== 'sent')) {
      form.share(parts.selected(), part);
    }
    list.say(t.partsShared);
    draw();
  }

  function showSent() {
    workspace.hidden = true;
    sent.hidden = false;
    fill(sent, requestSent({
      t,
      onAnother: () => {
        sent.hidden = true;
        startOver();
      },
    }));
  }

  return {
    parts,
    draw,
    /** Adds parts the form made itself, as it does for the work of a saved quote. */
    add: (added) => parts.add(added),
    /** For the form to call when a part's file has been read, so there is something of the part to show, or something new. */
    arrived(part) {
      part.ready = true;
      part.reading = null;
      // The part is shown when it is the one on show, or the one the customer is waiting to see.
      parts.settle(part);
      if (part === parts.selected()) {
        show();
      } else {
        draw();
      }
    },
    /** For the form to call with why a part's file could not be read. A part that never had one leaves the quote: there is nothing of it to show. */
    turnAway(part, why) {
      const { file, named } = part.reading;
      part.reading = null;
      if (!part.ready) {
        parts.remove(part);
      }
      drop.addProblem(named ? format(t.fileProblem, file.name, why) : why);
      draw();
    },
    /** Draws again what shows a part after something about it changed: everything for the part on show, its row and the totals for any other. */
    changed(part) {
      if (part === parts.selected()) {
        render();
      } else {
        draw();
      }
    },
    /** Says why something the customer asked of a part cannot be done, where problems with files are said. */
    showProblem: drop.showProblem,
    /** Shows a line in place of the form, while the work of a saved quote is fetched. */
    wait(text) {
      drop.element.hidden = true;
      sent.hidden = false;
      fill(sent, h('p', { class: 'tdpq-muted' }, text));
    },
    /** Goes back to the drop zone, with why the work of a saved quote could not be opened. */
    giveUp(why) {
      sent.hidden = true;
      drop.element.hidden = false;
      drop.showProblem(why);
    },
  };
}
