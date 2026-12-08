import { EdgesGeometry } from 'three';
import { BED_CIRCLE_POINTS, EDGE_ANGLE_DEGREES, GRID_CELL_MM, MAX_TRIANGLES_FOR_EDGES } from './preview-style.js';
import { Frame, fillTriangles, orbitCamera, pixel, strokeLines } from './software-renderer.js';

/** The starting viewpoint, the same as the 3D viewer's: this direction from the part, at this many "reaches" away. */
const HOME_DIRECTION = [0.75, -1, 0.7];
const HOME_TURN = Math.atan2(HOME_DIRECTION[0], -HOME_DIRECTION[1]);
const HOME_TILT = Math.atan2(HOME_DIRECTION[2], Math.hypot(HOME_DIRECTION[0], HOME_DIRECTION[1]));
const MAX_TILT = 1.55;
const RADIANS_PER_PIXEL = 0.008;
const ZOOM_PER_WHEEL_UNIT = 0.01;
const FARTHEST_ZOOM = 4;
const AUTO_ROTATE_RADIANS_PER_SECOND = (2 * Math.PI) / 50;

/** Pixels drawn per page pixel. Two smooths the edges; one is used while moving if the part is slow to draw. */
const SHARP = 2;
const QUICK = 1;
const SLOW_DRAW_MS = 30;
/** How long after the last movement the sharp picture is drawn. */
const SETTLE_MS = 120;

const EDGE_OPACITY = 0.35;
const GRID_OPACITY = 0.1;
const BED_OUTLINE_OPACITY = 0.3;

/** Where the two lights are, as seen from the part. They stay put while the part is turned. */
const KEY_LIGHT = unit([1, -1.4, 2.2]);
const RIM_LIGHT = unit([-1.6, 1.2, 0.6]);

function unit(vector) {
  const length = Math.hypot(...vector);
  return vector.map((value) => value / length);
}

/** Reads any colour the browser understands as red, green and blue from 0 to 255. */
function rgbOf(cssColour) {
  const canvas = document.createElement('canvas');
  canvas.width = 1;
  canvas.height = 1;
  const context = canvas.getContext('2d');
  context.fillStyle = cssColour;
  context.fillRect(0, 0, 1, 1);
  return [...context.getImageData(0, 0, 1, 1).data.subarray(0, 3)];
}

/** How brightly each triangle is lit, from 0 to 255, given where its face points. */
function lightLevels(positions) {
  const levels = new Uint8Array(positions.length / 9);
  for (let triangle = 0, i = 0; i < positions.length; triangle += 1, i += 9) {
    const ux = positions[i + 3] - positions[i];
    const uy = positions[i + 4] - positions[i + 1];
    const uz = positions[i + 5] - positions[i + 2];
    const vx = positions[i + 6] - positions[i];
    const vy = positions[i + 7] - positions[i + 1];
    const vz = positions[i + 8] - positions[i + 2];
    const normal = [uy * vz - uz * vy, uz * vx - ux * vz, ux * vy - uy * vx];
    const length = Math.hypot(...normal) || 1;
    const facing = (light) => Math.max(0, (normal[0] * light[0] + normal[1] * light[1] + normal[2] * light[2]) / length);
    // Soft light from the sky, a strong light over the viewer's shoulder and a weaker one from behind.
    const lit = 0.3 + (0.12 * normal[2]) / length + 0.55 * facing(KEY_LIGHT) + 0.18 * facing(RIM_LIGHT);
    levels[triangle] = Math.round(255 * Math.min(1, lit));
  }
  return levels;
}

/** The pixel colour for each light level. The added sheen keeps faces apart on black and very dark colours. */
function shades([red, green, blue]) {
  const palette = new Uint32Array(256);
  for (let level = 0; level < 256; level += 1) {
    const lit = level / 255;
    const sheen = 0.04 + 0.16 * lit;
    const channel = (value) => Math.round(Math.min(255, value * lit + (255 - value) * sheen));
    palette[level] = pixel(channel(red), channel(green), channel(blue));
  }
  return palette;
}

