export {};

declare global {
  interface FluteStudioShell {
    /** Text edited in place on the canvas: the shell half (studio-inline.js). */
    inline: { connect(ch: StudioChannel): void };
    /** Translation mode: the language the canvas shows (null = the original), the shell half (studio-translate.js). */
    translate: { locale: string | null; connect(ch: StudioChannel): void };
    /** One-off hints: whether a person still needs one (studio-hints.js). */
    hint: { connect(ch: StudioChannel): void; want(name: string): boolean; shown(name: string): void; done(name: string): void };
    /** A canvas drag as one op, and the columns cap (studio-drop.js). */
    drop: { dropped(doc: StudioDocKey, id: string, target: string, side: string): void; canDuplicate(doc: StudioDocKey, block: any): boolean };
    structureKeys: {
      bind(root: HTMLElement, tree: {
        items(scope: Element | null, shown?: boolean): HTMLElement[];
        nameOf(el: Element): string;
        split(name: string): { doc: StudioDocKey; id: string };
        toggle(name: string, open?: boolean): void;
        focusItem(el: HTMLElement): void;
      }): void;
    };
  }

  interface FluteStudioCanvasApi {
    /** The selected block's toolbar (studio-canvas-bar.js). */
    bar: {
      el: HTMLElement;
      build(): void;
      /** Up/down off at the first/last rendered sibling. */
      edges(): void;
      icon(name: string): Node | null;
      button(cls: string, name: string, text: string, hint: string, act: () => void): HTMLButtonElement;
    };
    /** Bringing a block into view (studio-canvas-view.js). */
    view: {
      /** How far the site's sticky top bar reaches, in canvas px. */
      inset(inside?: Element | null): number;
      /** Where the site's bottom bar starts (the canvas height without one), in canvas px. */
      floor(inside?: Element | null): number;
      reveal(el: Element): void;
      flash(el: Element): void;
      hidden(block: { doc: StudioDocKey; id: string; label: string } | null): void;
    };
    /** Translation mode on the canvas (studio-canvas-translate.js); absent on the original. */
    translate?: { locale: string };
    inline: {
      editing(): boolean;
      /** One-line text edited in place for another owner: `hand` gets the new value, null = unchanged. */
      edit(el: HTMLElement, hand: (value: string | null) => void): void;
    };
  }
}
