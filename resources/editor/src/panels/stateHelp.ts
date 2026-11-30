/**
 * The scenes of the "Activates on" help (P9, P10, P13): for each hover state, where the pointer rests in a section
 * of two cards and which cards' copy of the edited element changes there.
 */
import type { StateChoice } from '../store/editState';

/** Where the pointer rests: on the element itself, elsewhere in its card, or elsewhere in the component. */
export type PointerSpot = 'title' | 'card' | 'section';

/** One scene of the help. */
export interface HelpScene {
  readonly state: string;
  readonly label: string;
  readonly pointer: PointerSpot;
  /** The cards (1, 2) whose copy of the element takes its hover values. */
  readonly lit: ReadonlyArray<1 | 2>;
  readonly text: string;
  /** The choice in force. */
  readonly current: boolean;
}

/** The scene of each hover state; a state without one has no help. */
const SCENES: Readonly<Record<string, Omit<HelpScene, 'state' | 'label' | 'current'>>> = Object.freeze({
  hover: { pointer: 'title', lit: [1], text: 'The pointer is on the element itself.' },
  itemHover: { pointer: 'card', lit: [1], text: 'The pointer is anywhere on its card: only that card’s element changes.' },
  groupHover: { pointer: 'section', lit: [1, 2], text: 'The pointer is anywhere on the component: the element changes in every card.' },
  // Inside a button or link style (P13): the button or link holds the element as a card holds its copy.
  styleHover: { pointer: 'card', lit: [1], text: 'The pointer is anywhere on the button or link: only that one’s element changes (an icon slides).' },
});

/**
 * @pre choices are a state tab's choices on a node; value is its edit state.
 * @post Returns one scene per choice that has one, in the choices' order, labelled as the strip labels it and
 *       marked current for value; [] when none has a scene (the help is then not offered).
 */
export function helpScenes(choices: ReadonlyArray<StateChoice>, value: string): HelpScene[] {
  return choices.flatMap((choice) => {
    const scene = Object.hasOwn(SCENES, choice.state) ? SCENES[choice.state] : undefined;
    return scene === undefined ? [] : [{ ...scene, state: choice.state, label: choice.label, current: choice.state === value }];
  });
}
