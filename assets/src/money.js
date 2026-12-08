/**
 * Writes an amount of money the way the shop's WooCommerce does, so that a total added up in the browser
 * reads the same as the prices the shop's server sent.
 *
 * @param cents  The amount in hundredths of the currency, as the server counts every price.
 * @param format How the shop writes money (see PricePresenter::format): its `symbol`, the `pattern` that places
 *               the symbol (%1$s) and the number (%2$s), how many `decimals`, and the two separators.
 */
export function money(cents, { symbol, pattern, decimals, decimalSeparator, thousandSeparator }) {
  // In whole steps of the smallest amount shown, so nothing is lost to the way fractions are stored.
  const steps = String(decimals >= 2 ? cents * 10 ** (decimals - 2) : Math.round(cents / 10 ** (2 - decimals))).padStart(decimals + 1, '0');
  const whole = steps.slice(0, steps.length - decimals).replace(/\B(?=(\d{3})+$)/g, thousandSeparator);
  const number = decimals > 0 ? `${whole}${decimalSeparator}${steps.slice(-decimals)}` : whole;
  return pattern.replace('%1$s', symbol).replace('%2$s', number);
}
