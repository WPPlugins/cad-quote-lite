/** Raised with a message that is safe to show the customer. */
/** The kinds of picture a customer can send, by the ending of the file's name. */
const PICTURE_TYPES = { svg: 'image/svg+xml', png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg' };

export class ApiError extends Error {}

export async function post(url, init, networkMessage, nonce) {
  let response;
  try {
    const headers = { ...init.headers, ...(nonce ? { 'X-WP-Nonce': nonce } : {}) };
    response = await fetch(url, { method: 'POST', credentials: 'same-origin', ...init, headers });
  } catch {
    throw new ApiError(networkMessage);
  }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new ApiError(body.message || networkMessage);
  }
  return body;
}

export const json = (payload) => ({ body: JSON.stringify(payload), headers: { 'Content-Type': 'application/json' } });

/**
 * The plugin's endpoints. `networkMessage` is shown when the shop cannot be reached at all.
 * `nonce` is present for signed-in visitors and ties their requests to their account.
 */
export function createApi(baseUrl, networkMessage, nonce) {
  return {
    /** `service` says what the file is for, which decides the file types the shop accepts. */
    uploadModel(file, service = 'print') {
      const form = new FormData();
      form.set('model', file);
      form.set('service', service);
      return post(`${baseUrl}/models`, { body: form }, networkMessage, nonce);
    },
    /** Asks the shop to price something by hand. */
    sendRequest(request) {
      return post(`${baseUrl}/requests`, json(request), networkMessage, nonce);
    },
    quote(options) {
      return post(`${baseUrl}/quotes`, json(options), networkMessage, nonce);
    },
    addToCart(options) {
      return post(`${baseUrl}/cart`, json(options), networkMessage, nonce);
    },
    /** Emails the customer the price they are looking at, and holds it for them. `quote.kind` says which form the choices are from. */
    saveQuote(quote) {
      return post(`${baseUrl}/saved-quotes`, json(quote), networkMessage, nonce);
    },
    /** Puts a saved quote in the cart at the price it is held at. */
    addSavedToCart(token) {
      return post(`${baseUrl}/saved-quotes/${token}/cart`, json({}), networkMessage, nonce);
    },
    /** What a form needs to open on the work of a saved quote: what an upload would have answered, and the choices. */
    savedForm(token) {
      return post(`${baseUrl}/saved-quotes/${token}/form`, { method: 'GET' }, networkMessage, nonce);
    },
    /** One of the files a saved quote was priced from, back from the shop under the name it was uploaded with. */
    async savedFile(token, index, name) {
      const response = await fetch(`${baseUrl}/saved-quotes/${token}/files/${index}`, { credentials: 'same-origin' }).catch(() => null);
      if (!response?.ok) {
        throw new ApiError(networkMessage);
      }
      // The shop sends every stored file as plain bytes, so the kind is told from its name: a picture with no kind cannot be drawn.
      return new File([await response.blob()], name, { type: PICTURE_TYPES[name.split('.').pop().toLowerCase()] ?? '' });
    },
  };
}
