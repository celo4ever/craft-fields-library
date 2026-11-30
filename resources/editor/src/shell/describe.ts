import type { MessageTarget } from '../core/errorPaths';
import { groupLabel } from '../widgets/labels';
import type { FlatNode, Manifest } from '../types/manifest';
import type { Display, EditorRegistry } from '../types/registry';

/** What describeTarget reads labels from. */
export interface DescribeContext {
  readonly registry: EditorRegistry;
  readonly display: Display;
  readonly manifest: Manifest;
  readonly nodes: ReadonlyArray<FlatNode>;
}

const META_LABELS: Readonly<Record<string, string>> = { name: 'Name', handle: 'Handle', isDefault: 'Default', variant: 'Variant' };

/**
 * @pre none.
 * @post Returns the display label of a style-map key: `Tablet`, `Hover`, `Tablet · Hover`, `Base`; the
 *       key itself when the registry does not know it.
 */
export function describeKey(key: string, registry: EditorRegistry): string {
  if (key === 'base') {
    return registry.breakpoints.find((bp) => bp.key === 'base')?.label ?? 'Base';
  }
  return key
    .split(':')
    .map((part) => registry.breakpoints.find((bp) => bp.key === part)?.label ?? registry.states.find((st) => st.key === part)?.label ?? part)
    .join(' · ');
}

/**
 * @pre none.
 * @post Returns the human path of a message target (N11), e.g. `Heading title › Text size › Tablet` or
 *       `Button › Style preset while hovered › Desktop · Item hover`, built from manifest node labels, the
 *       panel's field labels, display/registry group labels and breakpoint and state labels; '' for the request.
 */
export function describeTarget(target: MessageTarget, ctx: DescribeContext): string {
  const parts: string[] = [];
  switch (target.section) {
    case 'request':
      return '';
    case 'meta':
      return META_LABELS[target.name ?? ''] ?? target.name ?? '';
    case 'nodes': {
      if (target.nodeId === undefined) {
        return 'Nodes';
      }
      parts.push(ctx.nodes.find((node) => node.id === target.nodeId)?.label ?? target.nodeId);
      if (target.field === 'style' && target.group !== undefined) {
        parts.push(groupLabel(target.group, ctx.registry, ctx.display));
        if (target.key !== undefined) {
          parts.push(describeKey(target.key, ctx.registry));
        }
      } else if (target.field === 'extra') {
        parts.push('Advanced classes');
      } else if (target.field === 'ref') {
        parts.push('Style');
      } else if (target.field === 'stateRefs') {
        parts.push('Style preset while hovered');
        if (target.key !== undefined) {
          parts.push(describeKey(target.key, ctx.registry));
        }
      } else if (target.field === 'bg') {
        parts.push(target.name === 'hover' ? 'Background image (hover)' : 'Background image');
      } else if (target.field === 'tag') {
        parts.push('HTML tag');
      }
      return parts.join(' › ');
    }
    case 'toggles':
      return target.name === undefined ? 'Toggles' : (ctx.manifest.toggles[target.name]?.label ?? target.name);
    case 'options':
      return target.name === undefined ? 'Options' : (ctx.manifest.options[target.name]?.label ?? target.name);
    case 'refs':
      return target.name === undefined ? 'References' : (ctx.manifest.refs[target.name]?.label ?? target.name);
    case 'samples':
      return target.name === undefined ? 'Samples' : (ctx.manifest.samples[target.name]?.label ?? target.name);
  }
  return '';
}
