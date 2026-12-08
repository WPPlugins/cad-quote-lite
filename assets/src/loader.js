import { STLLoader } from 'three/addons/loaders/STLLoader.js';
import { OBJLoader } from 'three/addons/loaders/OBJLoader.js';
import { ThreeMFLoader } from 'three/addons/loaders/3MFLoader.js';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

/** Flattens every mesh in an object tree into one geometry, keeping each mesh's placement. */
function mergeMeshes(root) {
  root.updateMatrixWorld(true);
  const parts = [];
  root.traverse((node) => {
    if (node.isMesh) {
      const part = node.geometry.index ? node.geometry.toNonIndexed() : node.geometry.clone();
      for (const name of Object.keys(part.attributes)) {
        if (name !== 'position') {
          part.deleteAttribute(name);
        }
      }
      parts.push(part.applyMatrix4(node.matrixWorld));
    }
  });
  if (parts.length === 0) {
    throw new Error('The file contains no meshes');
  }
  return mergeGeometries(parts);
}

const PARSERS = {
  stl: async (file) => new STLLoader().parse(await file.arrayBuffer()),
  obj: async (file) => mergeMeshes(new OBJLoader().parse(await file.text())),
  '3mf': async (file) => mergeMeshes(new ThreeMFLoader().parse(await file.arrayBuffer())),
};

export function extensionOf(fileName) {
  return fileName.split('.').pop().toLowerCase();
}

/** Reads a model file into a single geometry with fresh normals. Rejects if the file cannot be read. */
export async function loadGeometry(file) {
  const geometry = await PARSERS[extensionOf(file.name)](file);
  if (!geometry.getAttribute('position')?.count) {
    throw new Error('The file contains no triangles');
  }
  geometry.computeVertexNormals();
  return geometry;
}
