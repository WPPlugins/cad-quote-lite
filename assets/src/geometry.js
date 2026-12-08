import { Matrix4, Vector3 } from 'three';

/**
 * Volume of a closed triangle mesh in cubic millimetres, from the sum of signed tetrahedra
 * between each triangle and the origin. Inside-out meshes give a negative sum, hence the abs.
 */
export function meshVolumeMm3(geometry) {
  const position = geometry.getAttribute('position');
  const index = geometry.getIndex();
  const triangles = (index ? index.count : position.count) / 3;
  const a = new Vector3();
  const b = new Vector3();
  const c = new Vector3();

  let sixVolumes = 0;
  for (let triangle = 0; triangle < triangles; triangle += 1) {
    const corner = (n) => (index ? index.getX(triangle * 3 + n) : triangle * 3 + n);
    a.fromBufferAttribute(position, corner(0));
    b.fromBufferAttribute(position, corner(1));
    c.fromBufferAttribute(position, corner(2));
    sixVolumes += a.dot(b.cross(c));
  }
  return Math.abs(sixVolumes) / 6;
}

/** Surface area of a triangle mesh in square millimetres. */
export function meshAreaMm2(geometry) {
  const position = geometry.getAttribute('position');
  const index = geometry.getIndex();
  const triangles = (index ? index.count : position.count) / 3;
  const a = new Vector3();
  const b = new Vector3();
  const c = new Vector3();

  let twiceArea = 0;
  for (let triangle = 0; triangle < triangles; triangle += 1) {
    const corner = (n) => (index ? index.getX(triangle * 3 + n) : triangle * 3 + n);
    a.fromBufferAttribute(position, corner(0));
    b.fromBufferAttribute(position, corner(1));
    c.fromBufferAttribute(position, corner(2));
    twiceArea += b.sub(a).cross(c.sub(a)).length();
  }
  return twiceArea / 2;
}

/** Size, volume, surface area and triangle count of a mesh, assuming its units are millimetres. */
export function measure(geometry) {
  geometry.computeBoundingBox();
  const size = geometry.boundingBox.getSize(new Vector3());
  const position = geometry.getAttribute('position');
  return {
    sizeMm: [size.x, size.y, size.z],
    volumeCm3: meshVolumeMm3(geometry) / 1000,
    areaMm2: meshAreaMm2(geometry),
    triangles: (geometry.getIndex()?.count ?? position.count) / 3,
  };
}

/**
 * A copy of a mesh turned by a rotation given as rows of a 3 x 3 matrix, as the slicer reports how it turned a part.
 * The mesh itself is left as it was.
 */
export function turned(geometry, rows) {
  const [[a, b, c], [d, e, f], [g, h, i]] = rows;
  return geometry.clone().applyMatrix4(new Matrix4().set(a, b, c, 0, d, e, f, 0, g, h, i, 0, 0, 0, 0, 1));
}

/** Width, depth and height of the box around a mesh, in its own units. */
export function sizeOf(geometry) {
  geometry.computeBoundingBox();
  const size = geometry.boundingBox.getSize(new Vector3());
  return [size.x, size.y, size.z];
}

/**
 * Whether a part fits a machine as uploaded, or turned a quarter turn on its bed.
 * A bed side of 0 means the machine has no limit that way.
 * On a round bed, whose first size is its diameter, the part's footprint must fit across the circle corner to corner.
 */
export function fitsBed([x, y, z], bed, round = false) {
  const [bedX, bedY, bedZ] = bed.map((side) => (side > 0 ? side : Infinity));
  const flat = round ? Math.hypot(x, y) <= bedX : (x <= bedX && y <= bedY) || (x <= bedY && y <= bedX);
  return flat && z <= bedZ;
}

/** Millimetres to an inch, for a model that was drawn in inches. Model files do not say which they are in. */
export const MM_PER_INCH = 25.4;

/** Above this many triangles the surface is not checked for gaps, because the check would hold up a phone. */
const MOST_TRIANGLES_CHECKED = 300000;

/**
 * How many edges of a mesh belong to one triangle only. A solid's every edge is shared by two, so any that
 * are not mean the surface has a gap, and the volume, weight and price worked out from it may be off.
 * Corners are matched to a ten-thousandth of a millimetre. Returns null for a mesh too large to check.
 */
export function openEdges(geometry) {
  const position = geometry.getAttribute('position');
  const index = geometry.getIndex();
  const corners = index ? index.count : position.count;
  if (corners / 3 > MOST_TRIANGLES_CHECKED) {
    return null;
  }
  const ids = new Map();
  const idOf = (corner) => {
    const n = index ? index.getX(corner) : corner;
    const key = `${Math.round(position.getX(n) * 1e4)},${Math.round(position.getY(n) * 1e4)},${Math.round(position.getZ(n) * 1e4)}`;
    let id = ids.get(key);
    if (id === undefined) {
      id = ids.size;
      ids.set(key, id);
    }
    return id;
  };
  const uses = new Map();
  for (let corner = 0; corner < corners; corner += 3) {
    const [a, b, c] = [idOf(corner), idOf(corner + 1), idOf(corner + 2)];
    for (const [from, to] of [[a, b], [b, c], [c, a]]) {
      // A triangle squashed to a line has an edge from a corner to itself, which bounds nothing.
      if (from !== to) {
        const edge = Math.min(from, to) * corners + Math.max(from, to);
        uses.set(edge, (uses.get(edge) ?? 0) + 1);
      }
    }
  }
  let open = 0;
  for (const count of uses.values()) {
    open += count === 1 ? 1 : 0;
  }
  return open;
}

/**
 * A mesh written out as a binary STL file, which every slicer reads. Used to send a model on at a
 * different size from the one it was uploaded at.
 */
export function binaryStl(geometry) {
  const position = geometry.getAttribute('position');
  const index = geometry.getIndex();
  const triangles = (index ? index.count : position.count) / 3;
  const view = new DataView(new ArrayBuffer(84 + triangles * 50));
  view.setUint32(80, triangles, true);
  const [a, b, c, normal] = [new Vector3(), new Vector3(), new Vector3(), new Vector3()];
  for (let triangle = 0; triangle < triangles; triangle += 1) {
    const corner = (n) => (index ? index.getX(triangle * 3 + n) : triangle * 3 + n);
    a.fromBufferAttribute(position, corner(0));
    b.fromBufferAttribute(position, corner(1));
    c.fromBufferAttribute(position, corner(2));
    normal.copy(b).sub(a).cross(c.clone().sub(a)).normalize();
    const at = 84 + triangle * 50;
    [normal, a, b, c].forEach((vector, n) => {
      view.setFloat32(at + n * 12, vector.x, true);
      view.setFloat32(at + n * 12 + 4, vector.y, true);
      view.setFloat32(at + n * 12 + 8, vector.z, true);
    });
  }
  return view.buffer;
}
