/**
 * What the parts of a quote come to, and putting them in the cart.
 *
 * A form says where each part has got to as a state: `{ kind }`, where the kind is "reading" for a file still
 * being read, "pricing", "priced" (with its `price`), "added" once it is in the cart, "problem" (with a `message`)
 * for a part that cannot be made as chosen, "sent" for one the shop has been asked about, and "unpriced" for a
 * part of a shop that prices every job itself.
 */

/**
 * Adds up the states of every part of a quote.
 *
 * @returns {{ count: number, cents: number, waiting: boolean, added: number, leftOut: number }}
 *   `count` parts are priced and not yet in the cart, and come to `cents` together: what the main button adds.
 *   `waiting` is whether any part is still being read or priced, `added` how many are in the cart already, and
 *   `leftOut` how many cannot be made as chosen.
 */
export function tally(states) {
  const of = (kind) => states.filter((state) => state.kind === kind);
  return {
    count: of('priced').length,
    cents: of('priced').reduce((sum, state) => sum + state.price.totalCents, 0),
    waiting: states.some((state) => state.kind === 'reading' || state.kind === 'pricing'),
    added: of('added').length,
    leftOut: of('problem').length,
  };
}

/**
 * Puts parts in the cart one after another, each as a cart line of its own. One that is refused does not stop
 * the rest. Each is tried once, so the parts handed over must be the ones not yet in the cart.
 *
 * A customer can go on changing the quote while this runs. A part taken out before its turn is passed over, and
 * one changed while it was on its way to the cart is reported neither as added nor as refused: what went in is
 * no longer what the form shows, so the form goes on offering it.
 *
 * @param wanted    Says whether a part is still in the quote.
 * @param keyOf     Gives text that changes whenever a part's file or choices do.
 * @param add       Adds one part, and rejects when the shop refuses it.
 * @param onStep    Called before each part with how many have had their turn so far, for showing progress.
 * @param onAdded   Called with a part and what `add` answered for it.
 * @param onRefused Called with a part and the error `add` rejected with.
 */
export async function addEach(parts, { wanted, keyOf, add, onStep, onAdded, onRefused }) {
  for (const [done, part] of parts.entries()) {
    if (!wanted(part)) {
      continue;
    }
    onStep(done);
    const sent = keyOf(part);
    const unchanged = () => wanted(part) && keyOf(part) === sent;
    let answer;
    try {
      answer = await add(part);
    } catch (error) {
      if (unchanged()) {
        onRefused(part, error);
      }
      continue;
    }
    if (unchanged()) {
      onAdded(part, answer);
    }
  }
}
