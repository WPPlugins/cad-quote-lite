import { fitsBed } from './geometry.js';

/** Millimetres in each unit a customer can say a drawing with no unit was drawn in. */
const MM_PER_UNIT = { mm: 1, in: 25.4 };
/** Widths this close, in millimetres, are the same width: sizes are shown to a tenth. */
const SAME_WIDTH_MM = 0.05;

/**
 * The sheet a job takes up before any resizing: the box around the layers that are worked, the same
 * rule the server charges material by. A page border that is left out takes no sheet.
 * While every layer is left out there is nothing to size, and the whole drawing is given.
 *
 * @param drawing The drawing as the server measured it; each layer has its `box` (left, top, right, bottom).
 * @param operations Layer name => what is done with it, such as "cut" or "ignore".
 * @returns {[number, number]} Width and height in millimetres.
 */
export function madeSize(drawing, operations) {
  const boxes = drawing.layers.filter((layer) => (operations[layer.name] ?? 'ignore') !== 'ignore').map((layer) => layer.box);
  if (boxes.length === 0) {
    return [drawing.widthMm, drawing.heightMm];
  }
  const side = (index, pick) => pick(...boxes.map((box) => box[index]));
  return [side(2, Math.max) - side(0, Math.min), side(3, Math.max) - side(1, Math.min)];
}

/**
 * The first of the shop's other machines that takes a part this size, or undefined when none does.
 * For a customer whose drawing is too big for the machine they are on, who cannot know that another is larger.
 *
 * @param machines  The machines the form offers, each with its `id` and its `sizeMm`.
 * @param chosenId  The machine the part does not fit.
 * @param sizeMm    The part's width and height.
 */
export function otherMachineThatFits(machines, chosenId, sizeMm) {
  return machines.find((machine) => machine.id !== chosenId && fitsBed([...sizeMm, 0], machine.sizeMm));
}

/**
 * How wide the whole drawing is when one of the file's own units is taken to be the given unit.
 * Only for a drawing whose size was a guess, which is what `assumedMmPerUnit` being set means.
 */
export function widthInUnit(drawing, unit) {
  return (drawing.widthMm / drawing.assumedMmPerUnit) * MM_PER_UNIT[unit];
}

/**
 * The unit a drawing with no unit is being read in ("mm" or "in"), or null when the customer has set a
 * width that matches neither.
 *
 * @param widthMm The width the customer wants the whole drawing made at, or null to make it as read.
 */
export function unitOf(drawing, widthMm) {
  const width = widthMm ?? drawing.widthMm;
  return Object.keys(MM_PER_UNIT).find((unit) => Math.abs(widthInUnit(drawing, unit) - width) <= SAME_WIDTH_MM) ?? null;
}
