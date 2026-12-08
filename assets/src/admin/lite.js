import { startAdmin } from './app.js';
import { fullVersionNote } from './full-version.js';
import { printService } from './print.js';

// The free edition's admin screen: 3D printing, and one line on the General tab saying there is a full version.
startAdmin({ services: [printService], generalCards: [fullVersionNote] });
