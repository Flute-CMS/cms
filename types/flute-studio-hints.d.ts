// Studio hints: state and budget, their look, demos, help menu, first run and the first-page checklist.
export {};

declare global {
  interface FluteStudioShell {
    hints: {
      want(key: string): boolean;
      shown(key: string): void;
      /** The action the hint teaches was performed: never offered again. */
      done(key: string): void;
      /** Paints a hint through `show` when the budget allows; `auto` = nobody asked, once per session. */
      offer(key: string, o: { auto?: boolean; force?: boolean; show: () => () => void }): boolean;
      closed(key: string): void;
      dismiss(): void;
      current(): string;
      enabled(): boolean;
      setEnabled(on: boolean): void;
      reset(): void;
      flag(name: string): number;
      mark(name: string, on: boolean): void;
      check(step: string): void;
      checked(step: string): boolean;
      when(name: string, fn: () => void): void;
      emit(name: string): void;
      busy(): boolean;
      canvas(): StudioChannel | null;
    };
    hintsView: {
      bubble(key: string, o: { text: string; anchor: Element | (() => DOMRect); placement?: string; demo?: string; auto?: boolean; force?: boolean }): boolean;
      line(key: string, o: { text: string; auto?: boolean; force?: boolean }): boolean;
    };
    hintsDemo: { play(name: string, host: HTMLElement, onEnd?: () => void): () => void; has(name: string): boolean };
    hintsCatalog: { kbd(key: string): string; mac: boolean };
    hintsHelp: { sheet(): void; open(): void };
    hintsStart: { update(): void };
    hintsSteps: { open(): void };
  }
  interface FluteStudioCanvasApi {
    /** Alt held: every block and editable text outlined. */
    reveal: { set(on: boolean): void };
  }
}
