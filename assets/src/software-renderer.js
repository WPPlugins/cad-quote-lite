/**
 * A small 3D renderer that runs entirely on the processor, for browsers with no graphics acceleration.
 * It draws triangles and lines into a block of pixels and keeps the depth of each pixel,
 * so nearer surfaces always hide farther ones whatever order they are drawn in.
 */

/** Anything closer to the camera than this is not drawn. */
const NEAR = 0.1;
const VERTICAL_FIELD_OF_VIEW = (32 * Math.PI) / 180;

/** The picture being drawn: one colour and one depth per pixel. */
export class Frame {
  constructor(width, height) {
    this.width = width;
    this.height = height;
    /** Packed as 0xAABBGGRR, which is RGBA byte order on every platform browsers run on. */
    this.pixels = new Uint32Array(width * height);
    /** One over the distance from the camera, so zero means nothing has been drawn there. */
    this.depth = new Float32Array(width * height);
  }

  clear() {
    this.pixels.fill(0);
    this.depth.fill(0);
  }
}

/**
 * A camera circling a target point, with Z as up.
 * `turn` is the angle around the target and `tilt` the angle above the ground, both in radians.
 */
export function orbitCamera({ target, turn, tilt, distance }) {
  const toCamera = [Math.cos(tilt) * Math.sin(turn), -Math.cos(tilt) * Math.cos(turn), Math.sin(tilt)];
  return {
    eye: target.map((value, axis) => value + toCamera[axis] * distance),
    right: [Math.cos(turn), Math.sin(turn), 0],
    up: [-Math.sin(tilt) * Math.sin(turn), Math.sin(tilt) * Math.cos(turn), Math.cos(tilt)],
    forward: toCamera.map((value) => -value),
  };
}

/** Packs red, green and blue (0 to 255) into one opaque pixel. */
export function pixel(red, green, blue) {
  return (0xff000000 | (blue << 16) | (green << 8) | red) >>> 0;
}

/**
 * Fills triangles. `positions` holds nine numbers per triangle and `colours` one packed pixel per triangle.
 * `offset` moves the whole mesh. Triangles facing away from the camera are skipped.
 */
export function fillTriangles(frame, camera, positions, colours, offset = [0, 0, 0]) {
  const { width, height, pixels, depth } = frame;
  const { right, up, forward } = camera;
  const focal = height / 2 / Math.tan(VERTICAL_FIELD_OF_VIEW / 2);
  const centreX = width / 2;
  const centreY = height / 2;
  const shiftX = offset[0] - camera.eye[0];
  const shiftY = offset[1] - camera.eye[1];
  const shiftZ = offset[2] - camera.eye[2];

  for (let triangle = 0, i = 0; i < positions.length; triangle += 1, i += 9) {
    // Corners relative to the camera.
    const ax = positions[i] + shiftX;
    const ay = positions[i + 1] + shiftY;
    const az = positions[i + 2] + shiftZ;
    const bx = positions[i + 3] + shiftX;
    const by = positions[i + 4] + shiftY;
    const bz = positions[i + 5] + shiftZ;
    const cx = positions[i + 6] + shiftX;
    const cy = positions[i + 7] + shiftY;
    const cz = positions[i + 8] + shiftZ;

    const nx = (by - ay) * (cz - az) - (bz - az) * (cy - ay);
    const ny = (bz - az) * (cx - ax) - (bx - ax) * (cz - az);
    const nz = (bx - ax) * (cy - ay) - (by - ay) * (cx - ax);
    if (nx * ax + ny * ay + nz * az >= 0) {
      continue;
    }

    const za = ax * forward[0] + ay * forward[1] + az * forward[2];
    const zb = bx * forward[0] + by * forward[1] + bz * forward[2];
    const zc = cx * forward[0] + cy * forward[1] + cz * forward[2];
    if (za < NEAR || zb < NEAR || zc < NEAR) {
      continue;
    }
    const inverseA = 1 / za;
    const inverseB = 1 / zb;
    const inverseC = 1 / zc;
    const x0 = centreX + focal * (ax * right[0] + ay * right[1] + az * right[2]) * inverseA;
    const y0 = centreY - focal * (ax * up[0] + ay * up[1] + az * up[2]) * inverseA;
    const x1 = centreX + focal * (bx * right[0] + by * right[1] + bz * right[2]) * inverseB;
    const y1 = centreY - focal * (bx * up[0] + by * up[1] + bz * up[2]) * inverseB;
    const x2 = centreX + focal * (cx * right[0] + cy * right[1] + cz * right[2]) * inverseC;
    const y2 = centreY - focal * (cx * up[0] + cy * up[1] + cz * up[2]) * inverseC;

    const area = (x1 - x0) * (y2 - y0) - (y1 - y0) * (x2 - x0);
    if (area === 0) {
      continue;
    }
    const left = Math.max(0, Math.floor(Math.min(x0, x1, x2)));
    const rightEdge = Math.min(width - 1, Math.ceil(Math.max(x0, x1, x2)));
    const top = Math.max(0, Math.floor(Math.min(y0, y1, y2)));
    const bottom = Math.min(height - 1, Math.ceil(Math.max(y0, y1, y2)));

    // Each weight says how far a pixel is towards one corner; all three are positive inside the triangle.
    const scale = 1 / area;
    const stepA = (y1 - y2) * scale;
    const stepB = (y2 - y0) * scale;
    const stepC = (y0 - y1) * scale;
    const stepDepth = stepA * inverseA + stepB * inverseB + stepC * inverseC;
    const colour = colours[triangle];
    for (let y = top; y <= bottom; y += 1) {
      const px = left + 0.5;
      const py = y + 0.5;
      let weightA = ((x1 - px) * (y2 - py) - (y1 - py) * (x2 - px)) * scale;
      let weightB = ((x2 - px) * (y0 - py) - (y2 - py) * (x0 - px)) * scale;
      let weightC = 1 - weightA - weightB;
      let inverseDepth = weightA * inverseA + weightB * inverseB + weightC * inverseC;
      for (let at = y * width + left, end = y * width + rightEdge; at <= end; at += 1) {
        if (weightA >= 0 && weightB >= 0 && weightC >= 0 && inverseDepth > depth[at]) {
          depth[at] = inverseDepth;
          pixels[at] = colour;
        }
        weightA += stepA;
        weightB += stepB;
        weightC += stepC;
        inverseDepth += stepDepth;
      }
    }
  }
}

