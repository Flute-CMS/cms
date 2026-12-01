// The UI kit's toast, menu and tabs chunks, media library and icon picker.
export {};

declare global {
  /** One action of a toast: a link, a callback, or a wire action posted by the page. */
  interface FluteToastAction {
    label?: string;
    text?: string;
    href?: string;
    callback?: (event: Event, card: Element) => unknown;
    dismiss?: boolean;
    wire?: { surface?: string; action?: string; params?: Record<string, unknown> };
  }

  /** What callers pass to ToastKit.show / update (also the server's `X-Toasts` items). */
  interface FluteToastInput {
    message?: string;
    title?: string;
    description?: string;
    type?: string;
    variant?: string;
    placement?: string;
    position?: { x?: string; y?: string };
    duration?: number | string | null;
    action?: FluteToastAction | string;
    actions?: FluteToastAction[];
    actionCallback?: (event: Event, card: Element) => unknown;
    icon?: boolean;
    className?: string;
    events?: FluteToastEvents;
    id?: string | number;
    dismissible?: boolean;
    _once?: string;
    __normalized?: boolean;
  }

  /** Handlers by event name: a function, or the name of a page's own global function. */
  interface FluteToastEvents {
    click?: unknown;
    dismiss?: unknown;
  }

  /** Options after normalisation: every field has its final shape. */
  interface FluteToastOptions {
    id: string | null;
    variant: string;
    placement: string;
    title: string | undefined;
    description: string | undefined;
    action: FluteToastAction | null;
    actions: FluteToastAction[];
    actionCallback: FluteToastInput["actionCallback"];
    icon: boolean | undefined;
    className: string | undefined;
    events: FluteToastEvents;
    duration: number;
    dismissible: boolean;
    __normalized?: boolean;
  }

  type FluteToastCard = HTMLElement & {
    _toastOptions?: FluteToastOptions;
    _toastAction?: HTMLElement;
    _toastClose?: HTMLElement;
    _dismiss?: () => void;
    on?: (name: string, fn: (...args: any[]) => void) => FluteToastCard;
  };
  type FluteToastActionEl = HTMLElement & { _toastActionIndex?: number };

  type FluteToastRegion = HTMLElement & {
    _toasts: FluteToastRecord[];
    _hover?: boolean;
    _focus?: boolean;
    _expanded?: boolean;
  };

  interface FluteToastRecord {
    el: FluteToastCard;
    region: FluteToastRegion;
    options: FluteToastOptions;
    key: string;
    count: number;
    timer: number | null;
    remain: number;
    started: number;
    height: number;
    entering: boolean;
    dismissed: boolean;
    born: number;
    listeners: Array<(el: FluteToastCard) => void>;
  }

  /** What kit/toast-card.js and kit/toast-stack.js hand to the kit/toast.js entry. */
  interface FluteKitToastParts {
    card?: {
      normalize(input: FluteToastInput | string | null | undefined): FluteToastOptions;
      create(input: FluteToastInput | FluteToastOptions | string | null | undefined): FluteToastCard;
      safeHref(href: unknown): string | null;
      handlerOf(h: unknown): ((...args: any[]) => unknown) | null;
      present(v: unknown): boolean;
      now(): number;
      raf(fn: FrameRequestCallback): unknown;
    };
    stack?: {
      regions: Record<string, FluteToastRegion>;
      placeAll(reshow: boolean): void;
      live(region: FluteToastRegion): FluteToastRecord[];
      measure(rec: FluteToastRecord): void;
      layout(region: FluteToastRegion): void;
      syncTimers(region: FluteToastRegion): void;
      recordOf(target: unknown): FluteToastRecord | null;
      dismiss(rec: FluteToastRecord | null | undefined): void;
      update(target: unknown, input: FluteToastInput | string): FluteToastCard | null;
      show(input: FluteToastInput | string): FluteToastCard | null;
      promise<T>(p: T, messages?: FluteToastPromiseMessages): T;
      EXIT_MS: number;
    };
  }

  interface FluteToastPromiseMessages {
    loading?: string;
    success?: string | ((value: unknown) => string);
    error?: string | ((value: unknown) => string);
  }

  type FluteKitPosition = NonNullable<Window["FlutePosition"]>;

  /** What FlutePosition.anchor reads from its `opts`. */
  interface FluteKitAnchorOptions {
    placement?: string;
    offset?: number | null;
    keepPosition?: boolean;
    matchWidth?: boolean;
    setPlacement?: boolean;
    important?: boolean;
    /** Called instead of a placement once the reference has left the page. */
    onDetach?: () => void;
  }


  /** A [data-dropdown] menu and the properties the kit keeps on it while open. */
  type FluteMenuEl = HTMLElement & {
    _pos?: (() => void) | null;
    _homeParent?: (Node & ParentNode) | null;
    _homeNext?: ChildNode | null;
  };
  /** A [data-menu-submenu] popover, tied to its wrap while open. */
  type FluteSubmenuEl = FluteMenuEl & { _wrap?: FluteSubmenuWrap };
  type FluteSubmenuWrap = HTMLElement & { _sub?: FluteSubmenuEl };

  /** What kit/menu-*.js chunks hand to the kit/menu.js entry. */
  interface FluteKitMenuParts {
    core?: {
      closest(event: Event, selector: string): HTMLElement | null;
      items(menu: ParentNode): HTMLElement[];
      init(root?: ParentNode | null): void;
      press(selector: string, toggle: (trigger: HTMLElement) => void): () => boolean;
      motion(parts: (Element | null)[], attr: string, done?: () => void): void;
      clearMotion(menu: HTMLElement): void;
      isShown(el: HTMLElement): boolean;
      isOpen(menu: HTMLElement): boolean;
      lockScroll(): void;
      focus(menu: ParentNode, index: number): void;
      rove(menu: ParentNode, key: string): void;
      typeahead(menu: ParentNode, key: string): void;
      menuFor(trigger: Element): FluteMenuEl | null;
      triggerFor(menu: Element): HTMLElement | null;
    };
    submenu?: {
      openSubs: FluteSubmenuEl[];
      subOf(trigger: Element): FluteSubmenuEl | null;
      subTrigger(sub: FluteSubmenuEl): HTMLElement | null;
      subItems(sub: FluteSubmenuEl): HTMLElement[];
      closeSubmenu(sub: FluteSubmenuEl | null): void;
      closeSubmenusIn(scope: Element | null): void;
      openSubmenu(trigger: Element): FluteSubmenuEl | null;
    };
    popover?: {
      open(trigger: HTMLElement): void;
      close(menu: FluteMenuEl | null, immediate?: boolean): void;
    };
  }

  /** A tab panel and the loading marks kit/tabs*.js keep in its dataset. */
  interface FluteKitTabsParts {
    panels?: {
      direction(key: string): number;
      nextEnabled(disabled: boolean[], index: number, step: number): [number, number];
      shouldLoad(reloadable: boolean, loaded: boolean, inFlight?: boolean): boolean;
      candidates(scope: ParentNode | null | undefined, selector: string): HTMLElement[];
      resolvePanel(root: HTMLElement, id: string): HTMLElement | null;
      positionIndicator(root: Element, instant?: boolean): void;
      scrollTabs(button: HTMLElement): void;
      loadPanel(root: HTMLElement, tab: HTMLElement, background?: boolean): unknown;
      queuePrefetch(root: HTMLElement): void;
      ownTabs(root: HTMLElement): HTMLElement[];
      morphPanels(root: HTMLElement, switchPanels: () => void): void;
    };
    listbox?: {
      bindListbox(root: HTMLElement): void;
    };
  }


  /** The JSON config ui::partials.media-library prints into #flute-media-config. */
  interface FluteMediaConfig {
    urls: Record<string, string>;
    text: Record<string, string>;
    types: Record<string, string[]>;
    uploadExt: string[];
    csrf?: string;
    locale?: string;
    svgMax: number;
    /** The library folder (`assets/uploads`): a picture elsewhere is not one of its files. */
    root?: string;
    maxMb?: number;
    folderDepth?: number;
    canCrop?: boolean;
    cropExt?: string[];
  }

  /** A refused request: the server's message, its status and, for a delete, where the file is used. */
  interface FluteMediaError extends Error {
    status: number;
    usage: string[];
  }

  interface FluteMediaState {
    multiple: boolean;
    accept: string[];
    selected: Map<string, FluteMediaItem>;
    items: Map<string, FluteMediaItem>;
    active: string | null;
    filters: { q: string; type: string; sort: string; usage: string };
    view: string;
    page: number;
    pages: number;
    loading: boolean;
    total: number;
    /** Path of the open folder, '' for the root. */
    folder: string;
  }

  /** `path` is "Parent/Child"; `count` covers the subfolders. */
  interface FluteMediaFolder { path: string; count: number }

  interface FluteMediaFolders {
    move(names: string[], path: string): Promise<void>;
    list(): FluteMediaFolder[];
    closeForm(): boolean;
    refresh(): void;
    load(of: string): Promise<void>;
    drag(e: DragEvent, name: string): void;
  }

  interface FluteMediaFoldersContext {
    host: HTMLElement;
    state: FluteMediaState;
    status(text: string, error?: boolean): void;
    onOpen(): void;
    onMoved(names: string[], path: string): void;
  }

  interface FluteMediaGrid {
    filtered(): boolean;
    load(reset: boolean): Promise<void>;
    select(name: string, mode: "toggle" | "only"): void;
    markAll(): void;
    tile(item: FluteMediaItem): HTMLElement;
    tileOf(name: string): HTMLElement | null;
    dropState(): void;
    insert(item: FluteMediaItem, placeholder?: HTMLElement): HTMLElement;
    update(item: FluteMediaItem): void;
    remove(name: string): void;
    focus(): void;
    destroy(): void;
  }

  interface FluteMediaGridContext {
    host: HTMLElement;
    scroll: HTMLElement;
    state: FluteMediaState;
    onDrag(e: DragEvent, name: string): void;
    onActive(item: FluteMediaItem): void;
    onPick(): void;
    onChange(): void;
    onTotal(n: number): void;
    onUpload(): void;
    onResetFilters(): void;
  }

  interface FluteMediaDetail {
    show(item: FluteMediaItem): void;
    current(): FluteMediaItem | null;
    hide(): void;
  }

  interface FluteMediaDetailContext {
    host: HTMLElement;
    state: FluteMediaState;
    accept: string[];
    status(text: string, error?: boolean): void;
    onUpdated(item: FluteMediaItem): void;
    onDeleted(name: string): void;
    onClose(): void;
    onCrop(item: FluteMediaItem): void;
    folders(): FluteMediaFolder[];
    onMove(name: string, path: string): void;
  }

  interface FluteMediaUploaderContext {
    root: HTMLElement;
    list: HTMLElement;
    grid: FluteMediaGrid;
    accept: string[];
    status(text: string, error?: boolean): void;
    onUploaded(item: FluteMediaItem): void;
    folder(): string;
  }

  interface FluteMediaUploader {
    files(list: FileList | File[]): Promise<void>;
    fromUrl(url: string): Promise<void>;
  }

  /** A crop rectangle in source pixels. */
  interface FluteMediaRect { x: number; y: number; width: number; height: number }

  interface FluteMediaCropContext {
    host: HTMLElement;
    item: FluteMediaItem;
    aspect?: unknown;
    intro?: string;
    cancelLabel?: string;
    onApply(rect: FluteMediaRect): Promise<unknown>;
    onCancel(): void;
  }

  interface FluteMediaFocusContext {
    target: HTMLElement;
    focus: number[] | null;
    onChange(focus: number[] | null): void;
  }

  /**
   * What media-library-*.js chunks share on window.__fluteMedia (globals type it `any`):
   * the core builds the first half, each chunk adds its factory.
   */
  interface FluteMediaRuntime {
    config(): FluteMediaConfig;
    t(key: string, repl?: Record<string, string | number>): string;
    el(tag: string, cls?: string, text?: string): HTMLElement;
    icon(name: string): HTMLElement;
    button(label: string, o?: { icon?: string; cls?: string; title?: string }): HTMLButtonElement;
    api: {
      list(params: Record<string, string | number>, folder?: string): Promise<{ items?: FluteMediaItem[]; pages?: number; total?: number }>;
      item(name: string): Promise<FluteMediaItem>;
      upload(file: File, accept: string[], onProgress?: (fraction: number) => void, folder?: string): Promise<FluteMediaItem>;
      uploadUrl(url: string, accept: string[], folder?: string): Promise<FluteMediaItem>;
      replace(name: string, file: File, onProgress?: (fraction: number) => void): Promise<FluteMediaItem>;
      meta(name: string, alt: string, title: string): Promise<FluteMediaItem>;
      remove(name: string): Promise<unknown>;
      focus(name: string, focus: number[] | null): Promise<FluteMediaItem>;
      folders(of: string): Promise<{ path: string; folders: FluteMediaFolder[] }>;
      folder(action: string, path: string, name: string): Promise<{ path: string; folders: FluteMediaFolder[] }>;
      move(names: string[], folder: string): Promise<{ path: string; folders: FluteMediaFolder[] }>;
      crop(name: string, rect: FluteMediaRect): Promise<FluteMediaItem>;
    };
    fmt: {
      size(bytes: number | undefined): string;
      date(sec: number | undefined): string;
      dims(item: FluteMediaItem | null | undefined): string;
    };
    ext(name: string): string;
    acceptList(accept?: unknown): string[];
    validate(file: File, accept: string[]): string;
    grid?: (ctx: FluteMediaGridContext) => FluteMediaGrid;
    detail?: (ctx: FluteMediaDetailContext) => FluteMediaDetail;
    folders?: (ctx: FluteMediaFoldersContext) => FluteMediaFolders;
    uploader?: (ctx: FluteMediaUploaderContext) => FluteMediaUploader;
    crop?: (ctx: FluteMediaCropContext) => { destroy(): void };
    focus?: (ctx: FluteMediaFocusContext) => { reset(): void };
    ratioOf?: (value: unknown) => number;
    croppable?: (item: FluteMediaItem | null | undefined) => boolean;
  }

  interface Document {
    /** Pure helpers of kit/tabs.js, read by tests. */
    __fluteTabs?: {
      nextEnabled(disabled: boolean[], index: number, step: number): [number, number];
      keyDirection(key: string): number;
      shouldLoad(reloadable: boolean, loaded: boolean, inFlight?: boolean): boolean;
      candidates(scope: ParentNode | null | undefined, selector: string): HTMLElement[];
    };
  }

  type FluteChoiceRoot = HTMLElement & { _choicePos?: (() => void) | null };
  type FluteChoiceOption = HTMLElement & { disabled?: boolean };

  /** Shared by kit/choice-core.js and its entry point kit/choice.js. */
  interface FluteKitChoiceParts {
    core?: {
      at(event: Event): HTMLInputElement;
      closest(event: Event, selector: string): HTMLElement | null;
      roots(scope?: ParentNode | EventTarget | null): FluteChoiceRoot[];
      disabled(root: FluteChoiceRoot): boolean;
      options(root: FluteChoiceRoot): FluteChoiceOption[];
      keyInput(root: FluteChoiceRoot): HTMLInputElement | null;
      expanded(root: FluteChoiceRoot, open: boolean): void;
      active(root: FluteChoiceRoot, option: FluteChoiceOption | null, noReveal?: boolean): void;
      filter(root: FluteChoiceRoot, all?: boolean): FluteChoiceOption[];
      open(root: FluteChoiceRoot, all?: boolean): void;
      close(root: FluteChoiceRoot, restore: boolean): void;
      select(root: FluteChoiceRoot, option: FluteChoiceOption | null | undefined): void;
      move(root: FluteChoiceRoot, key: string): void;
      typeahead(root: FluteChoiceRoot, char: string): void;
      init(scope?: ParentNode | EventTarget | null): void;
    };
    bound?: boolean;
  }

  /** One icon of the picker index. */
  interface FluteIconItem {
    key: string;
    prefix: string;
    style: string;
    base: string;
    words: string[];
  }

  interface FluteIconPack {
    prefix: string;
    name: string;
    styles: string[];
    items: FluteIconItem[];
  }

  interface FluteIconIndex {
    packs: FluteIconPack[];
    byKey: Map<string, FluteIconItem>;
  }

  /** The picker config the `ui::partials.icon-picker` partial prints. */
  interface FluteIconConfig {
    locale?: string;
    urls: Record<string, string>;
    text: Record<string, string>;
    styles: Record<string, string>;
    packStyles: Record<string, Record<string, string>>;
  }

  interface FluteIconSection {
    title?: string;
    note?: string;
    items: FluteIconItem[];
  }

  interface FluteIconGridHooks {
    onActive(item: FluteIconItem | null): void;
    onPick(item: FluteIconItem): void;
    onEscapeUp(): void;
    onType(): void;
  }

  interface FluteIconGrid {
    set(sections: FluteIconSection[], activeKey?: string): void;
    first(): void;
    activeItem(): FluteIconItem | null;
    focus(): void;
    size(): number;
    destroy(): void;
  }

  interface FluteIconPreview {
    el: HTMLElement;
    show(item: FluteIconItem | null): void;
    destroy(): void;
  }

  type FluteIconPickOptions = {
    current?: string;
    package?: string;
    packs?: string[];
    style?: string;
    lockStyle?: boolean;
    removable?: boolean;
    title?: string;
    sample?: string;
    /** The palette class the dialog takes instead of the one read from the page. */
    host?: string;
  };

  /** The namespace the icon-picker-*.js chunks fill in. */
  interface FluteIconsNs {
    config(): FluteIconConfig;
    t(key: string, repl?: Record<string, string | number>): string;
    count(n: number, prefix?: string): string;
    el(tag: string, cls?: string, text?: string): HTMLElement;
    glyph(name: string): HTMLElement;
    styleLabel(prefix: string, style: string): string;
    load(): Promise<FluteIconIndex>;
    pack(prefix: string): FluteIconPack | null;
    item(key: string): FluteIconItem | null;
    itemFor(key: string): FluteIconItem;
    defaultStyle(pack: FluteIconPack | null | undefined): string;
    list(prefix: string, style: string): FluteIconItem[];
    canonical(prefix: string): FluteIconItem[];
    label(item: { base?: string }): string;
    recent(): string[];
    remember(key: string): void;
    svg(key: string): Node | null | false;
    svgMarkup(key: string): string;
    onSvg(fn: (keys: string[]) => void): () => void;
    want(keys: string[]): void;
    svgFor(key: string): Promise<string>;
    ru: Record<string, string[]>;
    en: string[][];
    popular: { names: string[]; brand?: string }[];
    stylePreference: string[];
    styleOrder: string[];
    search(query: string, scope: FluteIconItem[]): FluteIconItem[];
    suggest(query: string): string;
    popularIn(prefix: string, style: string, brands: boolean): FluteIconItem[];
    preview(opts: { sample?: string }): FluteIconPreview;
    grid(scroller: HTMLElement, hooks: FluteIconGridHooks): FluteIconGrid;
  }

  interface Window {
    /** Internal runtime shared by media-library-*.js chunks. */
    __fluteMedia?: FluteMediaRuntime;
    /** @see app/Core/UI/Resources/assets/kit/choice.js */
    __fluteUiKitChoice?: FluteKitChoiceParts;
    /** @see app/Core/UI/Resources/assets/kit/lightbox.js */
    LightboxKit?: {
      open(list: (Element | string)[], at: number, from?: Element): void;
      close(): void;
    };
    /** Labels of the lightbox, by key (ui::partials.lightbox). */
    FluteLightboxL10n?: Record<string, string>;
    /** @see app/Core/UI/Resources/assets/kit/toast.js */
    __fluteUiKitToast?: FluteKitToastParts;
    /** @see app/Core/UI/Resources/assets/kit/menu.js */
    __fluteUiKitMenu?: FluteKitMenuParts;
    /** @see app/Core/UI/Resources/assets/kit/tabs.js */
    __fluteUiKitTabs?: FluteKitTabsParts;
    /** @see app/Core/UI/Resources/assets/icon-picker/icon-picker-data.js */
    __fluteIcons?: Partial<FluteIconsNs>;
  }
}
