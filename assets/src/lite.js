import { mountPrint } from './app.js';
import { mountQuoteForms } from './mount.js';

// The free edition's quote form: 3D printing.
mountQuoteForms({ print: mountPrint });
