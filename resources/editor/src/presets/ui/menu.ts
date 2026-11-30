/** One entry of an ActionMenu: a button (the menu emits `select` with its key) or a link (`href`). */
export interface MenuItem {
  readonly key: string;
  readonly label: string;
  readonly href?: string;
  readonly disabled?: boolean;
  readonly danger?: boolean;
}