/** The printer bed as lines on the ground: its outline, and a grid across it. */
function bedLines([x, y], round) {
  const outline = [];
  const grid = [];
  if (round) {
    // A round bed is drawn as its circle, with no grid, which would run outside it.
    const point = (n) => [(Math.cos((2 * Math.PI * n) / BED_CIRCLE_POINTS) * x) / 2, (Math.sin((2 * Math.PI * n) / BED_CIRCLE_POINTS) * x) / 2];
    for (let n = 0; n < BED_CIRCLE_POINTS; n += 1) {
      outline.push(...point(n), 0, ...point(n + 1), 0);
    }
    return { outline: new Float32Array(outline), grid: new Float32Array(grid) };
  }
  const corners = [[-x / 2, -y / 2], [x / 2, -y / 2], [x / 2, y / 2], [-x / 2, y / 2]];
  corners.forEach(([cx, cy], n) => {
    const [nx, ny] = corners[(n + 1) % 4];
    outline.push(cx, cy, 0, nx, ny, 0);
  });
  const cells = Math.round(Math.max(x, y) / GRID_CELL_MM);
  for (let line = 1; line < cells; line += 1) {
    const across = -x / 2 + (x * line) / cells;
    const along = -y / 2 + (y * line) / cells;
    grid.push(across, -y / 2, 0, across, y / 2, 0, -x / 2, along, 0, x / 2, along, 0);
  }
  return { outline: new Float32Array(outline), grid: new Float32Array(grid) };
}

/**
 * A rotatable preview of one part sitting on the printer bed, for browsers that cannot run the 3D viewer.
 * It is drawn on the processor, so it needs no graphics acceleration, and offers the same methods as the 3D viewer.
 */
export class SoftwarePreview {
  #canvas = document.createElement('canvas');
  #context;
  #container;
  #frame = new Frame(0, 0);
  #lineRgb;

  #positions = null;
  #levels = null;
  #colours = null;
  #palette = shades([136, 136, 136]);
  #edges = null;
  #edgeRgb = [0, 0, 0];
  #bed = null;

  /** Where the part is moved to so it sits centred on the bed, and what the camera circles. */
  #offset = [0, 0, 0];
  #target = [0, 0, 0];
  #home = { turn: HOME_TURN, tilt: HOME_TILT, distance: 1 };
  #closest = 1;
  #view = { ...this.#home };

  #pointers = new Map();
  #autoRotate;
  #lastTick = 0;
  #request = 0;
  #settle = 0;
  #sharpDrawMs = 0;

