/**
 * The panel's Play (docs/specs/MOTION.md): a node's motion played again in the preview, from its first keyframe, as the
 * page plays it on load or as it scrolls into view.
 */

/**
 * @pre doc is the preview frame's document.
 * @post Every animation running on an element of nodeId restarts from its start; an element with none, or a browser
 *       without the Web Animations API, is left as it is.
 */
export function replayMotion(doc: Document, nodeId: string): void {
  for (const el of doc.querySelectorAll(`[data-fl-node="${CSS.escape(nodeId)}"]`)) {
    for (const animation of el.getAnimations?.() ?? []) {
      animation.cancel();
      animation.play();
    }
  }
}
