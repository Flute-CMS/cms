// Studio publish dialog rows (studio-publish-view.js).
export {};

declare global {
  /** One checkable row of the publish dialog; `group` is this page, another page or the site-wide part. */
  interface StudioPublishRow {
    key: string;
    layer: string;
    page: number;
    zone: string;
    label: string;
    group: 'this' | 'other' | 'site';
    box: HTMLInputElement;
  }

  interface FluteStudioShell {
    publishView: {
      make(tag: string, cls: string, text?: string): HTMLElement;
      build(all: any[], change: () => void): { nodes: HTMLElement[]; rows: StudioPublishRow[] };
      depends(body: HTMLElement, rows: StudioPublishRow[], change: () => void): void;
      label(picked: StudioPublishRow[], switching: boolean): string;
      done(picked: StudioPublishRow[]): string;
      /** The page's address on the site, '' when it has none. */
      address(id: number): string;
    };
  }
}
