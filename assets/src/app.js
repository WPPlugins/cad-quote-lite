import { ApiError, createApi } from './api.js';
import { fill, format, h } from './dom.js';
import { binaryStl, fitsBed, measure, MM_PER_INCH, openEdges, sizeOf, turned } from './geometry.js';
import { icon } from './icons.js';
import { loadGeometry } from './loader.js';
import { partsForm } from './parts-form.js';
import { createPreview } from './preview.js';
import { createStudio } from './studio.js';
import { turnaroundList } from './turnarounds.js';
import { machineChoice, minimumNote, orderFeeNote, pictureOf, priceBreakdown, quantityField, roughly, takesMaterial, turnaroundChoice } from './ui.js';

const POLL_MS = 1500;
const DEBOUNCE_MS = 250;
/** How long the customer must leave the options alone before the part is sliced for them. A slice can take a minute, so one is not started for every option tried on the way to the ones they want. */
const SETTLE_MS = 1500;
/** What shows behind the part in the picture sent to the shop. Light, so it prints well on a job card. */
const PICTURE_BACKGROUND = '#f3f4f6';
/**
 * The choices a new part starts with, taken from the part selected when it is added, and the ones that part can
 * give to every other. How many of a part are wanted is not among them: that goes with the part.
 */
const SHARED_CHOICES = ['machineId', 'materialId', 'colour', 'profileId', 'infill', 'turnaround'];

