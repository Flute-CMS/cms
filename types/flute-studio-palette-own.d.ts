// Blocks the site made, in the picker: rename and delete (studio-palette-own.js).
export {};

declare global {
  interface FluteStudioShell {
    paletteOwn: {
      /** The «…» of a «Мои блоки» row: rename in place, delete unless a page still places it. */
      button(index: number, label: string): HTMLElement;
    };
  }
}
