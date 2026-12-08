import {
  Box3,
  BufferGeometry,
  Color,
  DirectionalLight,
  EdgesGeometry,
  GridHelper,
  HemisphereLight,
  Line,
  LineBasicMaterial,
  LineSegments,
  Mesh,
  MeshStandardMaterial,
  PerspectiveCamera,
  Scene,
  Vector3,
  WebGLRenderer,
} from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { BED_CIRCLE_POINTS, EDGE_ANGLE_DEGREES, GRID_CELL_MM, MAX_TRIANGLES_FOR_EDGES } from './preview-style.js';

/** Perceived brightness of a colour, from 0 (black) to 1 (white). */
function brightness(colour) {
  return 0.299 * colour.r + 0.587 * colour.g + 0.114 * colour.b;
}

/**
 * A rotatable preview of one part sitting on the printer bed.
 * Printing uses Z as up, so the camera is set up that way and the bed lies in the XY plane.
 */
export class Viewer {
  #renderer = new WebGLRenderer({ antialias: true, alpha: true });
  #scene = new Scene();
  #camera = new PerspectiveCamera(32, 1, 1, 8000);
  #controls;
  #material = new MeshStandardMaterial({ roughness: 0.6, metalness: 0.05 });
  #edgeMaterial = new LineBasicMaterial({ transparent: true, opacity: 0.35 });
  #part = [];
  #bed = [];
  #lineColour;
  #home = null;

  constructor(container, { autoRotate = false } = {}) {
    this.#lineColour = new Color(getComputedStyle(container).color);
    this.#camera.up.set(0, 0, 1);
    this.#renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    container.append(this.#renderer.domElement);

    const key = new DirectionalLight(0xffffff, 2.4);
    key.position.set(1, -1.4, 2.2);
    const rim = new DirectionalLight(0xffffff, 0.9);
    rim.position.set(-1.6, 1.2, 0.6);
    this.#scene.add(new HemisphereLight(0xffffff, 0x8a8f98, 1.5), key, rim);

    // Plain scrolling over the preview should scroll the page. Zoom is pinch, or scroll with Ctrl held
    // (which is also what a trackpad pinch sends), so this listener hides other wheel events from the controls.
    this.#renderer.domElement.addEventListener(
      'wheel',
      (event) => event.ctrlKey || event.stopImmediatePropagation(),
      { capture: true, passive: true },
    );
    this.#controls = new OrbitControls(this.#camera, this.#renderer.domElement);
    this.#controls.enableDamping = true;
    this.#controls.autoRotate = autoRotate;
    this.#controls.autoRotateSpeed = 1.2;
    this.#controls.addEventListener('change', () => this.#draw());
    // Once someone takes hold of the model, stop turning it for them.
    this.#controls.addEventListener('start', () => { this.#controls.autoRotate = false; });

    new ResizeObserver(() => this.#resize(container)).observe(container);
    this.#resize(container);
    this.#renderer.setAnimationLoop(() => this.#controls.update());
  }

  /** Shows a part, centred on the bed and resting on it, and frames the camera on it. */
  setGeometry(geometry) {
    for (const object of this.#part) {
      this.#scene.remove(object);
      object.geometry.dispose();
    }
    const box = new Box3().setFromBufferAttribute(geometry.getAttribute('position'));
    const centre = box.getCenter(new Vector3());
    const offset = new Vector3(-centre.x, -centre.y, -box.min.z);

    const mesh = new Mesh(geometry, this.#material);
    this.#part = [mesh];
    if (geometry.getAttribute('position').count / 3 <= MAX_TRIANGLES_FOR_EDGES) {
      this.#part.push(new LineSegments(new EdgesGeometry(geometry, EDGE_ANGLE_DEGREES), this.#edgeMaterial));
    }
    for (const object of this.#part) {
      object.position.copy(offset);
      this.#scene.add(object);
    }

    const size = box.getSize(new Vector3());
    const reach = Math.max(size.x, size.y, size.z) * 1.7 + 30;
    this.#home = {
      target: new Vector3(0, 0, size.z / 2),
      position: new Vector3(reach * 0.75, -reach, reach * 0.7 + size.z / 2),
    };
    this.resetView();
  }

  /** The part as it looks right now, as a canvas to copy a picture from. It must be copied straight away. */
  snapshot() {
    // Drawn afresh, because a graphics canvas only keeps its picture until the browser next paints.
    this.#draw();
    return this.#renderer.domElement;
  }

  /** Returns the camera to the framing chosen when the part was loaded. */
  resetView() {
    if (this.#home === null) {
      return;
    }
    this.#controls.target.copy(this.#home.target);
    this.#camera.position.copy(this.#home.position);
    this.#controls.update();
    this.#draw();
  }

  setColour(hex) {
    this.#material.color.set(hex);
    // Outline dark parts in a light line and light parts in a dark one, so edges always show.
    this.#edgeMaterial.color.set(brightness(this.#material.color) < 0.35 ? 0xffffff : 0x000000);
    this.#draw();
  }

  /** Draws the printer bed as a grid with an outline, sized in millimetres. Pass null to hide it. */
  setBed(size, round = false) {
    this.#scene.remove(...this.#bed);
    this.#bed = [];
    if (size !== null) {
      const [x, y] = size;
      const side = Math.max(x, y);
      const grid = new GridHelper(side, Math.round(side / GRID_CELL_MM), this.#lineColour, this.#lineColour);
      grid.rotation.x = Math.PI / 2;
      grid.scale.set(x / side, 1, y / side);
      grid.material.transparent = true;
      grid.material.opacity = 0.1;

      // A round bed is drawn as its circle, with no grid, which would run outside it.
      grid.visible = !round;
      const corners = round
        ? Array.from({ length: BED_CIRCLE_POINTS + 1 }, (_, n) => new Vector3((Math.cos((2 * Math.PI * n) / BED_CIRCLE_POINTS) * x) / 2, (Math.sin((2 * Math.PI * n) / BED_CIRCLE_POINTS) * x) / 2, 0))
        : [[-1, -1], [1, -1], [1, 1], [-1, 1], [-1, -1]].map(([cx, cy]) => new Vector3((cx * x) / 2, (cy * y) / 2, 0));
      const outline = new Line(
        new BufferGeometry().setFromPoints(corners),
        new LineBasicMaterial({ color: this.#lineColour, transparent: true, opacity: 0.3 }),
      );
      this.#bed = [grid, outline];
      this.#scene.add(...this.#bed);
    }
    this.#draw();
  }

  #resize(container) {
    const { clientWidth: width, clientHeight: height } = container;
    if (width === 0 || height === 0) {
      return;
    }
    this.#renderer.setSize(width, height);
    this.#camera.aspect = width / height;
    this.#camera.updateProjectionMatrix();
    this.#draw();
  }

  #draw() {
    this.#renderer.render(this.#scene, this.#camera);
  }
}
