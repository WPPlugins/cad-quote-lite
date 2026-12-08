/**
 * Creates an element. Props starting with "on" become event listeners, `class` and `style` are set as
 * attributes, other props are assigned directly, and false or null props and children are skipped.
 */
export function h(tag, props = {}, ...children) {
  const element = document.createElement(tag);
  for (const [name, value] of Object.entries(props)) {
    if (value === false || value === null || value === undefined) {
      continue;
    }
    if (name.startsWith('on')) {
      element.addEventListener(name.slice(2).toLowerCase(), value);
    } else if (name === 'class' || name === 'style' || name.startsWith('aria-') || name === 'role') {
      element.setAttribute(name, value);
    } else {
      element[name] = value;
    }
  }
  fill(element, ...children);
  return element;
}

/** Replaces an element's children, skipping false, null and undefined so conditional children can be written inline. */
export function fill(element, ...children) {
  element.replaceChildren(...children.flat().filter((child) => child !== false && child !== null && child !== undefined));
}

/**
 * Makes an element's children the ones given, like `fill`, but leaves where it is any that is already among them.
 * For a panel that is drawn again while a customer may be typing in part of it: a child that is kept keeps the
 * cursor and whatever was typed.
 */
export function keep(element, ...children) {
  const wanted = children.flat(Infinity).filter((child) => child !== false && child !== null && child !== undefined);
  for (const child of [...element.childNodes]) {
    if (!wanted.includes(child)) {
      child.remove();
    }
  }
  wanted.forEach((child, index) => {
    if (element.childNodes[index] !== child) {
      element.insertBefore(child instanceof Node ? child : document.createTextNode(child), element.childNodes[index] ?? null);
    }
  });
}

/** Fills a translated template: %s and %1$s style placeholders take the values in order, %% is a percent sign. */
export function format(template, ...values) {
  let next = 0;
  return template.replace(/%(?:(\d+)\$)?s|%%/g, (match, position) => {
    if (match === '%%') {
      return '%';
    }
    return String(values[position ? Number(position) - 1 : next++]);
  });
}
