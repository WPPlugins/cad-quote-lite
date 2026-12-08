/** What both previews of a part (the 3D viewer and the one for browsers without graphics acceleration) share. */

/** Spacing of the grid drawn on the printer bed. */
export const GRID_CELL_MM = 16;
/** Faces meeting at more than this angle get an outline, which keeps flat parts readable in dark colours. */
export const EDGE_ANGLE_DEGREES = 30;
/** Outlining is skipped for very dense meshes, where it costs more than it adds. */
export const MAX_TRIANGLES_FOR_EDGES = 400000;
/** How many straight lines a round bed's outline is drawn with. */
export const BED_CIRCLE_POINTS = 72;
