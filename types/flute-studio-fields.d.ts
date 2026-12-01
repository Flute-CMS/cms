// Studio inspector fields: link picker, rich text, row drag, the head's block menu.
export {};

declare global {
  interface FluteStudioShell {
    linkField: {
      control(field: any, value: unknown, onChange: (value: unknown) => void): HTMLElement;
      /** '' when the server keeps the link, else why not. */
      check(value: string): string;
      /** '' when a link inside rich text keeps, else why not. */
      checkText(value: string): string;
      /** The address as stored: a bare domain gets `https://`. */
      href(value: string): string;
      /** The rich text sanitizer's address rule; `image` also takes an inline data picture. */
      safeUrl(url: string, image?: boolean): boolean;
    };
    richText: {
      control(field: any, value: unknown, onChange: (value: unknown) => void): HTMLElement;
      /** Rewrites pasted markup to what the server keeps; true when formatting was dropped. */
      clean(root: Element): boolean;
      /** The editable surface as the HTML the server stores. */
      serialize(surface: HTMLElement): string;
    };
    rowDrag: {
      grip(list: HTMLElement, item: HTMLElement, onDrop: (index: number) => void): HTMLElement;
    };
    inspectorMenu: {
      /** Wires the «…» button of the inspector head to the block menu (actions of the selected block). */
      attach(more: HTMLElement): void;
      close(): void;
    };
  }
}
