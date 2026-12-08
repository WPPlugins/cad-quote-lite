/**
 * The turnarounds a quote form offers, each with the day it would be ready.
 *
 * They start as the page gave them. A page can come out of a cache built days ago, with that day's
 * ready-by dates on it, while a quote is always worked out now and brings the list again. So the
 * newest quote's list takes the place of the page's.
 *
 * @param fromPage The list the page was built with.
 */
export function turnaroundList(fromPage) {
  let list = fromPage;
  return {
    all: () => list,
    /**
     * Keeps the list a quote came with. A quote without one changes nothing.
     *
     * @returns {boolean} Whether anything a customer reads changed, so the tiles are only redrawn when it did.
     */
    take(quote) {
      const fresh = quote?.turnarounds;
      if (!Array.isArray(fresh) || JSON.stringify(fresh) === JSON.stringify(list)) {
        return false;
      }
      list = fresh;
      return true;
    },
  };
}