  constructor(container, { autoRotate = false } = {}) {
    this.#context = this.#canvas.getContext('2d');
    if (!this.#context) {
      throw new Error('This browser cannot draw to a canvas.');
    }
    this.#container = container;
    this.#autoRotate = autoRotate;
    this.#lineRgb = rgbOf(getComputedStyle(container).color);
    // Dragging turns the part, so the browser must not also treat it as a scroll.
    this.#canvas.style.touchAction = 'none';
    container.append(this.#canvas);
    this.#listen();
    new ResizeObserver(() => this.#draw(SHARP)).observe(container);
  }

  /** Shows a part, centred on the bed and resting on it, and frames the camera on it. */
  setGeometry(geometry) {
    this.#positions = geometry.getAttribute('position').array;
    this.#levels = lightLevels(this.#positions);
    this.#colours = new Uint32Array(this.#levels.length);
    this.#paint();
    this.#edges =
      this.#levels.length <= MAX_TRIANGLES_FOR_EDGES
        ? new EdgesGeometry(geometry, EDGE_ANGLE_DEGREES).getAttribute('position').array
        : null;

    geometry.computeBoundingBox();
    const { min, max } = geometry.boundingBox;
    const size = [max.x - min.x, max.y - min.y, max.z - min.z];
    this.#offset = [-(min.x + max.x) / 2, -(min.y + max.y) / 2, -min.z];
    this.#target = [0, 0, size[2] / 2];
    const reach = Math.max(...size) * 1.7 + 30;
    this.#home = { turn: HOME_TURN, tilt: HOME_TILT, distance: reach * Math.hypot(...HOME_DIRECTION) };
    // The camera always stays outside the part.
    this.#closest = (Math.hypot(...size) / 2) * 1.15 + 1;
    this.resetView();
    if (this.#autoRotate) {
      this.#lastTick = performance.now();
      this.#drawMoving();
    }
  }

  /** The part as it looks right now, as a canvas to copy a picture from. */
  snapshot() {
    return this.#canvas;
  }

  /** Returns the camera to the framing chosen when the part was loaded. */
  resetView() {
    this.#view = { ...this.#home };
    this.#draw(SHARP);
  }

  setColour(cssColour) {
    const rgb = rgbOf(cssColour);
    this.#palette = shades(rgb);
    // Outline dark parts in a light line and light parts in a dark one, so edges always show.
    const brightness = (0.299 * rgb[0] + 0.587 * rgb[1] + 0.114 * rgb[2]) / 255;
    this.#edgeRgb = brightness < 0.35 ? [255, 255, 255] : [0, 0, 0];
    this.#paint();
    this.#draw(SHARP);
  }

  /** Draws the printer bed as a grid with an outline, sized in millimetres. Pass null to hide it. */
  setBed(size, round = false) {
    this.#bed = size === null ? null : bedLines(size, round);
    this.#draw(SHARP);
  }

  #paint() {
    if (this.#colours !== null) {
      this.#levels.forEach((level, triangle) => {
        this.#colours[triangle] = this.#palette[level];
      });
    }
  }

  #listen() {
    const canvas = this.#canvas;
    canvas.addEventListener('pointerdown', (event) => {
      canvas.setPointerCapture(event.pointerId);
      this.#pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
      // Once someone takes hold of the model, stop turning it for them.
      this.#autoRotate = false;
    });
    canvas.addEventListener('pointermove', (event) => {
      const before = this.#pointers.get(event.pointerId);
      if (!before) {
        return;
      }
      const spreadBefore = this.#spread();
      this.#pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
      if (this.#pointers.size === 1) {
        this.#view.turn -= (event.clientX - before.x) * RADIANS_PER_PIXEL;
        const tilt = this.#view.tilt + (event.clientY - before.y) * RADIANS_PER_PIXEL;
        this.#view.tilt = Math.max(-MAX_TILT, Math.min(MAX_TILT, tilt));
      } else if (spreadBefore > 0) {
        this.#zoom(spreadBefore / this.#spread());
      }
      this.#drawMoving();
    });
    const release = (event) => {
      this.#pointers.delete(event.pointerId);
    };
    canvas.addEventListener('pointerup', release);
    canvas.addEventListener('pointercancel', release);
    // Plain scrolling over the preview scrolls the page. Zoom is pinch, or scroll with Ctrl held
    // (which is also what a trackpad pinch sends).
    canvas.addEventListener(
      'wheel',
      (event) => {
        if (!event.ctrlKey) {
          return;
        }
        event.preventDefault();
        this.#autoRotate = false;
        this.#zoom(Math.exp(event.deltaY * ZOOM_PER_WHEEL_UNIT));
        this.#drawMoving();
      },
      { passive: false },
    );
  }

  /** The distance between two fingers on the preview, or zero when there are not two. */
  #spread() {
    if (this.#pointers.size !== 2) {
      return 0;
    }
    const [a, b] = [...this.#pointers.values()];
    return Math.hypot(a.x - b.x, a.y - b.y);
  }

  #zoom(factor) {
    const distance = this.#view.distance * factor;
    this.#view.distance = Math.max(this.#closest, Math.min(this.#home.distance * FARTHEST_ZOOM, distance));
  }

  /**
   * Draws on the next frame while something is moving, then once more, sharply, when it stops.
   * Parts that are slow to draw are drawn at a lower resolution until then, so they keep up with the pointer.
   */
  #drawMoving() {
    clearTimeout(this.#settle);
    cancelAnimationFrame(this.#request);
    this.#request = requestAnimationFrame((now) => {
      if (this.#autoRotate) {
        this.#view.turn += ((now - this.#lastTick) / 1000) * AUTO_ROTATE_RADIANS_PER_SECOND;
        this.#lastTick = now;
      }
      this.#draw(this.#sharpDrawMs > SLOW_DRAW_MS ? QUICK : SHARP);
      if (this.#autoRotate) {
        this.#drawMoving();
      } else {
        this.#settle = setTimeout(() => this.#draw(SHARP), SETTLE_MS);
      }
    });
  }

  #draw(resolution) {
    const { clientWidth, clientHeight } = this.#container;
    if (clientWidth === 0 || clientHeight === 0 || this.#positions === null) {
      return;
    }
    const started = performance.now();
    const width = clientWidth * resolution;
    const height = clientHeight * resolution;
    if (this.#frame.width !== width || this.#frame.height !== height) {
      this.#frame = new Frame(width, height);
      this.#canvas.width = width;
      this.#canvas.height = height;
      this.#canvas.style.width = `${clientWidth}px`;
      this.#canvas.style.height = `${clientHeight}px`;
    }

    const frame = this.#frame;
    const camera = orbitCamera({ target: this.#target, ...this.#view });
    frame.clear();
    fillTriangles(frame, camera, this.#positions, this.#colours, this.#offset);
    if (this.#edges !== null) {
      strokeLines(frame, camera, this.#edges, this.#edgeRgb, EDGE_OPACITY, { thickness: resolution, offset: this.#offset });
    }
    if (this.#bed !== null) {
      strokeLines(frame, camera, this.#bed.grid, this.#lineRgb, GRID_OPACITY, { thickness: resolution });
      strokeLines(frame, camera, this.#bed.outline, this.#lineRgb, BED_OUTLINE_OPACITY, { thickness: resolution });
    }
    this.#context.putImageData(new ImageData(new Uint8ClampedArray(frame.pixels.buffer), width, height), 0, 0);

    if (resolution === SHARP) {
      this.#sharpDrawMs = performance.now() - started;
    }
  }
}