/** Builds the 3D printing quote form inside the given container. */
export function mountPrint(root, config) {
  const t = config.text;
  const api = createApi(config.api, t.networkError, config.nonce);
  const number = new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 1 });
  /** A model no bigger than this across, in millimetres, is asked about: it may have been drawn in inches. */
  const TINY_MM = 10;
  const megabytes = `${Math.round(config.maxUploadBytes / 1048576)} MB`;

  const studio = createStudio(root);
  let viewer = null;
  let previewUnavailable = false;
  /** Whether the customer has the price details open. See priceBreakdown. */
  const breakdownKept = {};
  const turnarounds = turnaroundList(config.turnarounds);

  const machine = (part) => config.machines.find((item) => item.id === part.machineId);
  /** The materials and quality levels a part's machine works with. The shop only lists machines that have both. */
  const materials = (part) => config.materials.filter((item) => takesMaterial(machine(part), item.id));
  const profiles = (part) => config.profiles.filter((item) => item.machineId === part.machineId);
  const material = (part) => config.materials.find((item) => item.id === part.materialId);
  const colourHex = (part) => material(part).colours.find((item) => item.name === part.colour).hex;
  /** The strengths a part's machine prints in: the shop's, or the ones it was given. One that offers none of the shop's offers them all. */
  const strengths = (part) => {
    const offered = config.strengths.filter((item) => machine(part).infills === null || machine(part).infills.includes(item.infill));
    return offered.length > 0 ? offered : config.strengths;
  };
  const fits = (part) => fitsBed(part.stats.sizeMm, machine(part).sizeMm, machine(part).round);
  /** Whether the part is smaller than its machine makes: any side under its smallest. */
  const tooSmall = (part) => machine(part).minSideMm > 0 && Math.min(...part.stats.sizeMm) < machine(part).minSideMm;
  const selection = (part) => ({
    model: part.model,
    machine: part.machineId,
    material: part.materialId,
    colour: part.colour,
    profile: part.profileId,
    infill: part.infill,
    quantity: part.quantity,
    ...(part.turnaround === null ? {} : { turnaround: part.turnaround }),
  });

  function firstInStock(item) {
    return item.colours.find((colour) => colour.inStock).name;
  }

  /** Keeps a part's material and quality where its machine offers them, and picks the machine's first otherwise. */
  function fitChoicesToMachine(part) {
    if (!materials(part).some((item) => item.id === part.materialId)) {
      part.materialId = materials(part)[0].id;
      part.colour = firstInStock(material(part));
    }
    if (!profiles(part).some((item) => item.id === part.profileId)) {
      part.profileId = profiles(part)[0].id;
    }
    if (!strengths(part).some((item) => item.infill === part.infill)) {
      part.infill = (strengths(part).find((item) => item.infill === machine(part).defaultInfill) ?? strengths(part)[0]).infill;
    }
  }

  /**
   * A part of the quote: one file, what is chosen for it and how far its price has got.
   *
   * @param like The part whose choices it starts with, or null to start with the shop's first of each.
   */
  function newPart(fileName, like) {
    const part = {
      fileName,
      /** The model as the customer's file has it, before any change of units. */
      source: null,
      /** The model as it is shown and priced. */
      geometry: null,
      /** The file's token once the shop has it. */
      model: null,
      stats: null,
      /** What the model's numbers are taken to be: "mm", or "in" once the customer says it was drawn in inches. */
      units: 'mm',
      /** Whether the units are already known, as they are for a model that came back from a saved quote. */
      unitsSettled: false,
      /** Whether the model's surface has gaps, which makes its volume and price uncertain. */
      gaps: false,
      machineId: config.machines[0].id,
      materialId: null,
      colour: null,
      profileId: null,
      infill: null,
      /** The shop's first turnaround to begin with, or null where it offers none. */
      turnaround: config.turnarounds[0]?.id ?? null,
      ...(like && Object.fromEntries(SHARED_CHOICES.map((choice) => [choice, like[choice]]))),
      quantity: 1,
      quote: null,
      estimate: null,
      /** A rough weight, print time and total from the shop, shown until the slicer has the real ones. */
      guess: null,
      /** Counts the prices asked for, so that an answer to an earlier question is told from the answer to the last. */
      run: 0,
      timer: null,
      /** The address of the cart once this part is in it, until the customer changes something about it. */
      added: null,
      /** "price" while quoting on the spot, "request" while the customer is asking the shop to price it, "sent" once they have. */
      mode: config.checkout === 'request' ? 'request' : 'price',
      /** The part's request form while it is open. See pricePanel. */
      asking: null,
      /** The part's small picture, with the model and colour it was drawn from. */
      pictured: null,
    };
    fitChoicesToMachine(part);
    return part;
  }

  /** Where a part has got to, for the list of parts and the price panel. See order.js. */
  function stateOf(part) {
    if (!part.ready) {
      return { kind: 'reading' };
    }
    if (part.mode === 'sent') {
      return { kind: 'sent' };
    }
    if (!fits(part)) {
      return { kind: 'problem', message: t.tooBig };
    }
    if (tooSmall(part)) {
      return { kind: 'problem', message: format(t.tooSmall, machine(part).minSideMm) };
    }
    if (part.quote?.status === 'failed') {
      return { kind: 'problem', message: part.quote.error };
    }
    if (part.quote?.price) {
      return { kind: part.added ? 'added' : 'priced', price: part.quote.price };
    }
    // A shop that prices every job itself shows no price, so there is none to wait for once the file is with it.
    if (part.model !== null && config.checkout === 'request') {
      return { kind: 'unpriced' };
    }
    return { kind: 'pricing', text: part.model === null ? t.preparing : t.calculating, guess: part.guess };
  }

  /** A part's choices in a few words, for its row in the list. */
  function choicesOf(part) {
    return [
      config.machines.length > 1 && machine(part).name,
      material(part).name,
      part.colour,
      profiles(part).find((item) => item.id === part.profileId).name,
      strengths(part).find((item) => item.infill === part.infill).label,
    ].filter(Boolean).join(' · ');
  }

  /** A small picture of a part as it first appears, for the list, where every part is drawn the same way. */
  function listPicture(part) {
    const hex = colourHex(part);
    if (part.pictured?.geometry !== part.geometry || part.pictured.hex !== hex) {
      part.pictured = { geometry: part.geometry, hex, picture: studio(part.geometry, hex, PICTURE_BACKGROUND) };
    }
    return part.pictured.picture;
  }

  /** A small picture of a part for the shop: the part on show as the customer has turned it, any other as in the list. */
  function shopPicture(part) {
    return part === parts.selected() && viewer && !previewUnavailable ? pictureOf(viewer.snapshot(), PICTURE_BACKGROUND) : listPicture(part);
  }

  // Fixed page skeleton. Sections are refilled by the render functions below.
  // A canvas has no name of its own for a screen reader, so its holder says what the picture is.
  const canvasHolder = h('div', { class: 'tdpq-canvas', role: 'img', 'aria-label': t.previewLabel });
  const fileChip = h('span', { class: 'tdpq-chip tdpq-file' });
  const fitChip = h('span', { class: 'tdpq-chip' });
  const resetButton = h(
    'button',
    { type: 'button', class: 'tdpq-chip tdpq-chip-button', title: t.resetView, 'aria-label': t.resetView, onClick: () => viewer?.resetView() },
    icon('reset'),
  );
  const rotateHint = h('span', { class: 'tdpq-chip tdpq-hint-chip' }, t.rotateHint);
  const statsGrid = h('dl', { class: 'tdpq-stats' });
  const modelNotes = h('div', { class: 'tdpq-model-notes' });
  const options = h('div', { class: 'tdpq-options' });
  /** The frame the form stands in: the drop zone, the list of parts and the price panel. See partsForm. */
  const quote = partsForm(root, {
    t,
    config,
    api,
    title: t.dropTitle,
    preview: [
      h(
        'div',
        { class: 'tdpq-preview' },
        canvasHolder,
        h('div', { class: 'tdpq-overlay tdpq-overlay-top' }, fileChip, resetButton),
        h('div', { class: 'tdpq-overlay tdpq-overlay-bottom' }, fitChip, rotateHint),
      ),
      config.show.figures.length > 0 && statsGrid,
      modelNotes,
    ],
    options,
    form: {
      newPart,
      load,
      show,
      render(part) {
        renderPreview(part);
        renderOptions(part);
      },
      forget,
      share(from, to) {
        Object.assign(to, Object.fromEntries(SHARED_CHOICES.map((choice) => [choice, from[choice]])));
        if (to.ready) {
          requestQuote(to);
        }
      },
      stateOf,
      choicesOf,
      cautionOf,
      pictureOf: listPicture,
      kind: 'print',
      keyOf: (part) => JSON.stringify(selection(part)),
      describe: (part) => ({ ...selection(part), thumbnail: shopPicture(part) }),
      add: api.addToCart,
      refuse: (part, why) => { part.quote = { status: 'failed', error: why }; },
      pricedLines: (part) => [
        minimumNote(part.quote.price),
        config.show.breakdown && priceBreakdown({ t, price: part.quote.price, machineLabel: t.machineTime, kept: breakdownKept }),
        orderFeeNote({ t, orderFee: machine(part).orderFee }),
      ],
      problemLines: () => null,
      // Offered wherever the shop takes requests for prints, and most useful when a part cannot be priced on the spot.
      takesRequests: config.checkout !== 'instant',
      requestsOnly: config.checkout === 'request',
    },
  });
  const parts = quote.parts;

  /**
   * Runs something against the 3D preview. The preview is a nicety: if the browser cannot draw it
   * (no WebGL, a lost graphics context), say so in its place and carry on quoting without it.
   */
  function withPreview(action) {
    if (previewUnavailable) {
      return;
    }
    try {
      viewer ??= createPreview(canvasHolder, { autoRotate: config.show.autoRotate });
      action(viewer);
    } catch (error) {
      console.error('CAD Quote: the 3D preview could not be shown.', error);
      previewUnavailable = true;
      resetButton.hidden = true;
      fill(canvasHolder, h('p', { class: 'tdpq-nopreview' }, icon('cube'), t.noPreview));
    }
  }

  /**
   * Reads a file into a part and sends it to the shop. A part that already has a model keeps it until the new
   * file has been read, and for good if that file cannot be.
   */
  async function load(part, file) {
    let geometry;
    try {
      geometry = await loadGeometry(file);
    } catch {
      if (parts.has(part)) {
        quote.turnAway(part, t.unreadable);
      }
      return;
    }
    if (parts.has(part)) {
      Object.assign(part, { source: { file, geometry }, units: 'mm', unitsSettled: false });
      await showModel(part, file, geometry);
    }
  }

  /**
   * Takes the selected part's model as drawn in millimetres or in inches. A model file does not say which, and one
   * drawn in inches read as millimetres is 25 times too small each way. In inches the model is sent on to
   * the shop at its true size, as a new file, since the shop's slicer reads every file as millimetres.
   */
  function setUnits(units) {
    const part = parts.selected();
    quote.showProblem('');
    if (units === 'mm') {
      part.units = units;
      return showModel(part, part.source.file, part.source.geometry);
    }
    const geometry = part.source.geometry.clone().scale(MM_PER_INCH, MM_PER_INCH, MM_PER_INCH);
    const file = new File([binaryStl(geometry)], `${part.source.file.name.replace(/\.[^.]+$/, '')}.stl`, { type: 'model/stl' });
    if (file.size > config.maxUploadBytes) {
      return quote.showProblem(format(t.tooLarge, megabytes));
    }
    part.units = units;
    return showModel(part, file, geometry);
  }

  /**
   * Opens the form on the part of a saved quote. The file comes back from the shop, where it already is, so
   * nothing is uploaded again, and the choices are the saved ones wherever the shop still offers them.
   */
  async function restore({ token, upload, choice, quantity }) {
    quote.wait(t.savedOpening);
    let file;
    let geometry;
    try {
      file = await api.savedFile(token, 0, upload.name);
      geometry = await loadGeometry(file);
    } catch {
      quote.giveUp(t.savedNoFile);
      return;
    }
    const offered = (items, id) => items.some((item) => item.id === id);
    const part = newPart(upload.name, null);
    Object.assign(part, {
      source: { file, geometry },
      // The file the shop holds is already in millimetres, whatever it was drawn in, so it is not asked about again.
      unitsSettled: true,
      machineId: offered(config.machines, choice.machine) ? choice.machine : part.machineId,
      materialId: choice.material,
      colour: choice.colour,
      profileId: choice.profile,
      infill: choice.infill,
      turnaround: offered(config.turnarounds, choice.turnaround) ? choice.turnaround : part.turnaround,
      quantity,
    });
    fitChoicesToMachine(part);
    if (!material(part).colours.some((colour) => colour.name === part.colour && colour.inStock)) {
      part.colour = firstInStock(material(part));
    }
    quote.add([part]);
    showModel(part, file, geometry, upload.model);
  }

  /** Gives a part a model, measures it and sends it to the shop for a price. `known` is its token when the shop already has the file. */
  async function showModel(part, file, geometry, known = null) {
    clearTimeout(part.timer);
    part.run += 1;
    Object.assign(part, { fileName: file.name, geometry, model: null, stats: measure(geometry), gaps: openEdges(geometry) > 0, quote: null, estimate: null, guess: null, added: null, rotation: null, laid: null });
    quote.arrived(part);

    // What comes back is for this model: by then the part may have been given another, or taken out of the quote.
    const current = () => parts.has(part) && part.geometry === geometry;
    try {
      const model = known ?? (await api.uploadModel(file)).model;
      if (current()) {
        part.model = model;
        requestQuote(part, { delay: 0, settled: true });
      }
    } catch (error) {
      if (current()) {
        showFailure(part, error);
      }
    }
  }

  /** Puts a part in the preview. */
  function show(part) {
    withPreview((preview) => {
      preview.setBed(config.show.bed ? machine(part).sizeMm : null, machine(part).round);
      preview.setGeometry(part.laid ?? part.geometry);
      preview.setColour(colourHex(part));
    });
  }

  /**
   * Shows a part the way up the slicer printed it, which may not be the way it was drawn: a part that would need
   * a lot of support standing up is quoted lying down. Null puts it back as drawn.
   */
  function layAsSliced(part, rotation) {
    if (JSON.stringify(rotation) === JSON.stringify(part.rotation)) {
      return;
    }
    part.rotation = rotation;
    part.laid = rotation === null ? null : turned(part.geometry, rotation);
    if (part === parts.selected()) {
      show(part);
    }
  }

  /** Drops whatever is still on its way from the shop for a part that is leaving the quote. */
  function forget(part) {
    clearTimeout(part.timer);
    part.run += 1;
  }

  function showFailure(part, error) {
    part.quote = { status: 'failed', error: error instanceof ApiError ? error.message : t.networkError };
    quote.changed(part);
  }

  /** What the browser measured of a part's model, which the shop works a rough price out from while the slicer runs. */
  const shape = (part) => ({ volumeMm3: part.stats.volumeCm3 * 1000, areaMm2: part.stats.areaMm2, sizeMm: part.stats.sizeMm });

  /**
   * Asks the shop for a part's price, and keeps asking while the slicer is still working.
   *
   * The first answer comes from what the shop already has: the real price if this combination was sliced
   * before, and otherwise a guess to show in the meantime. Slicing is only asked for once the options have
   * been left alone for SETTLE_MS, or straight after that first answer when `settled` says there is nothing to wait for.
   * `keepEstimate` leaves the weight and print time on screen, for changes that cannot affect them.
   */
  function requestQuote(part, { delay = DEBOUNCE_MS, keepEstimate = false, settled = false } = {}) {
    clearTimeout(part.timer);
    const run = (part.run += 1);
    part.quote = null;
    part.guess = null;
    part.added = null;
    if (!keepEstimate) {
      part.estimate = null;
    }
    quote.changed(part);
    if (part.model === null || !fits(part)) {
      return;
    }

    const ask = async (hold) => {
      try {
        const answer = await api.quote({ ...selection(part), shape: shape(part), hold });
        if (run !== part.run) {
          return;
        }
        if (answer.status === 'pending') {
          if (answer.guess && part.guess === null) {
            part.guess = answer.guess;
            quote.changed(part);
          }
          // The held answer never waits on the slicer, so a guess is on screen before the file has even been handed over.
          part.timer = setTimeout(() => ask(false), !hold ? POLL_MS : settled ? 0 : SETTLE_MS);
          return;
        }
        part.guess = null;
        part.quote = answer;
        part.estimate = answer.estimate;
        if (answer.status === 'ready') {
          layAsSliced(part, answer.rotation ?? null);
        }
        // The ready-by dates are the same for every part, so a part that is not on show can bring fresh ones for the one that is.
        if (turnarounds.take(answer) && part !== parts.selected() && parts.selected() !== null) {
          renderOptions(parts.selected());
        }
        quote.changed(part);
      } catch (error) {
        if (run === part.run) {
          showFailure(part, error);
        }
      }
    };
    part.timer = setTimeout(() => ask(true), delay);
  }

  function chooseMachine(id) {
    const part = parts.selected();
    part.machineId = id;
    fitChoicesToMachine(part);
    withPreview((preview) => {
      preview.setBed(config.show.bed ? machine(part).sizeMm : null, machine(part).round);
      preview.setColour(colourHex(part));
    });
    requestQuote(part);
  }

  function chooseMaterial(id) {
    const part = parts.selected();
    part.materialId = id;
    part.colour = firstInStock(material(part));
    withPreview((preview) => preview.setColour(colourHex(part)));
    requestQuote(part);
  }

  /** Colour changes how the part looks, never what it costs, so no new price is needed. */
  function chooseColour(name) {
    const part = parts.selected();
    part.colour = name;
    // The part can go in the cart again in this colour.
    part.added = null;
    withPreview((preview) => preview.setColour(colourHex(part)));
    renderOptions(part);
    quote.draw();
  }

  function chooseOption(changes) {
    requestQuote(Object.assign(parts.selected(), changes));
  }

  function setQuantity(quantity) {
    const part = parts.selected();
    if (quantity !== part.quantity) {
      part.quantity = quantity;
      requestQuote(part, { keepEstimate: true });
    }
  }

  /** How soon the part is ready changes its price and nothing about the print, so the weight and print time stay on screen. */
  function chooseTurnaround(id) {
    const part = parts.selected();
    part.turnaround = id;
    requestQuote(part, { keepEstimate: true });
  }

  function duration(seconds) {
    const minutes = Math.max(1, Math.round(seconds / 60));
    return minutes < 60 ? format(t.minutes, minutes) : format(t.hours, Math.floor(minutes / 60), minutes % 60);
  }

  function renderPreview(part) {
    // The size the part prints at, once the slicer has said which way up that is.
    const [x, y, z] = (part.laid ? sizeOf(part.laid) : part.stats.sizeMm).map((side) => number.format(side));
    const pending = () => h('span', { class: 'tdpq-skeleton', 'aria-label': t.calculating });
    // The slicer's figures once it has them, and the shop's guess, said to be one, until then.
    const known = part.estimate ?? part.guess?.estimate;
    const about = (value) => (part.estimate ? value : roughly(t, value));
    const stat = (figure, label, value) => h('div', { class: `tdpq-stat tdpq-stat-${figure}` }, h('dt', {}, label), h('dd', {}, value));
    /** Each figure the shop shows, built only when it is shown: the weight and print time are not even sent otherwise. */
    const figures = {
      size: () => stat('size', t.size, `${x} × ${y} × ${z} mm`),
      volume: () => stat('volume', t.volume, `${number.format(part.stats.volumeCm3)} cm³`),
      weight: () => stat('weight', t.weight, known ? about(`${number.format(part.estimate ? known.grams : Math.round(known.grams))} g`) : pending()),
      printTime: () => stat('printTime', t.printTime, known ? about(duration(known.printTimeSeconds)) : pending()),
    };

    fileChip.textContent = part.fileName;
    fileChip.title = part.fileName;
    const makeable = fits(part) && !tooSmall(part);
    fitChip.className = `tdpq-chip ${makeable ? 'tdpq-chip-ok' : 'tdpq-chip-bad'}`;
    fill(fitChip, icon(makeable ? 'check' : 'alert'), makeable ? t.fits : fits(part) ? t.tooSmallShort : t.tooBig);
    fill(statsGrid, config.show.figures.map((figure) => figures[figure]()));
    renderModelNotes(part, `${x} × ${y} × ${z} mm`);
  }

  /** Whether a model is so small it was more likely drawn in inches: a part a few millimetres across seldom is a real part. */
  const isTiny = (part) => part.units !== 'in' && !part.unitsSettled && Math.max(...part.stats.sizeMm) < TINY_MM;

  /** What the customer should check about a part, in a few words for its row in the list. */
  function cautionOf(part) {
    if (part.stats && isTiny(part)) {
      return t.partTiny;
    }
    return part.gaps ? t.partGaps : '';
  }

  /** Under the model: the size it was read at with the way to say it was drawn in inches, and a warning if its surface has gaps. */
  function renderModelNotes(part, size) {
    const inInches = part.units === 'in';
    const tiny = isTiny(part);
    fill(
      modelNotes,
      h(
        'p',
        { class: `tdpq-units${tiny ? ' tdpq-units-check' : ''}` },
        h('span', {}, format(inInches ? t.unitsInches : tiny ? t.unitsTiny : t.unitsMm, size)),
        !part.unitsSettled && h('button', { type: 'button', class: 'tdpq-link', onClick: () => setUnits(inInches ? 'mm' : 'in') }, inInches ? t.unitsToMm : t.unitsToInches),
      ),
      part.gaps && h('p', { class: 'tdpq-units tdpq-units-check' }, icon('alert'), h('span', {}, t.modelGaps)),
      part.laid && h('p', { class: 'tdpq-units' }, h('span', {}, t.laidFlat)),
    );
  }

  function renderOptions(part) {
    const section = (label, ...children) => h('section', { class: 'tdpq-section' }, h('h3', { class: 'tdpq-label' }, label), ...children);
    const tile = (title, detail, selected, onClick) =>
      h(
        'button',
        { type: 'button', class: 'tdpq-tile', 'aria-pressed': String(selected), onClick },
        h('span', { class: 'tdpq-tile-title' }, title),
        detail && h('span', { class: 'tdpq-tile-detail' }, detail),
      );
    fill(
      options,
      machineChoice({ t, machines: config.machines, selectedId: part.machineId, onChoose: chooseMachine }),
      section(
        t.material,
        h('div', { class: 'tdpq-tiles' }, materials(part).map((item) =>
          tile(item.name, '', item.id === part.materialId, () => chooseMaterial(item.id)))),
        material(part).description && h('p', { class: 'tdpq-hint' }, material(part).description),
      ),
      section(
        h('span', {}, t.colour, h('span', { class: 'tdpq-label-value' }, part.colour)),
        h('div', { class: 'tdpq-swatches' }, material(part).colours.map((colour) => {
          const label = colour.inStock ? colour.name : `${colour.name} (${t.outOfStock})`;
          return h('button', {
            type: 'button',
            class: 'tdpq-swatch',
            style: `--swatch:${colour.hex}`,
            title: label,
            'aria-label': label,
            'aria-pressed': String(colour.name === part.colour),
            disabled: !colour.inStock,
            onClick: () => chooseColour(colour.name),
          });
        })),
      ),
      section(t.quality, h('div', { class: 'tdpq-tiles tdpq-tiles-even' }, profiles(part).map((item) =>
        tile(item.name, item.detail, item.id === part.profileId, () => chooseOption({ profileId: item.id }))))),
      section(t.strength, h('div', { class: 'tdpq-tiles tdpq-tiles-even' }, strengths(part).map((item) =>
        tile(item.label, `${item.infill}%`, item.infill === part.infill, () => chooseOption({ infill: item.infill }))))),
      section(t.quantity, quantityField({ t, quantity: part.quantity, discounts: machine(part).discounts, onChange: setQuantity })),
      turnaroundChoice({ t, turnarounds: turnarounds.all(), selectedId: part.turnaround, onChoose: chooseTurnaround }),
    );
  }

  if (config.restore) {
    restore(config.restore);
  }
}
