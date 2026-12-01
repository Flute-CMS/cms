export {};

declare global {
  /** A toast as the server or a script hands it to FluteUI.toasts.show(). */
  interface FluteUiToast {
    message?: string;
    title?: string;
    type?: string;
    action?: { label?: string; href?: string };
    [key: string]: unknown;
  }

  /** The members of an htmx event's `detail` flute-ui reads or sets. */
  interface FluteUiHtmxDetail {
    xhr: XMLHttpRequest;
    elt?: Element;
    target?: Element;
    path?: string;
    headers?: Record<string, string>;
    shouldSwap?: boolean;
    isError?: boolean;
    swapOverride?: string;
    serverResponse?: unknown;
  }


  /** What the flute-ui chunks share; flute-ui.js wires them. @see app/Core/Template/Resources/js/flute-ui-*.js */
  interface FluteUiParts {
    csrfToken(): string;
    absorbCsrfToken(response: Response): void;
    showDebugException(html: string): void;
    bindDebugExceptionGuard(): void;
    maybeShowDebugException(response: Response): Promise<Response>;
    url(path: string): string;
    wireUrl(): string;
    swapTrustedHtml(node: Element, html: string, mode: "inner" | "outer" | "morph"): void;
    cssEscape(value: string): string;
    toasts: { show(payload: FluteUiToast): void };
    surfaces: { open(payload: { id?: string; url?: string }): void; close(payload: { id?: string }): void };
    components: {
      reload(payload: { id?: string; surface?: string; params?: Record<string, unknown> }, event?: Event): void;
      replace(payload: { target?: string; html?: string; morph?: boolean }): void;
    };
    dirty: { clean(payload: { id?: string }): void };
    applyFormErrors(payload: { errors?: Record<string, string | string[]> }, event?: Event): void;
    clearFieldError(field: string, root?: Element | Document): void;
    clearFormErrors(root?: Element | Document): void;
    rememberForm(form: HTMLFormElement): void;
    dispatch(surface: string, action: string, data?: Record<string, any>, csrf?: string, retried?: boolean): Promise<Response>;
    applyToastHeader(header: string | null): void;
    applyTriggerHeader(header: string | null, surface?: string | Element | null): void;
    busy(el: Element, on: boolean): void;
    wireSettled(sent: Promise<Response>, control: Element | null): void;
    flushPrefetch(): void;
    softRefresh(dest: string, push: boolean): void;
    bindHtmx(): void;
  }

  /** The chunk internals window.FluteUI exposes; its public members are in flute-globals.d.ts. */
  interface FluteUIRuntime {
    surfaces?: FluteUiParts["surfaces"];
    components?: FluteUiParts["components"];
    dirty?: FluteUiParts["dirty"];
  }

  /** One reactive effect of FluteStore. @see app/Core/Store/Resources/js/flute-store-reactive.js */
  interface FluteStoreEffect {
    fn: () => any;
    scheduler: (() => void) | undefined;
    active: boolean;
    deps: Array<Set<FluteStoreEffect>>;
    run(): any;
  }

  /** A parsed expression node. @see app/Core/Store/Resources/js/flute-store-parse.js */
  type FluteStoreNode = { type: string; [k: string]: any };

  /** What the FluteStore chunks share; flute-store.js wires them. @see app/Core/Store/Resources/js/flute-store-*.js */
  interface FluteStoreParts {
    effect(fn: () => void): (() => any) & { __effect: FluteStoreEffect };
    stopEffect(eff: FluteStoreEffect): void;
    collectEffects(sink: FluteStoreEffect[], fn: () => void): void;
    signal<T>(initial: T): { value: T };
    computed<T>(getter: () => T): { readonly value: T };
    reactive(target: any): any;
    isObj(v: any): boolean;
    blockedNames: string[];
    blockedValues: unknown[];
    blockedFnName: RegExp;
    warn(msg: string, err?: unknown): void;
    parse(src: string): FluteStoreNode[];
    evalNode(node: FluteStoreNode, chain: any[]): any;
    refOf(node: FluteStoreNode, chain: any[]): { get(): any; set(v: any): void };
    run(src: string, chain: any[]): any;
    stores: Record<string, any>;
    walk(el: any, chain: any[]): void;
  }

  /** window.FluteStore. @see app/Core/Store/Resources/js/flute-store.js */
  interface FluteStoreApi {
    __version: number;
    signal: FluteStoreParts["signal"];
    computed: FluteStoreParts["computed"];
    effect: FluteStoreParts["effect"];
    reactive: FluteStoreParts["reactive"];
    define(name: string, def: Record<string, any>): any;
    store(name: string): any;
    start(root?: any): void;
    $wire(surface: string, action: string, data?: Record<string, any>): unknown;
    __internal: {
      parse: FluteStoreParts["parse"];
      evalNode: FluteStoreParts["evalNode"];
      run: FluteStoreParts["run"];
      reactive: FluteStoreParts["reactive"];
      stores: Record<string, any>;
    };
  }

  interface HTMLElement {
    /** The body's flute:store.patch listener is bound once. */
    __fluteStorePatched?: boolean;
  }

  interface Window {
    /** @see app/Core/Template/Resources/js/flute-ui-base.js */
    __fluteUiParts?: FluteUiParts;
    /** @see app/Core/Store/Resources/js/flute-store-reactive.js */
    __fluteStoreParts?: FluteStoreParts;
    /** @see app/Core/Store/Resources/js/flute-store.js */
    FluteStore?: FluteStoreApi;
    /** public/assets/js/htmx/idiomorph.js, only what flute-ui calls. */
    Idiomorph?: { morph(oldNode: Element, newContent: Element | string, options?: Record<string, unknown>): unknown };
  }
}
