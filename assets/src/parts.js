/**
 * The parts of one quote: each file a customer sends is a part, with choices and a price of its own, and one of
 * them is selected, which is the one the form's preview and options show. Both quote forms keep theirs here.
 *
 * A part is whatever its form makes it. All this needs of one is `ready`, which is true once there is something of
 * it to show: a part still being read cannot be selected.
 */

/**
 * The most parts one quote takes. Twenty covers a good-sized assembly while every part still fits a list that can be
 * read at a glance, and it keeps one quote well inside the uploads the shop's server allows a visitor in an hour.
 * A customer with more adds these to the cart and quotes the rest.
 */
export const MAX_PARTS = 20;

/** How many files are read and sent to the shop at once. The rest wait their turn, so twenty dropped together do not all go at the same moment. */
export const UPLOADS_AT_ONCE = 3;

export function createParts() {
  let list = [];
  let selected = null;
  /** The part to show as soon as it can be: the first of the files last added, until the customer picks one themselves. */
  let awaited = null;

  return {
    all: () => list,
    selected: () => selected,
    has: (part) => list.includes(part),
    /** How many more parts the quote can take. */
    room: () => MAX_PARTS - list.length,

    /** Adds the parts of files handed over together, after those already there. */
    add(added) {
      list = [...list, ...added];
      awaited = added[0] ?? awaited;
    },

    /** Selects the part the customer picked. */
    select(part) {
      selected = part;
      awaited = null;
    },

    /**
     * Notes that a part can now be shown, and selects it when nothing is, or when it is the one being waited for.
     *
     * @returns {boolean} Whether it became the selected part.
     */
    settle(part) {
      if (selected !== null && awaited !== part) {
        return false;
      }
      selected = part;
      // Another file may be read before the one being waited for, and is shown meanwhile.
      if (awaited === part) {
        awaited = null;
      }
      return true;
    },

    /** Takes a part out. When it was the selected one, the next that can be shown is selected, or else the one before. */
    remove(part) {
      const at = list.indexOf(part);
      list = list.filter((other) => other !== part);
      if (awaited === part) {
        awaited = null;
      }
      if (selected === part) {
        selected = list.slice(at).find((other) => other.ready) ?? list.slice(0, at).reverse().find((other) => other.ready) ?? null;
      }
    },

    clear() {
      list = [];
      selected = null;
      awaited = null;
    },
  };
}

/**
 * Sorts the files a customer hands over into those a quote takes and those it turns away, each with why:
 * "type" for a kind of file the service does not read, "size" for one over the shop's limit, and "room" for
 * one more than the quote has room left for.
 *
 * @param files Anything with a `name` and a `size`, as a browser's File has.
 * @param room  How many more parts the quote can take.
 */
export function sortFiles(files, { extensions, maxBytes, room }) {
  const taken = [];
  const refused = [];
  for (const file of files) {
    if (!extensions.includes(file.name.split('.').pop().toLowerCase())) {
      refused.push({ file, why: 'type' });
    } else if (file.size > maxBytes) {
      refused.push({ file, why: 'size' });
    } else if (taken.length >= room) {
      refused.push({ file, why: 'room' });
    } else {
      taken.push(file);
    }
  }
  return { taken, refused };
}
