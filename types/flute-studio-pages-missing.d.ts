// Studio at an address with no page yet (studio-pages-missing.js).
export {};

declare global {
  interface FluteStudioShell {
    pageMissing: {
      slug: string;
      /** The Page tab's start: the address and the two ways on. */
      explainer(): HTMLElement;
    };
  }
}
