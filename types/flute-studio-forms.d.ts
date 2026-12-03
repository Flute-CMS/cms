// Studio: forms of authored components (`data-lx-form`), assets/site/studio-component-forms.js.
export {};

declare global {
  interface Window {
    FluteComponentForms?: { init(root: ParentNode): void; address(form: HTMLFormElement): string | null };
  }
}