/**
 * Draws straight lines, hidden wherever a surface is in front of them.
 * `points` holds six numbers per line (its two ends), `rgb` is the colour (0 to 255 each)
 * and `opacity` how strongly it covers what is behind. Lines sitting on a surface stay visible.
 */
export function strokeLines(frame, camera, points, rgb, opacity, { thickness = 1, offset = [0, 0, 0] } = {}) {
  const { width, height } = frame;
  const { right, up, forward } = camera;
  const focal = height / 2 / Math.tan(VERTICAL_FIELD_OF_VIEW / 2);
  const shift = offset.map((value, axis) => value - camera.eye[axis]);
  const inView = (point) => [
    point[0] * right[0] + point[1] * right[1] + point[2] * right[2],
    point[0] * up[0] + point[1] * up[1] + point[2] * up[2],
    point[0] * forward[0] + point[1] * forward[1] + point[2] * forward[2],
  ];
  const onScreen = ([x, y, z]) => [width / 2 + (focal * x) / z, height / 2 - (focal * y) / z, 1 / z];

  for (let i = 0; i < points.length; i += 6) {
    let from = inView([points[i] + shift[0], points[i + 1] + shift[1], points[i + 2] + shift[2]]);
    let to = inView([points[i + 3] + shift[0], points[i + 4] + shift[1], points[i + 5] + shift[2]]);
    if (from[2] < NEAR && to[2] < NEAR) {
      continue;
    }
    // A line that passes behind the camera is cut off where it would leave the view.
    if (from[2] < NEAR) {
      from = cutAtNear(from, to);
    } else if (to[2] < NEAR) {
      to = cutAtNear(to, from);
    }
    drawLine(frame, onScreen(from), onScreen(to), rgb, opacity, thickness);
  }
}

function cutAtNear(behind, ahead) {
  const along = (NEAR - behind[2]) / (ahead[2] - behind[2]);
  return behind.map((value, axis) => value + (ahead[axis] - value) * along);
}

/** How much nearer a line is treated than it is, so it is not swallowed by the surface it lies on. */
const LINE_DEPTH_BIAS = 1.003;

function drawLine(frame, [x0, y0, d0], [x1, y1, d1], rgb, opacity, thickness) {
  const { width, height, depth } = frame;
  const steep = Math.abs(y1 - y0) > Math.abs(x1 - x0);
  const length = Math.max(Math.abs(x1 - x0), Math.abs(y1 - y0));
  // Only the part of the line inside the picture is walked, however far its ends lie outside.
  const [first, last] = clipSteps(steep ? y0 : x0, steep ? y1 : x1, steep ? height : width, length);
  for (let step = first; step <= last; step += 1) {
    const along = length === 0 ? 0 : step / length;
    const x = x0 + (x1 - x0) * along;
    const y = y0 + (y1 - y0) * along;
    const inverseDepth = (d0 + (d1 - d0) * along) * LINE_DEPTH_BIAS;
    for (let extra = 0; extra < thickness; extra += 1) {
      const column = Math.floor(steep ? x + extra : x);
      const row = Math.floor(steep ? y : y + extra);
      if (column < 0 || column >= width || row < 0 || row >= height) {
        continue;
      }
      const at = row * width + column;
      if (inverseDepth >= depth[at]) {
        blend(frame.pixels, at, rgb, opacity);
      }
    }
  }
}

/** The range of whole steps along a line's longer direction that fall inside 0..limit. */
function clipSteps(start, end, limit, length) {
  if (length === 0) {
    return [0, 0];
  }
  const perStep = (end - start) / length;
  const a = (0 - start) / perStep;
  const b = (limit - start) / perStep;
  return [Math.max(0, Math.ceil(Math.min(a, b))), Math.min(Math.floor(length), Math.floor(Math.max(a, b)))];
}

/** Lays a see-through colour over whatever the pixel already holds, which may itself be see-through. */
function blend(pixels, at, [red, green, blue], opacity) {
  const under = pixels[at];
  const underAlpha = (under >>> 24) / 255;
  const alpha = opacity + underAlpha * (1 - opacity);
  const mix = (over, below) => Math.round((over * opacity + below * underAlpha * (1 - opacity)) / alpha);
  pixels[at] =
    ((Math.round(alpha * 255) << 24) |
      (mix(blue, (under >>> 16) & 0xff) << 16) |
      (mix(green, (under >>> 8) & 0xff) << 8) |
      mix(red, under & 0xff)) >>>
    0;
}
