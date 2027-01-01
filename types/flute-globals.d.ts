export {};

declare global {
  type FluteJson =
    | null
    | boolean
    | number
    | string
    | FluteJson[]
    | { [key: string]: FluteJson };

  interface FluteRequestOptions extends Omit<RequestInit, "body" | "headers"> {
    body?: BodyInit | FluteJson | Record<string, unknown>;
    headers?: HeadersInit | Record<string, string>;
    parse?: "auto" | "json" | "text" | "response";
  }

  interface FluteBridge {
    readonly __bridgeVersion: number;
    meta(name: string): string;
    url(path?: string | URL): string;
    csrf(): string;
    headers(extra?: HeadersInit | Record<string, string>): Record<string, string>;
    request<T = unknown>(path: string | URL, options?: FluteRequestOptions): Promise<T>;
    onReady(callback: (root: Document) => void): void;
    debounce<T extends (...args: any[]) => void>(fn: T, wait: number): (...args: Parameters<T>) => void;
    escapeHtml(value: unknown): string;
    /** Aborted once the element has left the document after an htmx swap: pass it as `signal` to listeners, abort timers on it. */
    lifetime(element: Element): AbortSignal;
    /** Viewport px per CSS px inside `host` (1 without a CSS zoom above it): a rect is measured after the zoom, a style is written before it, so what goes from one to the other is divided by this. */
    zoomIn(host: Element): number;
    /** The page's script nonce; a script this page creates needs it to run. */
    readonly nonce: string;
  }

  /** Server lint row (BlockOverrideLint): 1-based line/col in characters. */
interface StudioLintRow { line: number; col: number; len: number; severity: 'error' | 'warning'; message: string; code?: string }
interface StudioLintCounts { errors: number; warnings: number; first: string }
interface StudioCodeOptions {
  lang: 'html' | 'css' | 'js';
  value: string;
  label: string;
  /** Template tags ({{key}} …) highlighted and completed from these insert texts. */
  keys?: string[];
  readonly?: boolean;
  onInput?(value: string): void;
  onSave?(): void;
  /** Server rules for the text (debounced, stale answers dropped). */
  lint?(text: string): Promise<StudioLintRow[]>;
  onDiagnostics?(counts: StudioLintCounts): void;
}
interface StudioCodeEditor { value(): string; set(value: string): void; insert(text: string): void; focus(): void; counts(): StudioLintCounts }
/** What the CodeMirror layer hands back to studio-code-editor.js. */
interface StudioCodeView {
  value(): string;
  set(value: string): void;
  insert(text: string): void;
  focus(): void;
  /** Client syntax problems of the current text. */
  syntax(): { from: number; to: number; severity: 'error' | 'warning'; message: string }[];
  show(local: { from: number; to: number; severity: 'error' | 'warning'; message: string }[], server: StudioLintRow[]): void;
}

/** Anything a floating surface can be anchored to: an element or a virtual reference. */
interface FluteAnchor {
    contextElement?: Element;
    getBoundingClientRect(): { left: number; top: number; right: number; bottom: number; width: number; height: number };
}
/** A file of the media library as /admin/api/media* returns it. */
interface FluteMediaItem {
  name: string;
  url: string;
  path?: string;
  thumb?: string;
  ext?: string;
  width?: number;
  height?: number;
  size?: number;
  mtime?: number;
  alt?: string;
  title?: string;
  /** [x, y] percent; absent or null = centre. */
  focus?: number[] | null;
  /** Path of its folder, empty or absent in the root. */
  folder?: string;
  /** Where the file is used; absent in list payloads. */
  usage?: string[];
  /** An upload answer: these bytes were already in the library, `name` is that file. */
  duplicate?: boolean;
}
/** What FluteMediaLibrary.pick accepts. */
interface FluteMediaPickOptions {
    multiple?: boolean;
    accept?: string | string[];
    current?: string | string[];
    title?: string;
    hostClass?: string;
    aspect?: string;
}
/** The result of FloatingUIDOM.computePosition. */
interface FluteFloatingPosition {
    x: number;
    y: number;
    placement: string;
    strategy: string;
    middlewareData: { arrow?: { x?: number; y?: number } } & Record<string, unknown>;
}
/** Where a floating element must stay: its clipping ancestors (the default) or a rect in viewport coordinates. */
type FluteFloatingBoundary = 'clippingAncestors' | { x: number; y: number; width: number; height: number };
/** window.FloatingUIDOM: the UMD build of @floating-ui/dom (public/assets/js/libs/floating.js), only the members core scripts use. */
interface FluteFloatingUIDOM {
    computePosition(
        reference: Element | FluteAnchor,
        floating: HTMLElement,
        options?: { placement?: string; strategy?: string; middleware?: unknown[] },
    ): Promise<FluteFloatingPosition>;
    autoUpdate(
        reference: Element | FluteAnchor,
        floating: HTMLElement,
        update: () => void,
        options?: { ancestorScroll?: boolean; ancestorResize?: boolean; elementResize?: boolean; layoutShift?: boolean; animationFrame?: boolean },
    ): () => void;
    offset(value?: number): unknown;
    flip(options?: { boundary?: FluteFloatingBoundary; padding?: number; fallbackPlacements?: string[]; fallbackStrategy?: string }): unknown;
    shift(options?: { boundary?: FluteFloatingBoundary; padding?: number; crossAxis?: boolean }): unknown;
    size(options?: {
        padding?: number;
        apply?(state: { availableHeight: number; availableWidth: number; rects: { reference: { width: number; height: number } } }): void;
    }): unknown;
    arrow(options: { element: Element; padding?: number }): unknown;
}
/**
 * window.OverlayKit: open / close / isSheet / showTooltip / hideTooltip / parseDelay are the public API;
 * the rest is internal to the kit/overlay-*.js chunks.
 */
interface FluteOverlayKit {
    open(id: string | null, trigger?: Element | null): void;
    close(dialog: Element | null | undefined, immediate?: boolean): void;
    isSheet(dialog: Element | null | undefined): boolean;
    showTooltip(trigger: HTMLElement, instant?: boolean): void;
    hideTooltip(immediate?: boolean): void;
    parseDelay(value: unknown): number;
    byId(id: unknown): HTMLElement | null;
    closest(event: Event, selector: string): HTMLElement | null;
    isOpen(dialog: Element | null | undefined): boolean;
    motion(parts: (Element | null)[], attr: string, done?: (() => void) | null): void;
    runMotion(dialog: HTMLElement, attr: string, done?: () => void): void;
    clearMotion(dialog: Element, attr: string): void;
    arm(dialog: HTMLElement): void;
    stack(): HTMLDialogElement[];
    active(): HTMLDialogElement | null;
    popStack(dialog: Element): void;
    popover(): HTMLElement | null;
    openPopover(trigger: HTMLElement): void;
    closePopover(restore: boolean): void;
}

/** What the installer's scripts share; the first one builds it, the next ones extend it. */
interface FluteInstallKit {
    boot: any;
    S: { current: string; wizard: string; ret: string; panel: string; driver: string; dbOk: boolean; dbDirty: boolean; cronAdded?: boolean; auto?: boolean; moving?: boolean; hooks: Record<string, () => any>; kept?: Record<string, string> };
    $: (sel: string, root?: ParentNode) => HTMLElement;
    $$: (sel: string, root?: ParentNode) => HTMLElement[];
    field: (id: string) => HTMLInputElement;
    icon: (name: string) => string;
    fill: (text: string, values: Record<string, string | number>) => string;
    post: (url: string, data: Record<string, string>) => Promise<any>;
    state: (el: HTMLElement, kind: 'ok' | 'bad' | 'busy' | 'info', text: string) => void;
    go: (name: string) => void;
    intro: (first: string) => void;
    memo: { get(key: string): string; set(key: string, value: string): void };
    guides: () => void;
    paint: (built?: number) => void;
    dbData: () => Record<string, string>;
    starter: () => any;
    zone: string;
    answers: () => Record<string, string>;
    linked: (res: any) => void;
}

interface Window {
    Flute?: FluteBridge & Record<string, unknown>;
    /** Installer wizard (app/Core/Modules/Installer/Resources/assets/js) */
    FluteInstall: FluteInstallKit;
    __fluteThemeTabsInitialized?: boolean;
    __fluteElevation?: boolean;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-elevation.js */
    FluteElevation?: {
        ask(headers: { get(name: string): string | null }): Promise<boolean> | null;
        restartRetry(xhr: XMLHttpRequest, tries: number, method: string, url: string, again: () => void): boolean;
    };
    /** @see app/Core/Template/Resources/js/flute-actions.js */
    __fluteActions?: boolean;
    /** @see app/Core/Template/Resources/js/scoped-styles.js */
    FluteScopedStyles?: { ensure(header: string | null): Promise<void> };
    /** Dev indicator state (app/Core/Debug/Profiler/View/devbar) */
    __fluteDevbar?: any;
    /** Dev live reload control (app/Core/Template/Concerns/DevLiveReload.php) */
    __fluteHr?: { isPaused(): boolean; setPaused(paused: boolean): void };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-archive-upload.js */
    __fluteArchiveUpload?: {
      setFile(form: HTMLElement, file: File | null): void;
      currentForm(): HTMLElement | null;
      i18n(form: HTMLElement): Record<string, string>;
    };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-archive-drop.js */
    __fluteArchiveDrop?: boolean;
    u?: (path?: string | URL) => string;
    /** @see app/Themes/standard/assets/scripts/ui/profile-live.js */
    FluteProfileLive?: {
      theme(primary: string, secondary?: string | null): Record<string, unknown>;
      applyTheme(el: HTMLElement, theme: Record<string, unknown>): void;
      auto(el: Element): void;
      autoAll(root: ParentNode): void;
      patch(detail: Record<string, unknown>): void;
      forward(response: Response): void;
      mix(from: string, to: string, amount: number): string;
    };
    /** @see app/Themes/standard/assets/scripts/ui/profile-fx.js */
    FluteFx?: {
      play(el: Element): void;
      set(host: Element, cls: string, spec: string): void;
    };
    htmx?: {
      on(eventName: string, listener: EventListener): void;
      onLoad(listener: (element?: Element) => void): void;
      process(element: Element): void;
      trigger(element: Element | string, eventName: string, detail?: unknown): void;
      ajax(verb: string, path: string, context?: Record<string, unknown>): Promise<void>;
      config: Record<string, unknown>;
      swap?(target: Element, html: string, spec: { swapStyle: string }, context?: { contextElement: Element }): void;
    };
    Yoyo?: unknown;
    Notyf?: new (...args: unknown[]) => unknown;
    NProgress?: {
      start(): void;
      done(): void;
      configure(options: Record<string, unknown>): void;
    };
    /** Unified entity picker (`Resources/assets/js/picker.js`). */
    FlutePicker?: { init(scope?: ParentNode): void };
    /** Admin custom select over `select[data-select]` (`Resources/assets/js/select.js`). */
    Select?: { init(root?: ParentNode): void; destroyInstance(select: Element): void };
    FluteRepeater?: { init(scope: ParentNode): void };
    FluteValueList?: { init(scope: ParentNode): void };
    FluteSelect?: {
      create(element: Element, config?: Record<string, unknown>): unknown;
      get(element: Element): unknown;
    };
    FilePond?: unknown;
    Cropper?: unknown;
    Pickr?: unknown;
    Sortable?: unknown;
    Swiper?: unknown;
    FluteForms?: { scan(): void };
    FluteAppRuntime?: {
      entrypoint?: string;
      splitRuntime?: boolean;
    } & Record<string, unknown>;
    FluteI18n?: {
      translate(key: string, replace?: Record<string, unknown>, locale?: string | null): string;
      asyncTranslate(key: string, replace?: Record<string, unknown>, locale?: string | null): Promise<string>;
      batchTranslate(elements: Element[]): Promise<void>;
      queueTranslation(key: string, replace?: Record<string, unknown>, locale?: string | null): void;
      pruneCache(): void;
    } & Record<string, unknown>;
    flute?: {
      dropdowns?: {
        closeAllDropdowns(immediate?: boolean): void;
      } & Record<string, unknown>;
      tooltips?: {
        hideAllTooltips(): void;
      } & Record<string, unknown>;
      /** @see app/Core/Legal/Resources/js/consent.js */
      consent?: {
        enabled: boolean;
        value(): "all" | "necessary" | null;
        has(category: string): boolean;
        set(choice: "all" | "necessary"): void;
        onGranted(category: string, callback: () => void): void;
      };
      /** The site script's API. @see app/Core/Modules/Studio/Resources/assets/site/studio-site-script.js */
      site?: {
        /** Runs fn now and after every boosted navigation; fn must be safe to run twice. */
        ready(fn: () => void): void;
        fail(error: unknown): void;
        errors: { message: string; line: number }[];
      };
    } & Record<string, unknown>;
    app?: {
      dropdowns?: NonNullable<Window["flute"]>["dropdowns"];
      tooltips?: NonNullable<Window["flute"]>["tooltips"];
    } & Record<string, unknown>;
    profileDropdown?: Record<string, any>;
    navbarMorphDropdown?: Record<string, any>;
    FlutePayment?: {
      csrfToken(): string;
      resolveUrl(path: string): string;
      tryParseJson(text: string): unknown;
      extractJsonCandidate(text: string): string;
      parseJsonResponse(response: Response): Promise<{ ok: boolean; status: number; data: unknown }>;
      formatNumber(value: number | string, decimals?: number): string;
      show(element: HTMLElement | null): void;
      hide(element: HTMLElement | null): void;
      debounce<T extends (...args: any[]) => any>(fn: T, ms: number): (...args: Parameters<T>) => void;
      wireDispatch(cfg: Record<string, any>, action: string, data: Record<string, unknown>, retried?: boolean): Promise<Response>;
      parseTriggerHeader(response: Response): Record<string, any>;
      formatMoney(value: number, code: string, locale?: string): string;
      initRecipient?(root: HTMLElement, cfg: any, onChange: () => void): {
        state(): { type: string; value: string; found: boolean; name: string };
        data(): Record<string, string>;
      };
      openWidget?(payUrl: string, hooks?: { onClosed?: () => void }): void;
      markMethods?(group: Element | null, amount: number, floor: number, money: (value: number) => string, words: { from: string; upTo: string }): void;
    } & Record<string, unknown>;
    driver?: {
      js?: {
        driver?: unknown;
      };
    };
  

    /** @see app/Core/UI/Resources/assets/kit/state.js */
    FluteMotion?: {
        reduced(): boolean;
        run(parts: (Element | null)[], attr: string, done?: (() => void) | null, fallbackMs?: number): void;
    };
    /** @see app/Core/UI/Resources/assets/kit/state.js */
    FlutePosition?: {
        anchor(reference: FluteAnchor | null, floating: HTMLElement | null, opts?: Record<string, unknown>): (() => void) | null;
        /** Scrolls `box` so `el` is in view, moving only its scrollTop. */
        reveal(box: Element | null | undefined, el: Element | null | undefined): void;
    };
    /** Floating UI, loaded by a script tag before the scripts that position with it. */
    FloatingUIDOM?: FluteFloatingUIDOM;
    /** @see app/Core/UI/Resources/assets/kit/menu.js */
    MenuKit?: unknown;
    /** @see app/Core/UI/Resources/assets/kit/notice.js */
    NoticeKit?: unknown;
    /** @see app/Core/UI/Resources/assets/kit/overlay.js */
    OverlayKit?: FluteOverlayKit;
    /** @see app/Core/UI/Resources/assets/kit/sheet.js */
    FluteSheet?: {
        present(el: HTMLElement, opts?: { trigger?: Element | null; title?: string; label?: string; onClose?: () => void }): boolean;
        dismiss(el: HTMLElement): void;
        holds(el: HTMLElement): boolean;
    };
    /** @see app/Core/UI/Resources/assets/kit/toast.js */
    ToastKit?: { show(options: Record<string, unknown>): HTMLElement | null } & Record<string, unknown>;
    /** @see app/Core/UI/Resources/assets/kit/choice.js */
    UIKitChoice?: { init(root?: ParentNode): void };
    /** @see app/Core/UI/Resources/assets/kit/color.js */
    UIKitColor?: { init(root?: ParentNode): void; normalizeHex(v: string): string | null };
    /** @see app/Core/UI/Resources/assets/kit/controls.js */
    UIKitControls?: { init(root?: ParentNode | null): void } & Record<string, unknown>;
    /** @see app/Core/UI/Resources/assets/kit/server-connect.js */
    FluteServerConnect?: {
        rank(list: FluteConnectAddress[], country: string): FluteConnectAddress[];
        choose(list: FluteConnectAddress[], country: string, reachable: Record<string, boolean>): FluteConnectAddress;
        init(scope: ParentNode): void;
    };
    /** @see app/Core/UI/Resources/assets/kit/tabs.js */
    __fluteKitTabs?: unknown;
    /** Toast queue — array before kit/toast.js runs, `{ push }` after. @see app/Core/UI/Resources/assets/kit/toast.js */
    __fluteToasts?: any;
    /** Which kit/overlay-*.js chunks have run. */
    __fluteOverlayKit?: Record<string, boolean>;
    /** @see app/Core/UI/Resources/assets/kit/color.js */
    __fluteUiKitColor?: FluteKitColorParts;
    /** @see app/Core/UI/Resources/assets/kit/controls.js */
    __fluteUiKitControls?: FluteKitControlsParts;
    /** @see app/Core/UI/Resources/assets/kit/odometer.js */
    __fluteOdometer?: boolean;
    /** @see app/Core/UI/Resources/assets/kit/state.js */
    __fluteUiKitState?: unknown;
    /** @see app/Core/UI/Resources/assets/kit/overlay.js */
    closeModal?: (id: string) => void;
    /** @see app/Core/UI/Resources/assets/kit/toast.js */
    notyf?: unknown;
    /** @see app/Core/UI/Resources/assets/kit/overlay.js */
    openModal?: (id: string, trigger?: Element) => void;

    /** @see app/Core/UI/Resources/assets/kit/controls-core.js */
    FluteBusy?: { on(el: Element): void; off(el: Element): void };
    /** @see app/Core/Template/Resources/js/prefetch.js */
    FlutePrefetch?: unknown;
    /** @see app/Core/Template/Resources/js/prefetch.js */
    FlutePrefetchConfig?: unknown;
    /** @see app/Core/Template/Resources/js/flute-ui.js */
    FluteUI?: FluteUIRuntime;
    /** @see app/Core/Template/Resources/js/flute-ui.js */
    __fluteShowDebugException?: (html: string) => void;

    /** @see app/Core/Modules/Admin/Resources/assets/js/input/utils.js */
    AdminInputUtils?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/admin-ui/dirty-guard.js */
    FluteAdminUI?: { dirty?: { init?(): void } & Record<string, unknown> } & Record<string, unknown>;
    /** @see app/Core/Modules/Admin/Resources/assets/js/richtext/ai.js */
    FluteRichText?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/image-cropper.js */
    ImageCropper?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/file-upload.js */
    Upload?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/modals.js */
    __fluteModalZSeq?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/selection.js */
    __flute_last_pathname?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/selection.js */
    __flute_pending_bulk_clear?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/helpers.js */
    _registerFilePondPlugins?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/sortable.js */
    destroySortablesIn?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/richtext/main.js */
    fluteRichTextEditor?: { initialize?(root?: ParentNode): void };
    /** @see app/Core/Modules/Admin/Resources/assets/js/input.js */
    initColorPickers?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/datepicker.js */
    initDatePickers?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/input.js */
    initIconPickers?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/translatable.js */
    initTranslatable?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/helpers.js */
    initializeFilePondElement?: (element: HTMLInputElement) => void;
    /** @see app/Core/Modules/Admin/Resources/assets/js/popover.js */
    initializePopovers?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/sortable.js */
    initializeSortables?: unknown;
    /** Optional page hook re-run by admin-tables-core.js enhance(); core itself sets none. */
    refreshCharts?: (root?: ParentNode) => void;
    /** @see app/Core/Modules/Admin/Resources/assets/js/richtext/main.js */
    onModalHide?: (el: HTMLElement) => void;
    /** @see app/Core/Modules/Admin/Resources/assets/js/translatable.js */
    onModalShow?: (el: HTMLElement) => void;
    /** @see app/Core/Modules/Admin/Resources/assets/js/tabs.js */
    reinitDynamicComponents?: unknown;
    /** @see app/Core/Modules/Admin/Resources/assets/js/input.js */
    togglePassword?: unknown;

    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-ai.js */
    FluteAIApp?: { sync(): void; __version: number };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-aside.js */
    FluteAIAside?: { create(deps: { app: Element; T: NonNullable<Window['FluteAIL10n']>; model: { asideNudged: boolean }; parts: { clear(el: Element): void } }): FluteAIAsideApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-attention.js */
    FluteAIAttention?: { create(T: NonNullable<Window['FluteAIL10n']>): Required<FluteAIAttentionApi> };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-charts.js */
    FluteAICharts?: any;
    /** Chart kit — @see app/Core/Modules/Admin/UI/Resources/assets/charts-core.js */
    FluteCharts?: {
      define(type: string, draw: Function): void;
      render(el: Element, cfg: Record<string, any>): any;
      update(el: Element, cfg: Record<string, any>): any;
      mount(root?: ParentNode): void;
      onMount(fn: (root: ParentNode) => void): void;
      util: any;
    };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/charts-card.js */
    FluteChartCards?: { load(card: Element): void };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/charts-spark.js */
    FluteSparks?: { flush(): void };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-composer.js */
    FluteAIComposer?: { create(deps: FluteAIComposerDeps): FluteAIComposerApi };
    FluteAINext?: { create(deps: FluteAINextDeps): FluteAINextApi };
    FluteAIQueue?: { create<I>(deps: FluteAIQueueDeps<I>): FluteAIQueueApi<I> };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-files.js */
    FluteAIFiles?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-modes.js */
    FluteAIModes?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-session.js */
    FluteAIRunSession?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-wait.js */
    FluteAIWait?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-context.js */
    FluteAIContext?: {
        request(): { page: string; path: string; attachments: Array<Record<string, string>> };
        /** Takes the screen's "make it with AI" item off the chips: its id once, then null. */
        action(): string | null;
        add(item: { kind: string; id?: string; label?: string; text?: string }): void;
        clear(): void;
        labels(): string[];
        ideas(): string[];
        render(): void;
        redact(text: string): string;
    };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-dock.js */
    FluteAIDock?: {
        open(opts?: { text?: string; send?: boolean; fresh?: boolean; quiet?: boolean; attach?: Array<Record<string, string>>; opener?: Element | null }): void;
        close(focusBack?: boolean): void;
        toggle(trigger?: Element | null): void;
        isOpen(): boolean;
        warm(): void;
    };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-status.js */
    FluteAIStatus?: { paint(): void };
    /** Inline in shell-config.blade.php. */
    FluteAIL10n?: any;
    /** Inline in shell-config.blade.php. */
    FluteAIBackend?: {
      enabled: boolean; entry?: boolean; base: string; settings: string; hljs?: string; nextPrompt?: boolean;
      /** The step that brings the assistant: its address ('' when not for this viewer), wording and whether it opens a new tab. */
      offer?: string; offerText?: string | null; offerAction?: string | null; offerTab?: boolean;
      /** Cabinet links from the last plan sync (shell-ai-plan.js); run errors offer them. */
      topup?: string; change?: string;
    };
    // Typed loosely: each file's header documents its module contract.
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-md.js */
    FluteAIMarkdown?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-smooth.js */
    FluteAISmooth?: { create(commit: (text: string) => void): { target(text: string): void; end(done: () => void): void; stop(): void } };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-code.js */
    FluteAICode?: { decorate(root: Element, open: boolean): void; settle(root: Element): void };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-scroll.js */
    FluteAIScroll?: {
        stick(scroller: HTMLElement, content: HTMLElement, onChange?: (atBottom: boolean) => void): { atBottom(): boolean; toBottom(smooth?: boolean): void; destroy(): void };
        lock(el: Element, ms: number): void;
    };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-reasoning.js */
    FluteAIReasoning?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-tool.js */
    FluteAITool?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-steps.js */
    FluteAISteps?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-task.js */
    FluteAITask?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-question.js */
    FluteAIQuestion?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-message.js */
    FluteAIMessage?: any;
    /** Vendored remend (vendor/remend.js): repairs a half-streamed markdown block. */
    remend?: (markdown: string, options?: Record<string, unknown>) => string;
    /** highlight.js, lazy-loaded by shell-ai-code.js from FluteAIBackend.hljs. */
    hljs?: any;
    /** CodeMirror 6 pieces (vendor/codemirror.min.js, tools/codemirror), lazy-loaded by studio-code-editor.js. */
    FluteCodeMirror?: any;
    /** Vendored marked / DOMPurify (vendor/*.min.js). */
    marked?: any;
    DOMPurify?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-menu.js */
    FluteAIMenu?: { create(opts: FluteAIMenuOptions): FluteAIMenuApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-parts.js */
    FluteAIParts?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-starters.js */
    FluteAIStarters?: { create(deps: FluteAIStartersDeps): FluteAIStartersApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-plan.js */
    FluteAIPlan?: { create(deps: FluteAIPlanDeps): FluteAIPlanApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-refs.js */
    FluteAIRefs?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-sources.js */
    FluteAISources?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-primitives.js */
    FluteAIPrimitives?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-rail.js */
    FluteAIRail?: { create(deps: FluteAIRailDeps): FluteAIRailApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-run.js */
    FluteAIRun?: { create(deps: FluteAIRunDeps): FluteAIRunApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-runlist.js */
    FluteAIRunList?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-runevents.js */
    FluteAIRunEvents?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-runview.js */
    FluteAIRunView?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-sched.js */
    FluteAISched?: { create(deps: FluteAISchedDeps): FluteAISchedApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-memory.js */
    FluteAIMemory?: { create(deps: { app: HTMLElement; on: FluteAIOn }): { open(): void; close(): void } };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-store.js */
    FluteAIStore?: { create(newLabel: string): FluteAIStoreApi };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-thread.js */
    FluteAIThread?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-transport.js */
    FluteAITransport?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-voice.js */
    FluteAIVoice?: { init(opts: { mic: HTMLElement | null; input: HTMLTextAreaElement; autosize: () => void; glow?: HTMLElement }): (() => void) | undefined };
    /** Inline in shell-config.blade.php. */
    FluteShellNotifs?: { base: string; site?: string; poll?: number };
    /** Prefixed Web Audio constructor of older Safari. */
    webkitAudioContext?: typeof AudioContext;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-widgets.js */
    FluteAIWidgets?: any;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-conditions.js */
    FluteAdminConditions?: unknown;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-fieldkit.js */
    FluteAdminFieldkit?: unknown;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-palette.js */
    FluteAdminPalette?: unknown;
    /** Stateless helpers of the palette (admin-palette-links.js). */
    __fluteAdminPalette?: {
      readRecents(): { href: string; label: string }[];
      openSurface(id: string, record: string | null): void;
      isWebLink(href: string): boolean;
      navigate(href: string): boolean;
    };
    /** The AI flyout of the language switcher (admin-i18n-menu.js). */
    __fluteI18nMenu?: {
      openSub(bar: Element, focus: boolean, hover: boolean): void;
      closeSub(bar: Element, focusOpener: boolean): void;
      bindSubmenu(bar: Element): void;
    };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-savebar.js */
    FluteAdminSavebar?: unknown;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-tables-boot.js */
    FluteAdminTables?: unknown;
    /** Internal helper namespace shared by the admin-tables-*.js chunks. */
    __fluteAdminTables?: FluteAdminTablesNs;
    /** admin-tables-core.js wires its htmx CSRF listeners once per document. */
    __fluteAdminCsrfHook?: boolean;
    /** Localized UI strings printed by shell-chrome.blade.php. */
    FluteAdminL10n?: Record<string, string>;
    /** Legacy alias of window.Flute some hosts still set. */
    FluteBridge?: FluteBridge;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-settings-live.js */
    FluteSettingsLive?: unknown;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-progress.js */
    FluteShellProgress?: { start(immediate?: boolean): void; set(value: number): void; finish(): void };
    /** @see app/Core/Modules/Admin/UI/Resources/assets/admin-tables-live.js */
    IntersectionObserver?: unknown;

    /** @see app/Themes/standard/assets/scripts/runtime/ui-state-confirm.js */
    ConfirmationManager?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/nav-active.js */
    FluteNavActive?: { mark(pathname?: string, root?: ParentNode): void };
    /** @see app/Themes/standard/assets/scripts/runtime/htmx-progress.js */
    FluteProgress?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/steps.js */
    FluteSteps?: unknown;
    /** @see app/Themes/standard/assets/scripts/core/utils.js */
    FluteTheme?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/ui-state.js */
    FormManager?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/modals.js */
    ModalManager?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/navigation.js */
    NavbarMorphDropdown?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/navigation-priority.js */
    NavbarPriorityPlus?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/notifications.js */
    NotificationManager?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/notifications-lists.js */
    NotificationListsMixin?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/notifications-surfaces.js */
    NotificationSurfacesMixin?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/notifications-state.js */
    NotificationStateMixin?: unknown;
    /** Display helpers shared by the ui-state*.js chunks. @see app/Themes/standard/assets/scripts/runtime/ui-state-dom.js */
    __fluteUiState?: {
      showElement(element: HTMLElement): void;
      hideElement(element: HTMLElement): void;
      bindClick(element: HTMLElement, handler: ((event: Event) => void) | null): void;
    };
    /** @see app/Themes/standard/assets/scripts/ui/otp-input.js */
    OtpInput?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/navigation-profile.js */
    ProfileDropdownManager?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/ui-state-theme.js */
    ThemeManager?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/select.js */
    ThemeSelect?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/navigation.js */
    TransparentNavbarHandler?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/steps.js */
    __fluteThemeStepsInitialized?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/bottom-sheet.js */
    calculateModalHeight?: () => void;
    /** @see app/Themes/standard/assets/scripts/ui/bottom-sheet.js */
    closeBottomSheet?: (el: Element | null | undefined) => void;
    /** @see app/Themes/standard/assets/scripts/core/filepond.js */
    filePondPluginsRegistered?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/otp-input.js */
    initOtpInputs?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/sidebar-nav.js */
    initSidebarNav?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/tabbar.js */
    initTabbar?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/bottom-sheet.js */
    initializeA11yDialog?: (root?: ParentNode) => void;
    /** @see app/Themes/standard/assets/scripts/core/utils.js */
    isMobileDevice?: () => boolean;
    /** @see app/Themes/standard/assets/scripts/runtime/app.js */
    navbarPriorityPlus?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/bottom-sheet.js */
    scheduleA11yDialogInit?: (root?: ParentNode) => void;
    /** @see app/Themes/standard/assets/scripts/ui/sidebar-nav.js */
    sidebarNav?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/tabbar.js */
    tabbarInstance?: unknown;
    /** @see app/Themes/standard/assets/scripts/runtime/app.js */
    transparentNavbarHandler?: unknown;
    /** @see app/Themes/standard/assets/scripts/ui/bottom-sheet.js */
    trapFocus?: (element: HTMLElement) => void;
  }

  const htmx: Window["htmx"];
  /** public/assets/js/libs/a11y-dialog.js */
  const A11yDialog: new (el: Element) => { show(): void; hide(): void; on(type: string, fn: () => void): unknown };
  const FluteSelect: NonNullable<Window["FluteSelect"]>;
  function csrfToken(): string;
  function appUrl(path?: string | URL): string;
  function setCookie(name: string, value: string, days?: number): void;
  function getCookie(name: string): string;
  function eraseCookie(name: string): void;
  function debounce<T extends (...args: any[]) => any>(func: T, delay: number): (...args: Parameters<T>) => void;
  function u(path?: string | URL): string;
  function translate(key: string, replace?: Record<string, unknown>, locale?: string | null): string;
  function asyncTranslate(key: string, replace?: Record<string, unknown>, locale?: string | null): Promise<string>;
  function copyToClipboard(text: string): Promise<boolean>;
  function make(tag: string, classNames?: string | string[] | null, attributes?: Record<string, unknown>): HTMLElement;
  function uuidv4(): string;
  function appendGet(uri: string, key: string, value: string): string;
}

declare global {
  interface Window {
    FluteBlockMotion?: { play(block: Element | null): void };
    /** Sections layout.js (tabs + card scroller) bound once per document. */
    __fsLayoutTabs?: boolean;
    FluteComponentBehaviours?: { init(root: ParentNode): void; embedUrl(provider: string, id: string, host: string): string | null };
    /** @see app/Core/Modules/Admin/Packages/Structure/Resources/assets/js/structure.js */
    FluteStructure?: { refresh(): void };
    /** The one media library picker. @see app/Core/UI/Resources/assets/media-library/media-library.js */
    FluteMediaLibrary?: {
      pick(opts: FluteMediaPickOptions & { multiple: true }): Promise<FluteMediaItem[] | null>;
      pick(opts?: FluteMediaPickOptions & { multiple?: false }): Promise<FluteMediaItem | null>;
    };
    /** @see app/Core/UI/Resources/assets/icon-picker/icon-picker.js */
    FluteIconPicker?: {
      pick(options: Record<string, unknown>): Promise<{ path: string; svg: string; label?: string } | null>;
      svg(key: string): Promise<string>;
      label(key: string): string;
    };
    /** @see app/Core/Modules/Admin/Resources/assets/js/buttongroup.js */
    initButtonGroups?: (container?: ParentNode) => void;
    /** Voice glow, AI text reveal, metal ring. @see app/Core/UI/Resources/assets/fx/fx.js, fx/reveal.js, fx/metal.js */
    FluteEffects?: {
      voice(host: HTMLElement, opts?: { stream?: MediaStream | null; level?: number | (() => number) }): { stream(s: MediaStream | null): void; processing(on: boolean): void; stop(): void };
      reveal?: (target: Element | Range) => void;
      metal?: (el: HTMLElement) => void;
    };
    /** Animated bot avatar (types spark, flute, bloom) on one shared loop; also mounts every [data-bot-avatar]. @see app/Core/UI/Resources/assets/fx/avatar.js */
    FluteBotAvatar?: {
      mount(host: HTMLElement, opts?: { type?: string; state?: 'default' | 'working' | 'sleeping' | 'happy' | 'alert' | 'error' | 'thinking'; size?: number; color?: string; label?: string }): {
        el: HTMLCanvasElement; state(state: 'default' | 'working' | 'sleeping' | 'happy' | 'alert' | 'error' | 'thinking'): void; spark(on: boolean): void; destroy(opts?: { animate?: boolean }): void;
      };
      /** Holds a place for the one shared working bot; it flies to the latest place held. Added by fx/avatar-roam.js. */
      spot?(el: HTMLElement, opts?: { size?: number }): { release(): void };
    };
    /** Paper shader mount with perf guards. @see app/Core/UI/Resources/assets/fx/shader.js */
    FluteShader?: {
      mount(el: HTMLElement, opts: {
        preset?: string; frag?: string; uniforms?: (c: Record<string, number[]>) => Record<string, any>;
        noise?: boolean; image?: boolean; vars?: string; speed?: number; pixels?: number; src?: string; still?: number;
      }): { repaint(): void; destroy(): void };
      presets: Record<string, any>;
    };
  }
}

declare global {
  interface Window {
    /** Studio editor shell (?studio=1), one namespace; each member lives in its own file under Studio/Resources/assets/editor. */
    FluteStudio: FluteStudioShell;
    /** Studio canvas (?studio=canvas iframe); talks to the shell only through postMessage. */
    FluteStudioCanvas: FluteStudioCanvasApi;
    /** Live-site launcher (Studio/Resources/assets/site/studio-launcher.js) bound once per document. */
    __fluteStudioLauncher?: boolean;
  }

  type StudioDocKey = string; // "page:<id>" | "zone:<key>" | a site layer node, id '': "skeleton" (site template), "scripts" (site script)
  type StudioTarget = { page?: number; zone?: string }; // a type, not an interface: spreads into wire `data` records
  interface StudioChannel { send(type: string, data?: Record<string, unknown>): void; on(type: string, fn: (data: any) => void): void; close(): void }
  interface StudioWireAnswer { ok: boolean; status: string; events: Record<string, any>; /** Status-line name of the answer (studio-wire.js `lineOf`). */ line?: string }
  interface StudioOpStep { op: string; data?: Record<string, unknown> | ((previous: any) => Record<string, unknown>) }
  interface StudioHistoryEntry {
    kind: 'doc' | 'layer' | 'group';
    doc?: StudioDocKey; layer?: string; before?: number; after?: number; entries?: StudioHistoryEntry[];
  }
  /** A markup draft theme (`studio.themes state`): the views it overrides or adds. */
  interface StudioMarkup { key: string; name: string; views: string[]; count: number }
  interface StudioMarkupState { active?: string; preview?: string | null; markup: StudioMarkup | null; [key: string]: any }
  /** What an AI run left behind, for its review card. */
  interface StudioAiResult {
    parts: string[]; undoable: boolean;
    /** A history group was pushed (layers or documents moved). */
    group?: boolean;
    run?: string;
    /** The run wrote theme files (page markup): undone through the run's own journal. */
    files?: boolean;
    markup?: StudioMarkup | null;
    /** Write results of the run: the count the island and the card both show. */
    edits?: number;
    /** The `diff` lines of the run's write results (`~ block <key>` = a saved block look). */
    diffs?: string[];
  }
  /** Boot JSON (Http/StudioBoot.php); only the members later tasks rely on are typed, the rest stays open. */
  interface StudioBootData {
    [key: string]: any;
    urls: { modules: string; [key: string]: any };
    skeleton?: { available: boolean };
    scripts?: { available: boolean };
    /** Owner only: page markup by the assistant; `enabled` = the «allow code changes» switch. */
    markup?: { enabled: boolean } | null;
    types: Record<string, { listed: boolean; [key: string]: any }>;
    /** Preset swatches: always 4 entries (background, surface, foreground, accent; light scheme), '' where no colour. */
    theme: { presets: Record<string, { label: string; swatches: string[] }>; [key: string]: any };
  }
  /** The inspector header parts a non-block panel fills itself. */
  /** A member of `FluteStudio.layerCode`: the layer is also its node's doc key, surface `studio.<layer>` and lang prefix. */
  interface StudioLayerCodeSpec {
    layer: string;
    icon: string;
    /** False: nothing to edit here (the sheet says so). */
    usable?(sheet: any): boolean;
    drafted(sheet: any): boolean;
    /** Field → stored text; the field names are the save payload. */
    stored(sheet: any): Record<string, string>;
    /** Lays the panel out; may return a cleanup. */
    build(ctx: {
      host: HTMLElement; sheet: any; alert: HTMLElement; note: HTMLElement; actions: HTMLElement;
      editor(field: string, box: HTMLElement, opts: Pick<StudioCodeOptions, 'lang' | 'label' | 'keys' | 'lint'>): StudioCodeEditor;
      values(): Record<string, string>;
    }): void | (() => void);
  }
  interface StudioInspectorHead { glyph: HTMLElement; heading: HTMLElement; type: HTMLElement; strip: HTMLElement; more: HTMLElement }
  type StudioMode = 'ai' | 'manual';
  /** Store state; only the members later tasks rely on are typed, the rest stays open. */
  interface StudioStoreState {
    [key: string]: any;
    panel: string; // 'structure' | 'site' | 'inspector' | 'style' | 'ai' | …
    device: number;
    mode: StudioMode;
    aiBusy: boolean;
  }
  /** A tool line from the AI stream (`tool_call` / `tool_result`). */
  interface StudioAiCall { id?: string; title?: string; call?: string; kind?: string; confirm?: boolean; auto?: boolean; ui?: boolean; tool?: string }
  interface StudioAiPart { t: 'tool' | 'text'; call?: string; status?: string; result?: string; text?: string }
  interface FluteStudioAi {
    mount(channel: StudioChannel): void;
    mode: { get(): StudioMode; set(mode: StudioMode, opts?: { manualOn?: { doc: StudioDocKey; id: string }; boot?: boolean }): void; toggle(): void; busy(on: boolean): void };
    chat: { mount(host: HTMLElement): void; send(text: string, at?: { doc: StudioDocKey; id: string } | null): void; attach(doc: StudioDocKey | null, id?: string): void; focus(): void };
    run: { start(request: Record<string, unknown>, view: HTMLElement, retry?: (() => void) | null): { run: string; stop(): void }; resume(): void; /** Stops the live run, also one resumed after a reload. */ stop(): void };
    /** Transcript pieces of one turn (studio-ai-turn.js). */
    turn: {
      step(call: StudioAiCall): string;
      plural(n: number, forms: string): string;
      thought(el: HTMLElement, dur: number): void;
      note(cls: string, text: string): HTMLElement;
      duration(ms: number): string;
      checkpoint(): HTMLElement;
      shot(image: string): HTMLElement;
      shots(view: HTMLElement | null): void;
      took(image: string): void;
      review(view: HTMLElement, result: StudioAiResult, ms: number, outcome?: 'done' | 'stopped' | 'failed'): void;
    };
    /** The live line of a running answer (studio-ai-live.js). */
    live: {
      create(view: HTMLElement, on: { stop(): void; lost(): void }): {
        step(words?: string): void;
        /** A question waits for the owner: the line keeps quiet about slowness meanwhile. */
        asking(on: boolean): void;
        tick(): void;
        end(outcome: 'done' | 'stopped' | 'failed', reason?: string, retry?: (() => void) | null, why?: string): void;
      };
    };
    sync: {
      begin(): Promise<void>;
      /** A stopped or failed run: read the drafts once more before end(). */
      settle(): Promise<void>;
      /** tool_call: canvas presence mark. */
      call(call: StudioAiCall): void;
      /** A call that writes a draft (the one list of write tools). */
      isWrite(call: StudioAiCall): boolean;
      /** tool_result of a write: reload + repaint. */
      written(call: StudioAiCall, run?: string): Promise<unknown>;
      end(run?: string): Promise<StudioAiResult>;
      /** After a reload re-attach. */
      restore(snapshot: unknown): void;
      snapshot(): unknown;
      /** Id of the block the current run last wrote, '' when none. */
      lastBlock(): string;
      /** The block a request is sent with: a write call that names no block marks it. */
      take(target: { doc: string; id: string } | null): void;
    };
    look: {
      take(run: string, call: StudioAiCall): Promise<void>;
      /** Count a replayed look the server already answered, without capturing it again. */
      skip(run: string): void;
      reset(run: string): void;
    };
    /** A run's questions, the variants card among them (studio-ai-directions.js). */
    directions: {
      ask(view: HTMLElement, question: any, parts: any, later: (ask: () => void, settle: () => void, entry: any) => void): Promise<string>;
      /** The run ended: open cards fold and the canvas shows the draft again. */
      close(): void;
    };
    /** An approval card: the yes is sent first from here, a yes the server refused becomes a no (studio-ai-approve.js). */
    approve: {
      mark(row: HTMLElement, call: StudioAiCall): void;
      /** `note`: why a yes was refused, when the step wanted the password. */
      decide(run: string, call: StudioAiCall, ok: boolean): Promise<{ ok: boolean; note: string }>;
    };
    /** The page's chats kept in this browser (studio-ai-history.js). */
    history: {
      current(): StudioAiChat | null;
      save(chat: StudioAiChat): void;
      /** Files the chat into the history; an empty one is dropped. */
      file(chat: StudioAiChat): void;
      mount(root: HTMLElement, pick: (chat: StudioAiChat) => void): void;
    };
    /** Where a request may change the site and how freely (studio-ai-target.js); the chat owns the block and the site flag. */
    target: {
      mount(box: HTMLElement, on: { reach(value: 'block' | 'page' | 'site'): void }): void;
      paint(state: StudioAiTargetState): void;
      /** 'own' = «Свой дизайн», remembered per browser; '' = the site's style. */
      look(): string;
    };
  }
  /** The variant the canvas shows in place of `replace` (or after `after`), sent as `ai-variant`. */
  interface StudioAiVariantShown { doc: StudioDocKey; html: string; replace: string[]; after: string; scroll: boolean }
  /** `off`: a stopped or failed exchange, shown but never sent back as history. `site`: «Весь сайт» for this dialog. */
  interface StudioAiChat { dialog: string; site?: boolean; ts?: number; messages: { role: string; text: string; ctx?: string[]; outcome?: string; off?: boolean; parts?: StudioAiPart[] }[] }
  interface StudioAiTargetState { at: { doc: StudioDocKey; id: string } | null; label: string; site: boolean; busy: boolean }
  /** One island activity. `ttl` ms (default 2600; with an action at least 6000; `Infinity` = until done()); busy ones stay until done(). */
  /** S.controls built in studio-controls.js. */
  interface StudioControlsCore {
    toggle(o: { label: string; checked: boolean; onChange(on: boolean): void }): HTMLElement & { setValue(on: boolean): void };
    color(o: { label: string; value: string; onChange(hex: string): void }): HTMLElement & { setValue(hex: string): void; flush(): void };
    number(o: { label?: string; value: string; min?: number; max?: number; onChange(v: string): void }): HTMLElement;
    iconButton(o: { icon: string; tip: string; onClick(): void; danger?: boolean }): HTMLButtonElement;
    section(o: { icon?: string; title: string; action?: HTMLElement; collapsible?: boolean; open?: boolean }): { root: HTMLElement; body: HTMLElement };
    /** Two-column property row: label | control | reset slot (reset gets `.studio-fade`; toggle `data-off`). */
    row(label: string, control: HTMLElement, reset?: HTMLButtonElement): HTMLElement;
    /** ⌘/⇧/⌥ → Ctrl/Shift/Alt off macOS. */
    keys(text: string): string;
    /** Clones a `<template data-studio-control>` kit prototype with fresh ids. */
    clone(kind: string): HTMLElement;
    /** Marks a button busy-locked while AI runs (aria-disabled, «AI работает» tooltip, clicks swallowed); false restores it. */
    lock(button: HTMLElement | null, on: boolean): void;
  }
  /** S.controls added by studio-controls-choice.js. */
  interface StudioControlsChoice {
    select(o: { label?: string; options: StudioSelectOption[]; value: string; allowEmpty?: boolean; onChange(v: string): void }): HTMLElement & { setOptions(list: StudioSelectOption[]): void; setValue(v: string): void };
    segment(o: { label?: string; options: StudioChoiceOption[]; value: string; onChange(v: string): void }): HTMLElement & { setValue(v: string): void };
    /** ≤ 5 short options (≤ 24 label chars) → segment, else select. */
    choice(o: { label?: string; options: StudioChoiceOption[]; value: string; onChange(v: string): void }): HTMLElement & { setValue(v: string): void };
  }
  interface StudioIslandOpts {
    text: string;
    glyph?: string;
    tone?: 'default' | 'success' | 'danger';
    action?: { label: string; run(): void };
    ttl?: number;
    busy?: boolean;
    /** Same key replaces the activity in place. */
    key?: string;
    /** Trailing muted text (e.g. «3 правки»). */
    meta?: string;
  }
  interface StudioIslandHandle {
    update(opts: Partial<StudioIslandOpts>): void;
    /** With opts: show them (not busy) and end after their ttl; without: end now. */
    done(opts?: Partial<StudioIslandOpts>): void;
  }
  type StudioSelectOption = { value: string; label: string; group?: string; font?: string };
  type StudioChoiceOption = { value: string; label?: string; icon?: string; tip?: string };
  interface FluteStudioShell {
    boot: StudioBootData;
    t(key: string, replace?: Record<string, string | number>): string;
    /** `n` + the plural form of a text written 'one|few|many'. */
    plural(n: number, key: string): string;
    icon(name: string): Element;
    motion: {
      /** A host that just became visible arrives: forward/back = push/pop, rise = tab/body swap. */
      enter(el: Element, how: 'forward' | 'back' | 'rise'): void;
      /** Measure `selector` items in `list`, run `mutate`, animate moved items from their old place. */
      flip(list: Element, selector: string, keyOf: (el: Element) => string, mutate: () => void): void;
      /** Height + opacity collapse/expand; leaves `hidden` = !open. */
      toggle(el: HTMLElement, open: boolean): void;
      /** Moves a thumb/indicator over `target` (still on first placement). */
      slide(indicator: HTMLElement, target: HTMLElement | null): void;
      /** Rows of a list that just opened arrive one after another (on an action, never first paint). */
      stagger(items: ArrayLike<Element>): void;
      reduced(): boolean;
      /** A duration token (`--studio-dur-*`) in ms. */
      ms(token: string): number;
      /** Any custom property of the root, computed (an easing, a distance). */
      token(name: string): string;
    };
    controls: StudioControlsCore & StudioControlsChoice;
    dialog: { ask(o: { key?: string; title?: string; content: string | Node | Node[]; action?: string; danger?: boolean }): Promise<boolean> };
    /** Shape decided by the palette task. */
    paletteView: Record<string, any>;
    /** The page card inside the expanded island. */
    pagesMenu: {
      /** Toggles the island card (the anchor is ignored). */
      open(anchor?: Element): void;
      /** Fills the card; returns what takes focus. */
      card(card: HTMLElement): HTMLElement | null;
    };
    wire: {
      call(surface: string, action: string, data?: Record<string, unknown>, opts?: { hush?: string[]; keepalive?: boolean; run?: boolean }): Promise<StudioWireAnswer>;
      fragment(surface: string, id: string, data: Record<string, string | number>): Promise<string>;
      /** Into the island when the shell has one, else ToastKit. */
      toast(message: string, type?: string, action?: { label: string; run(): void }): StudioIslandHandle | null;
    };
    /** The canvas frame's scale: below 1 when the stage is narrower than the chosen device (studio-stage.js). */
    stage: { scale(): number; /** Tells the canvas the scale on every load. */ connect(ch: StudioChannel): void };
    /** Edits through a dropped connection and a second editor (studio-sync.js). */
    sync: {
      /** Runs a write until the server answered it: parked while offline, repeated once on a renewed CSRF token. */
      deliver(job: () => Promise<StudioWireAnswer>): Promise<StudioWireAnswer>;
      /** Sends parked writes now, or reads every document again when none wait. */
      retry(): void;
      waiting(): number;
    };
    /** Topbar status island (studio-island.js): one activity at a time, morphing from and back to the page switcher. */
    island: {
      say(opts: StudioIslandOpts): StudioIslandHandle;
      /** Opens/closes the page card; toggles without an argument. */
      expand(open?: boolean): void;
    };
    /** The island's shape and motion (studio-island-view.js); only studio-island.js calls it. */
    islandView: {
      /** Runs `change`, then springs the shape from its on-screen box to the new one. */
      morph(change: () => void, o?: { inPlace?: boolean }): void;
      ticker(line: HTMLElement, text: string): void;
      flash(mark: HTMLElement): void;
      glyph(o: StudioIslandOpts): Element | null;
      /** Shows/updates the detached bubble; null merges it back. */
      bubble(o: StudioIslandOpts | null, done?: boolean): void;
      /** Fills the activity row; returns what it painted. */
      fill(o: StudioIslandOpts, prev: StudioIslandOpts | null): StudioIslandOpts;
      /** Opens/closes the card (toggles without `open`); `repaint` morphs the shape. */
      expand(open: boolean | undefined, repaint: () => void): void;
      expanded(): boolean;
    };
    bridge: { connect(frame: HTMLIFrameElement): StudioChannel };
    canvasSwap: { reload(frame: HTMLIFrameElement, src: string): Promise<void> };
    store: {
      get(): StudioStoreState;
      set(patch: Record<string, unknown>): void;
      doc(key: StudioDocKey): any;
      putDoc(key: StudioDocKey, state: any): void;
      block(key: StudioDocKey, id: string): any;
      on(name: string, fn: (state: any) => void): () => void;
      cached(key: StudioDocKey, id: string): any;
      remember(key: StudioDocKey, id: string, revision: number, block: any): void;
      carry(key: StudioDocKey, from: number, to: number, touched: string): void;
      forget(): void;
      /** Marks a code draft typed but not saved (`state.drafts`). */
      draft(name: string, on: boolean): void;
      /** Marks a document whose read brought nothing (`state.unread`). */
      unread(key: StudioDocKey, on: boolean): void;
    };
    history: {
      push(entry: StudioHistoryEntry): void;
      group(entries: StudioHistoryEntry[]): void;
      /** Resolves `true` when the whole entry replayed. */
      undo(): Promise<boolean>;
      redo(): Promise<boolean>;
      dropRedo(entry: StudioHistoryEntry): void;
      clear(): void;
      size(): { undo: number; redo: number };
      top(): StudioHistoryEntry | null;
    };
    ops: {
      apply(doc: StudioDocKey, op: string, data?: Record<string, unknown>, opts?: { record?: boolean }): Promise<any>;
      batch(doc: StudioDocKey, steps: StudioOpStep[]): Promise<any>;
      load(doc: StudioDocKey): Promise<any>;
      /** What a panel shows in place of a document that was not read: a line and a retry button. */
      unread(doc: StudioDocKey, cls: string): HTMLElement[];
      rewind(doc: StudioDocKey, to: number, from: number): Promise<StudioWireAnswer>;
      idle(): Promise<void>;
      inspect(doc: StudioDocKey, id: string): Promise<any>;
      warn(answer: StudioWireAnswer, text: string): void;
      repaint(doc: StudioDocKey): void;
      repaintAll(only?: string): void;
      targetOf(doc: StudioDocKey): StudioTarget;
      keyOf(target: StudioTarget): StudioDocKey;
      siblings(doc: StudioDocKey, parent: string | null): any[];
      place(doc: StudioDocKey, at: { after?: string; before?: string; parent?: string }): Record<string, unknown>;
      layer(layer: string, before: number, after: number): void;
    };
    app: {
      start(): void;
      canvas(): StudioChannel | null;
      /** A canvas viewport point as a shell viewport rect (stage scale applied). */
      rect(x: number, y: number): DOMRect;
      select(doc: StudioDocKey | null, id?: string, scroll?: boolean): void;
      act(doc: StudioDocKey, id: string, op: string): Promise<unknown>;
      layerChanged(layer: string, types?: string[]): Promise<unknown> | void;
      /** Canvas onto a draft theme (null = the site's own); false when it already shows it. */
      previewTheme(key: string | null): boolean;
      reloadCanvas(): void;
      settled(): Promise<void>;
    };
    /** The draft theme with rewritten page markup on this tab's canvas (studio-markup.js). */
    markup: {
      key(): string; tail(): string;
      info(): Promise<StudioMarkupState>; verify(): Promise<StudioMarkupState>; written(run: string): Promise<StudioMarkupState>;
      undo(run: string): Promise<{ ok: boolean; skipped: string[]; error: string }>;
      check(theme: string): Promise<{ ok: boolean; error: string }>;
      activate(theme: string): Promise<boolean>;
    };
    topbar: { mount(): void; undoCut(): void };
    keys: {
      handle(press: { key: string; code?: string; mod: boolean; shift: boolean; alt: boolean; /** Forwarded by the canvas. */ canvas?: boolean }): boolean;
      /** The shortcuts as the sheet prints them; `mod` = ⌘ or Ctrl. */
      map(): Array<{ name: string; group: string; keys: string[][] }>;
    };
    structure: { mount(host: HTMLElement): void; /** Focuses the block's tree row; false when it is not there. */ focus(doc: StudioDocKey, id: string): boolean };
    structureDrag: { bind(list: HTMLElement, doc: StudioDocKey, parent: string): void };
    structureSite: {
        label(doc: StudioDocKey): string;
        frame(): Record<string, any>;
        /** Whether the current frame shows a block (its `show` condition). */
        onScreen(row: any): boolean;
        roots(blocks: any[]): any[];
        captions(tree: HTMLElement): void;
        zones(keys: StudioDocKey[]): HTMLElement;
        code(): HTMLElement[];
    };
    fields: {
      control(field: any, value: unknown, onChange: (value: unknown) => void): HTMLElement;
      /** Marks a field element invalid with `message` under it; '' clears. */
      invalid(el: Element | null, message: string): void;
      /** Client check of a value against the field ('' = fine, else the message). */
      check(field: any, value: string, input?: HTMLInputElement | HTMLTextAreaElement): string;
      /** Label + control in the kit's textfield shell; `target` is the labelled element. */
      shell(field: any, control: HTMLElement, target?: HTMLElement): HTMLElement;
      /** Reports a text box's value 400 ms after the last keystroke (flushed on `change`), checked first. */
      typed(input: HTMLInputElement | HTMLTextAreaElement, field: any, onChange: (value: unknown) => void): void;
      /** «12 / 80» under a capped box, from 80 % of the cap (`advised`: always shown, warns past it). */
      counter(box: HTMLInputElement | HTMLTextAreaElement, max: number, root: HTMLElement, opts?: { advised?: number; before?: Element | null }): void;
    };
    picked: {
      control(field: any, value: unknown, onChange: (value: unknown) => void, kind: 'image' | 'icon'): HTMLElement;
      file(field: any, value: unknown, onChange: (value: unknown) => void): HTMLElement;
    };
    repeater: { control(field: any, value: unknown, onChange: (value: unknown) => void): HTMLElement };
    inspector: {
      mount(host: HTMLElement): void;
      register(tab: 'look' | 'code', render: (host: HTMLElement, doc: StudioDocKey, block: any) => void | (() => void)): void;
      open(tab?: string): void;
      /** Read the selected block again and re-render the open tab, even with focus inside the inspector. */
      refresh(): void;
    };
    look: Record<string, never>;
    codeEditor: {
      create(host: HTMLElement, opts: StudioCodeOptions): StudioCodeEditor;
      /** The editor living in a `.studio-code-editor` wrapper (e2e, field hosts). */
      of(el: Element | null): StudioCodeEditor | undefined;
      /** «2 ошибки · 1 предупреждение»; '' when clean. */
      summary(counts: StudioLintCounts): string;
      /** studio-code-editor-cm.js: CodeMirror over the fallback textarea (FluteCodeMirror loaded). */
      mount?(wrap: HTMLElement, area: HTMLTextAreaElement, opts: StudioCodeOptions, changed: () => void): StudioCodeView;
    };
    code: Record<string, never>;
    /** Site layers edited as code in the inspector («Шаблон сайта», «Скрипты сайта»); `panels[doc]` mounts one and returns its cleanup. */
    layerCode: {
      panels: Record<string, (host: HTMLElement, head: StudioInspectorHead) => () => void>;
      el(tag: string, cls?: string, text?: string): HTMLElement;
      register(spec: StudioLayerCodeSpec): void;
    };
    codeParts: {
      missing(contract: any, markup: string): { label: string; ok: boolean }[];
      keys(from: any): string[];
      raw(host: HTMLElement, field: any): void;
      inserts(from: any, into: { insert(text: string): void }): HTMLElement;
      fresh(run: () => void): { el: HTMLElement; button: HTMLButtonElement; show(template: string): void };
      help(): HTMLElement;
    };
    palette: { open(at: { doc: StudioDocKey; after?: string; before?: string; parent?: string }): void; close(): void; isOpen(): boolean; /** Rebuild the open list from boot.palette. */ refresh(): void };
    style: {
      mount(host: HTMLElement): void;
      /** The layer writer shared with styleFrame. */
      layer(name: string, surface: string, render: (state: any) => void, scope?: () => Record<string, unknown>): (action: string, data: Record<string, unknown>) => Promise<void>;
      /** «Цвета» section (studio-style-colors.js): root plus a render fed every theme state. */
      colors?: (write: (action: string, data: Record<string, unknown>) => Promise<void>, theme: any) => { root: HTMLElement; render(state: any): void };
      /** studio-style-scheme.js: the canvas's light/dark preview ('' until known), switched to `next` when given. */
      scheme?: (next?: string) => string;
      onScheme?: (fn: (scheme: string) => void) => void;
      /** Dims the canvas until its next load (a ready-made theme reloads it). */
      fade?: () => void;
      /** studio-style-contrast.js: the low-contrast lines of the Colours section. */
      contrast?: (write: (action: string, data: Record<string, unknown>) => Promise<void>) => { el: HTMLElement; render(state: any): void };
      /** studio-style-typed.js: a line under a colour's text box when the typed value is no colour. */
      typedCheck?: (panel: HTMLElement) => void;
      presets?: (write: (action: string, data: Record<string, unknown>) => Promise<void>, theme: any) => { root: HTMLElement; pick(value: string): void };
    };
    styleFrame: {
      mount(host: HTMLElement): void;
      /** Scrolls the Style tab to a part ('brand') and focuses its first field. */
      reveal(part: string): void;
      /** Draws the frame of the theme the canvas now shows. */
      retheme(): void;
    };
    pages: {
      open(anchor: Element): void; create(): void; url(slug: string): string; SLUG: RegExp;
      /** Moves the editor; `line` is said in the island once it has loaded there. */
      go(path: string, line?: string): void;
      list(): Promise<{ pages: any[]; limits: any }>;
      limits(): { name: number };
      make(tag: string, cls?: string, text?: string): HTMLElement;
      slugify(name: string): string;
      field(label: string, name: string, value: string, tag?: string, hint?: string): HTMLElement;
      check(label: string, checked: boolean, hint?: string): HTMLElement;
      invalid(form: Element, name: string, message: string, quiet?: boolean): void;
      counter(input: HTMLInputElement | HTMLTextAreaElement, max: number, advised?: number): void;
      address(form: HTMLFormElement, input: HTMLInputElement, page: number): { ok(): Promise<boolean>; set(value: string): void };
      onConfirm(dialog: HTMLDialogElement, run: () => Promise<boolean> | boolean): void;
    };
    pageCreate: { open(opts?: { slug?: string }): void };
    pageStarters: {
      pane(sync: () => void): { root: HTMLElement; show(): void; ready(): boolean; label(): string; apply(): Promise<boolean> };
    };
    pageDelete: { ask(): void; refusal(): string; gone(key: string): boolean };
    pageSettings: { open(other?: { id: number, name: string }): void };
    versions: { open(anchor: Element): void };
    publish: { open(): void; count(n: number, label: string): void };
    /** Absent when boot `ai` is null (AI off). */
    ai?: FluteStudioAi;
  }
  interface FluteStudioCanvasApi {
    /** `script[data-studio-canvas]` JSON: `{text, wire}`. */
    config: { text: Record<string, string>; wire: string; start?: { act: string; label: string; icon: string }[] };
    bridge: { send(type: string, data?: Record<string, unknown>): void; on(type: string, fn: (data: any) => void): void };
    guard: { docOf(el: Element): StudioDocKey | null; /** The block and its rendered siblings, in order. */ siblings(block: Element): Element[]; /** Sends the block labels again. */ labels(): void };
    tip: { el: HTMLElement; attach(button: HTMLElement): void; hide(): void; cool(): void };
    paint: { repaint(doc: StudioDocKey): Promise<void>; /** Holds repaints of a document while text is typed in it; `settled`: an op on the way repaints it, drop the held one. */ hold(doc: StudioDocKey, on: boolean, settled?: boolean): void; /** The swap of a document's new markup waits for fn (at most 3 s): an effect lays itself over the old markup first. */ before(fn: (zone: Element) => Promise<unknown> | void): void };
    overlay: { selection(): { doc: StudioDocKey; id: string } | null; rect(el: Element): DOMRect; find(doc: StudioDocKey, id: string): Element | null; select(doc: StudioDocKey | null, id?: string, scroll?: boolean): void; hover(doc: StudioDocKey | null, id?: string): void; refresh(): void; layer: HTMLElement; /** Rebuilds the block toolbar. */ rebuild(): void; /** Places zoomed chrome at canvas px. */ put(el: HTMLElement, x: number, y: number): void; /** On-screen size of zoomed chrome, in canvas px. */ size(el: HTMLElement): [number, number]; /** How much the chrome is scaled up (1 / the shell's frame scale). */ zoom(): number; /** A `--studio-ov-*` motion token read on the layer: a duration in ms, or a curve. */ ms(name: string): number; ease(name: string): string };
    insert: { /** An x on the edge where a "+" of half-size `half` at y covers no control of the page. */ free(x: number, y: number, left: number, right: number, half: number): number };
    drag: Record<string, never>;
    lift: { up(el: Element, x: number, y: number): void; move(x: number, y: number): void; /** `id` = the dropped block, '' = nothing was hit. */ down(id: string): void };
    split: Record<string, never>;
    ai?: { state(): { available: boolean; active: boolean; busy: boolean }; /** Shell-sent string (`edit`, `placeholder`, `send`, `manual`). */ text(key: string): string };
    /** What the draft site script threw on this load (studio-canvas-script.js). */
    siteScript: { errors(): { message: string; line: number }[] };
    capture?: { take(target: string, section?: string): Promise<string>; /** One block as a canvas, for the wave over it. */ block(id: string): Promise<HTMLCanvasElement>; measure(): string };
    /** The distortion wave over a block the assistant is changing (studio-canvas-wave.js). */
    wave?: { start(el: Element, id: string): { /** Resolves once the block is covered. */ covered: Promise<void>; move(el: Element): void; end(): void } };
    /** Layout numbers of a reference build (studio-canvas-structure.js). */
    structure?: { page(): string; phone(): string };
  }
}

declare global {
  /** A kit host that carries its open surface and the anchoring cleanup as expandos. */
  type FluteKitAnchored = HTMLElement & { _pos?: (() => void) | null; _popoverEl?: HTMLElement | null; _pickerRoot?: HTMLElement };

  /** Chunks of kit/controls.js (kit/controls-*.js), composed by the entrypoint into UIKitControls. */
  interface FluteKitControlsParts {
    core?: {
      closest(target: EventTarget | null | undefined, selector: string): HTMLElement | null;
      one(root: ParentNode, selector: string): HTMLElement | null;
      all(root: ParentNode, selector: string): HTMLElement[];
      /** Matches that are neither `disabled` nor `aria-disabled`. */
      enabled(root: ParentNode, selector: string): HTMLElement[];
      /** Matches under `root` (the document when omitted), `root` itself included. */
      scopes(root: ParentNode | null | undefined, selector: string): HTMLElement[];
      replaceInputs(root: Element | null, name: string | undefined, values: string[], multiple: boolean): void;
      motion(parts: Element[], attr: string, done?: () => void): void;
    };
    groups?: {
      init(root?: ParentNode | null): void;
      removeClick(event: MouseEvent): boolean;
      click(event: MouseEvent): boolean;
      keydown(event: KeyboardEvent): boolean;
      selectToggle(button: HTMLButtonElement): void;
      selectTag(tag: HTMLElement): void;
    };
    fields?: { init(root?: ParentNode | null): void };
    states?: { init(root?: ParentNode | null): void };
    disclosure?: { init(root?: ParentNode | null): void; blockedClick(event: MouseEvent): boolean; blockedKey(event: KeyboardEvent): boolean };
    menu?: {
      itemClick(event: MouseEvent): boolean;
      triggerClick(event: MouseEvent): boolean;
      dismiss(target: EventTarget | null): void;
      keydown(event: KeyboardEvent): boolean;
      open(menu: HTMLElement | null, focusLast?: boolean): void;
      close(menu: HTMLElement | null, restore?: boolean): void;
    };
    calendar?: {
      navClick(event: MouseEvent): boolean;
      /** The calendar a day was picked in, for the date picker to mirror. */
      cellClick(event: MouseEvent): HTMLElement | null;
      yearKeydown(event: KeyboardEvent): boolean;
      cellKeydown(event: KeyboardEvent): HTMLElement | null;
      render(root: HTMLElement, month: Date): void;
      selectCalendar(cell: HTMLElement): void;
      selectRange(cell: HTMLElement): void;
    };
    datePicker?: {
      triggerClick(event: MouseEvent): boolean;
      dismiss(target: EventTarget | null): void;
      escape(event: KeyboardEvent): boolean;
      sync(calendar: HTMLElement): void;
    };
    table?: boolean;
    /** Relative time, copyable values and the duration field. */
    data?: { init(root?: ParentNode | null): void; click(event: MouseEvent): boolean };
    ready?: boolean;
  }

  /** Chunks of kit/color.js (kit/color-*.js), composed by the entrypoint into UIKitColor. */
  interface FluteKitColorParts {
    model?: {
      closest(target: EventTarget | null | undefined, selector: string): FluteKitAnchored | null;
      one(root: ParentNode, selector: string): HTMLElement | null;
      all(root: ParentNode, selector: string): HTMLElement[];
      clamp(value: unknown, min: number, max: number): number;
      /** `#rrggbb` in lower case, or null when the text is not a 3/6-digit hex colour. */
      hex(value: unknown): string | null;
      /** The picker or field a nested area/slider/swatch list writes into. */
      owner(root: FluteKitAnchored): FluteKitAnchored;
      setColor(root: FluteKitAnchored, value: unknown, notify?: boolean): boolean;
      setArea(root: FluteKitAnchored, saturation: unknown, lightness: unknown, notify?: boolean): void;
      setSlider(root: FluteKitAnchored, value: unknown, notify?: boolean): void;
      syncSwatches(root: ParentNode): void;
    };
    popover?: boolean;
    input?: boolean;
    ready?: boolean;
  }
}

/** One address of `<x-server-connect>` (`Flute\\Core\\Servers\\ConnectAddresses::of()`). */
interface FluteConnectAddress {
    address: string;
    label?: string;
    countries?: string[];
    check?: string;
    primary?: boolean;
}

declare global {
  /** What the admin runtime reads off window.FluteUI (Template/Resources/js/flute-ui.js). */
  interface FluteUIRuntime {
    toasts?: { show(toast: { message: string; type: string }): void };
    applyTriggerHeader?(header: string | null, surface?: string): void;
    applyToastHeader?(header: string | null): void;
    showDebugException?(html: string): void;
    confirm?(message: string, el: Element | null, proceed: () => void): boolean | void;
    __version?: number;
    dispatch?(surface: string, action: string, data?: Record<string, any>, csrf?: string, retried?: boolean): Promise<Response>;
    applyFormErrors?(payload: { errors?: Record<string, string | string[]> }, event?: Event): void;
  }

  /** A surface open request (admin-tables-surface.js): `id` is the surface, `record` the row PK, the rest ride as query params. */
  interface FluteAdminSurfacePayload {
    id?: string | null;
    record?: string | null;
    type?: string;
    url?: string;
    title?: string;
    [param: string]: string | number | boolean | null | undefined;
  }

  /** Helpers shared by the admin-tables-*.js chunks; admin-tables-boot.js wires them. */
  interface FluteAdminTablesNs {
    ui(): FluteUIRuntime | null;
    csrf(): string;
    base(path: string): string;
    safe(fn: unknown, root?: unknown): void;
    enhance(root: Element | Document | DocumentFragment | null | undefined): void;
    teardown(root: Element | Document | DocumentFragment | null | undefined): void;
    toastError(message?: string | null): void;
    fetchWithTimeout(url: string, options?: RequestInit, ms?: number): Promise<Response>;
    headerHasToast(response: Response): boolean;
    l10n(key: string, fallback: string): string;
    boostBar(delta: number): void;
    hydrateScanZones(root?: Partial<ParentNode> | null): void;
    loadScanZone(zone: Element): void;
    hydrateLiveMetrics(root?: Partial<ParentNode> | null): void;
    hydrateConsoles(root?: Partial<ParentNode> | null): void;
    initConsoleEcho(): void;
    applyReactive(root?: ParentNode | null): void;
    initReactive(): void;
    settleConfirm(value: boolean): void;
    fluteConfirm(message?: string | null, okLabel?: string | null, tone?: string | null, title?: string | null, cancelLabel?: string | null): Promise<boolean>;
    closeAdminSurface(): void;
    toggleRowExpansion(opener: Element): Promise<void> | undefined;
    refreshAdminSurface(): void;
    openAdminSurface(payload: FluteAdminSurfacePayload): Promise<void> | undefined;
    openSurface(surfaceId: string, rowId?: string | null): void;
    initSurfaceEvents(): void;
    initSurfaceDismiss(): void;
    shellNavigate(url: string, push?: boolean): void;
    postAction(name: string, params?: Record<string, string | string[]>): Promise<unknown>;
    initRowDispatch(): void;
    initFormSubmit(): void;
    initShellNav(): void;
    reloadComponent(id: string | null, params?: Record<string, unknown>): void;
    listTabsTarget(link: Element): string | null;
    selectedIds(root: ParentNode): string[];
    tableRoot(el: Element): Element | Document;
    refreshBulkBar(root: ParentNode): void;
    clearSelection(root: ParentNode): void;
    initSelection(): void;
    initListNav(): void;
    initComponentReload(): void;
    initUploads(): void;
    initCopyButtons(): void;
    initCopyText(): void;
    initToasts(): void;
    initTabs(): void;
    initStrips(): void;
    activateTabFromHash(): void;
    initGroups(): void;
    initChrome(): void;
    initResize(): void;
    measureTables(): void;
  }
}

declare global {
  /** One live status poll of a server card (`[data-live-url]`, admin-tables-live.js). */
  interface FluteLiveStatus {
    success?: boolean;
    online?: boolean;
    players?: number | null;
    maxPlayers?: number;
    uptime?: number;
    tps?: number | null;
    map?: string;
    mapImage?: string;
    panel?: { state?: string; cpu?: number; memory?: number; memoryLimit?: number; disk?: number; uptime?: number };
  }

  /** A tab thumb / hover plate and the box it last stood on (admin-tables-tabs.js). */
  type FluteTabInk = HTMLElement & { _inkBox?: { x: number; y: number; w: number; h: number } | null };

  /** A `.flute-when` group mid-animation (admin-tables-reactive.js). */
  type FluteWhenGroup = HTMLElement & { _whenAnim?: Animation | null };
  /** A native select the admin select widget mounted on. */
  type FluteMountedSelect = HTMLSelectElement & { _fluteSel?: { setDisabled(disabled: boolean): void } };

  /** The console credential behind `[data-console-ws]` (admin-tables-console.js). */
  interface FluteConsoleToken {
    success?: boolean;
    mode?: 'rcon' | 'link' | 'poll' | 'none' | string;
    url?: string;
    socket?: string;
    token?: string;
  }
}

declare global {
  /** One row of the composer autocomplete (shell-ai-menu.js). */
  interface FluteAIMenuItem { insert: string; icon: string; name: string; desc: string; title: string }
  interface FluteAIMenuOptions {
    panel: Element;
    input: HTMLTextAreaElement;
    T: NonNullable<Window['FluteAIL10n']>;
    pageTitle: () => string;
    autosize: () => void;
  }
  interface FluteAIMenuApi { handleKey(e: KeyboardEvent): boolean; close(): void }
  /** Openers of an empty dialog (shell-ai-starters.js): labels are group key => name, plus `hint`. */
  interface FluteAIStartersDeps { host: HTMLElement; bank: HTMLTemplateElement; labels: Record<string, string>; pageIdeas: () => string[] }
  interface FluteAIStartersApi { render(): void }
  /** The AI screen's model layer: it outlives a mount, so navigation keeps the archive and the attention state (admin-ai.js). */
  interface FluteAIModel {
    store: FluteAIStoreApi | null;
    attention: FluteAIAttentionApi | null;
    archiveLoaded: boolean;
    asideNudged: boolean;
  }
  type FluteAIL10nTable = NonNullable<Window['FluteAIL10n']>;
  interface FluteAIPlanDeps { app: Element; input: HTMLTextAreaElement; T: FluteAIL10nTable; store: FluteAIStoreApi; on: FluteAIOn }
  interface FluteAIPlanApi { fetch(fresh?: boolean): void; limitOver(): boolean }
  interface FluteAIRailDeps {
    app: Element;
    T: FluteAIL10nTable;
    store: FluteAIStoreApi;
    model: { archiveLoaded: boolean };
    parts: { clear(el: Element): void };
    on: FluteAIOn;
    newLabel: string;
    selectDialog: (id: string, then?: () => void) => void;
    deleteDialog: (id: string) => void;
    closePops: (except: Element | null) => void;
  }
  interface FluteAIRailApi { renderChrome(): void; renderList(): void; renderTitle(): void }
  interface FluteAISchedDeps {
    app: Element;
    T: FluteAIL10nTable;
    parts: FluteAIPartsKit;
    on: FluteAIOn;
    selectDialog: (id: string, then?: () => void) => void;
    attachRun: (runId: string, dialog: string) => void;
  }
  interface FluteAISchedApi { open(): void; close(): void }
  interface FluteAIComposerDeps {
    app: Element;
    input: HTMLTextAreaElement;
    send: Element;
    T: FluteAIL10nTable;
    store: FluteAIStoreApi;
    parts: FluteAIPartsKit;
    on: FluteAIOn;
    thread: { follow(stick: boolean): void; appendBubble(m: FluteAIMsg, animate: boolean): void; connectNote(): void; hideHero(): void; applyRewrite(): void };
    plan: { limitOver(): boolean };
    attention: FluteAIAttentionApi;
    transport: FluteAINextDeps['transport'];
    startReply: (text: string) => void;
    cancelStream: (discard: boolean) => void;
    renderChrome: () => void;
  }
  interface FluteAINextDeps {
    app: Element;
    input: HTMLTextAreaElement;
    on: FluteAIOn;
    store: FluteAIStoreApi;
    transport: { get(): { suggest?(tail: { user: string; answer: string }): Promise<string> } | null };
    idle: () => boolean;
  }
  interface FluteAINextApi {
    sync(): void;
    handleKey(e: KeyboardEvent): boolean;
    request(msg: FluteAIMsg): void;
  }
  interface FluteAIQueueDeps<I> {
    host: HTMLElement | null;
    T: FluteAIL10nTable;
    label: (item: I) => string;
    interrupt: () => void;
  }
  interface FluteAIQueueApi<I> {
    /** The send button's label while a draft would join the queue. */
    addLabel: string;
    push(item: I): void;
    /** Puts the item first and calls `interrupt`. */
    now(item: I): void;
    /** Asked once per ended run: false keeps the rows waiting (the user stopped the run and no row asked for it). */
    resumes(stopped: boolean): boolean;
    shift(): I | undefined;
    size(): number;
    clear(): void;
  }
  interface FluteAIComposerApi {
    offerNext(msg: FluteAIMsg): void;
    autosize(): void;
    syncSend(): void;
    setBusy(on: boolean): void;
    submit(now?: boolean): void;
    pushUserMessage(text: string): void;
    clearQueue(): void;
    processQueue(stopped?: boolean): void;
    buildRequest(message: string): FluteAIRequest;
    perm(): string;
  }
  interface FluteAIRunDeps {
    app: Element;
    T: FluteAIL10nTable;
    MD: NonNullable<Window['FluteAIMarkdown']>;
    store: FluteAIStoreApi;
    parts: NonNullable<Window['FluteAIParts']>;
    attention: FluteAIAttentionApi;
    aside: FluteAIAsideApi;
    thread: NonNullable<Window['FluteAIThread']>;
    transport: NonNullable<Window['FluteAITransport']>;
    setBusy: (on: boolean) => void;
    processQueue: (stopped?: boolean) => void;
    buildRequest: (message: string) => FluteAIRequest;
    offerNext: (msg: FluteAIMsg) => void;
    perm: () => string;
    renderChrome: () => void;
    renderMessages: () => void;
    selectDialog: (id: string, then?: () => void) => void;
    alive: () => boolean;
  }
  interface FluteAIRunApi {
    start(message: string, variantBase?: FluteAIMsg | null, resume?: { run: string; seq?: number; dialog?: string }): void;
    cancel(discard: boolean): void;
    attach(runId: string, dialog?: string): void;
    detach(): void;
    resumeRuns(): void;
    isRunning(): boolean;
  }
  interface FluteAIRunEventsDeps {
    T: FluteAIL10nTable;
    MD: NonNullable<Window['FluteAIMarkdown']>;
    parts: NonNullable<Window['FluteAIParts']>;
    store: FluteAIStoreApi;
    aside: FluteAIAsideApi;
    attention: FluteAIAttentionApi;
    compactNote: (el: Element) => void;
    perm: () => string;
  }
  /** A subagent's row in the run panel. */
  interface FluteAIAsideRow { row: HTMLElement; line: HTMLElement; steps: HTMLElement }
  /** The run panel (shell-ai-aside.js). */
  interface FluteAIAsideApi {
    isOpen(): boolean;
    toggle(force?: boolean): void;
    sync(): void;
    row(id: string, title?: string, task?: string): FluteAIAsideRow | null;
    setRow(ref: FluteAIAsideRow | null, status: string, line?: string): void;
    artifact(node: Element | null, title?: string): void;
    clearArtifacts(): void;
    live(node: Node): void;
    clearLive(): void;
  }
  /** One server run as {base}/runs lists it (shell-ai-run.js). */
  interface FluteAIRunInfo {
    run: string;
    status: 'running' | 'queued' | 'done' | 'error' | string;
    stale?: boolean;
    dialog?: string;
    title?: string;
    error?: string;
    detail?: string;
  }
  /** Shared helpers of shell-ai-parts.js that the screen modules call. */
  interface FluteAIPartsKit {
    ICONS: Record<string, string>;
    clear(el: Element): void;
    toolButton(cls: string, label: string, icon: string): HTMLButtonElement;
    iconButton(cls: string, label: string, name: string, fallbackPath?: string): HTMLButtonElement;
  }
  /** What a run starts from (shell-ai-composer.js buildRequest). */
  interface FluteAIRequest {
    message: string;
    mode: string;
    permission: string;
    dialog: string | null;
    context: { page: string; path?: string; attachments?: Array<Record<string, string>> };
    history: FluteAIMsg[];
    action?: string;
    input?: { request: string; page: string };
    unlimited?: boolean;
    /** 'normal' asks the gateway for the usual route even with fast answers on offer. */
    speed?: 'normal';
    images?: unknown;
  }
  /** A widget action button: a panel link, a composer prompt or an admin surface (shell-ai-widgets.js). */
  interface FluteAIWidgetAction { label: string; href?: string; prompt?: string; surface?: string; params?: Record<string, string> }
  /** A tool result drawn as UI; every cell and tile value arrives as text. */
  interface FluteAIWidget {
    type?: 'table' | 'chart' | 'stats' | string;
    title?: string;
    total?: number;
    columns?: Array<{ key: string; label?: string; align?: string }>;
    rows?: Array<Record<string, string>>;
    tiles?: Array<{ label: string; value: string; hint?: string; tone?: string }>;
    actions?: FluteAIWidgetAction[];
    [key: string]: unknown;
  }
  /** The AI screen's listener binder: every binding is undone when the screen unmounts (admin-ai.js). */
  type FluteAIOn = <E extends Event>(target: EventTarget, type: string, handler: (e: E) => void, options?: boolean | AddEventListenerOptions) => void;
  /** One scheduled task row from {base}/schedules (shell-ai-sched.js). */
  interface FluteAISchedRow {
    id: number | string;
    title: string;
    prompt?: string;
    frequency: string;
    nextLabel?: string;
    atMinute?: number;
    weekday?: number;
    access?: string;
    enabled: boolean;
    lastRun?: unknown;
    dialog: string;
  }
  /** The /usage answer: plan, quota state and cabinet links (shell-ai-plan.js). */
  interface FluteAIPlanInfo {
    state?: 'ok' | 'off' | 'no_key' | 'invalid' | string;
    status?: string;
    plan?: string;
    detail?: string;
    limit?: 'warn' | 'exhausted' | 'unavailable' | 'frozen' | string;
    usagePct?: number;
    exhausted?: boolean;
    renews?: string;
    expires?: string;
    estimate?: { page_builds?: number; short_tasks?: number };
    byok?: boolean;
    change?: string;
    manage?: string;
    subscribe?: string;
    topup?: string;
    /** Fast answers on offer: bought for the period, or the share of this month's free ones left. */
    fast?: { bought: boolean; leftPct?: number | null } | null;
  }
  /** One block of an assistant reply (`t` is its kind: text, changes, sources, …). */
  interface FluteAIPart { t: string; text?: string; mid?: boolean; [key: string]: unknown }
  /** A regenerated reply kept as a switchable version, with its feedback. */
  interface FluteAIVariant { parts: FluteAIPart[]; fb?: string | null }
  interface FluteAIMsg {
    role: string;
    text?: string;
    /** The admin's likely next message, kept on the answer the dialog ends on. */
    next?: string;
    parts?: FluteAIPart[];
    vs?: FluteAIVariant[];
    cur?: number;
    fb?: string | null;
    [key: string]: unknown;
  }
  /** One dialog as the store keeps it; `lazy` ones are listed without their history. */
  interface FluteAIDialog {
    id: string;
    msgs: FluteAIMsg[];
    name?: string;
    sum?: { text?: string; upto?: number };
    forkOf?: string;
    pin?: number;
    lazy?: boolean;
    n?: number;
    title?: string;
    ts?: number;
    waiting?: Array<() => void>;
  }
  interface FluteAISnapshot { dialogs?: FluteAIDialog[]; tabs?: string[]; active?: string | null }
  /** The server-backed dialog store (shell-ai-store.js). */
  interface FluteAIStoreApi {
    fork(src: FluteAIDialog | null, upto: number): FluteAIDialog | null;
    openTabs(): string[];
    openTab(id: string | null, after?: string): void;
    closeTab(id: string): string | null;
    addVariant(msg: FluteAIMsg, parts: FluteAIPart[]): void;
    getFb(msg: FluteAIMsg): string | null;
    setFb(msg: FluteAIMsg, value: string | null): void;
    touch(d: FluteAIDialog): void;
    load(done?: () => void): void;
    save(): void;
    all(): FluteAIDialog[];
    togglePin(id: string): boolean;
    active(): FluteAIDialog | null;
    activeId(): string | null;
    byId(id: string | null): FluteAIDialog | null;
    ensureActive(): FluteAIDialog;
    hydrate(id: string | null, done?: () => void): void;
    setActive(id: string | null): void;
    remove(id: string): boolean;
    title(d: FluteAIDialog): string;
    trim40(s: string | null | undefined): string;
    msgParts(msg: FluteAIMsg | null | undefined): FluteAIPart[];
    msgText(msg: FluteAIMsg | null | undefined): string;
  }
  /** Approval attention (shell-ai-attention.js); the page falls back to a no-op request/release. */
  interface FluteAIAttentionApi {
    request(): void;
    release(): void;
    announce?(body: string, opts?: { quiet?: boolean }): void;
    ask?(): void;
  }
}
