// Studio «Add block»: search words, limits and recents (studio-palette-find.js), the preview card (studio-palette-preview.js),
// the canvas marker (studio-canvas-target.js).
export {};

type StudioPaletteAt = { doc: StudioDocKey; after?: string; before?: string; parent?: string };

declare global {
  interface FluteStudioShell {
    paletteFind: {
      /** Every word of the query is found in the row's words (label, hint, type, keywords). */
      matches(words: string, query: string): boolean;
      /** Why nothing more fits at this spot (page, zone, container or node cap), or ''. */
      full(at: StudioPaletteAt): string;
      /** One line on where a block lands («После „…“», «В колонку 2», «В конец страницы»). */
      where(at: StudioPaletteAt): string;
      /** `type|preset|variant` keys of the rows added last in this browser, newest first. */
      recent(): string[];
      remember(key: string): void;
      /** A block's short canvas name, else its type label. */
      nameOf(doc: StudioDocKey, id: string): string;
    };
    palettePreview: {
      /** Loads the palette page into the card once; the handlers answer what happens inside it. */
      warm(on: {
        pick(key: { type: string; preset: string }, more: boolean): void;
        add(more: boolean): void;
        ready(): void;
        key(name: string): void;
        text(text: string): void;
      }): void;
      /** The card for this row (after a short pause when it was away); `off` = the place is full. */
      show(row: { type: string; preset: string; label: string; hint: string }, off?: boolean): void;
      hide(after?: number): void;
      isShown(): boolean;
      line(below: boolean): void;
      loaded(): boolean;
      has(row: { type: string; preset: string }): boolean;
      contains(node: Node | null): boolean;
    };
  }

  interface FluteStudioCanvasApi {
    target: Record<string, never>;
  }
}
