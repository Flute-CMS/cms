// Studio on pages it does not own (studio-foreign*.js, canvas/studio-canvas-foreign*.js).
export {};

declare global {
  /** Where an owner's block can go: an anchor fingerprint and a side of it. */
  interface StudioForeignPoint {
    anchor: Record<string, unknown>;
    position: string;
  }

  interface FluteStudioShell {
    foreign: {
      active: boolean;
      /** Listed under the Page tab: the page, its inserts and the zones its module declares. */
      pageScoped(key: StudioDocKey): boolean;
      explainer(): HTMLElement;
      connect(channel: StudioChannel): void;
      title(): string;
    };
    foreignInserts: {
      key: StudioDocKey;
      take(data: any): void;
      place(n: number): { doc: StudioDocKey; parent: string; after: string; before: string };
      where(target: { after?: string; before?: string }): string | null;
      nearest(target: { after?: string; before?: string }): { doc: StudioDocKey; parent: string; after: string; before: string } | null;
      holds(target: { after?: string; before?: string }): boolean;
      points(): StudioForeignPoint[];
      load(): Promise<any>;
      inspect(id: string): Promise<any>;
      apply(op: string, data: Record<string, any>): Promise<any>;
      mine(key: StudioDocKey): boolean;
    };
    foreignTexts: {
      connect(channel: StudioChannel): void;
      save(locale: string, keys: string[], value: string): Promise<boolean>;
    };
  }

  interface FluteStudioCanvasApi {
    foreign: {
      /** An inserted block, or the element a place `@<n>` sits next to. */
      find(id: string): Element | null;
      labels(): Record<string, string>;
    };
    foreignTexts: {
      /** The translation key of the site text at an element, '' when none. */
      keyOf(el: Element): string;
    };
    foreignAnchor: {
      fingerprint(el: Element): Record<string, unknown>;
    };
  }
}
