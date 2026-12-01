// Studio: frame block settings in words, code panels' draft and failure states.
export {};

declare global {
  interface FluteStudioShell {
    /** Wraps `fields.control` for frame blocks: «Место» as a segment, «Когда показывать» as a list, a card of what lives elsewhere. */
    shellFields: {
      conditions(): { value: string; label: string }[];
      removedText(row: unknown): string;
    };
    codeDraft: {
      line(save: () => void, discard: () => void): { el: HTMLElement; show(on: boolean): void };
      failed(host: HTMLElement, text: string, retry: () => void): void;
      askLabel(value: string): Promise<string | null>;
    };
  }
}
