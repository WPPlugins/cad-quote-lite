import { SoftwarePreview } from './software-preview.js';
import { Viewer } from './viewer.js';

/**
 * The 3D viewer where the browser can run it, otherwise the same preview drawn without graphics acceleration.
 * Both offer the same methods, so callers need not know which one they were given.
 */
export function createPreview(holder, options) {
  try {
    return new Viewer(holder, options);
  } catch (error) {
    console.warn('CAD Quote: this browser cannot run the 3D viewer, drawing the preview without graphics acceleration instead.', error);
    holder.replaceChildren();
    return new SoftwarePreview(holder, options);
  }
}
