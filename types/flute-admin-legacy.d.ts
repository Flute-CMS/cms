// Admin legacy runtime: select/*.js + select.js, tabs/*.js + tabs.js, script/*.js + script.js, modals/*.js + modals.js
// (app/Core/Modules/Admin/Resources/assets/js). Tabs, script and modals chunks share the global scope; select chunks share window.__fluteAdminSelect.

declare global {
  /** One option of the admin select: from an <option>, its data-data JSON or the async search JSON. */
  interface FluteAdminSelOption {
    value: string;
    label: string;
    disabled?: boolean;
    html?: string;
    itemHtml?: string;
    icon?: string;
    image?: string;
    description?: string;
    group?: string;
    data?: unknown;
    _create?: boolean;
  }

  type FluteAdminSelectEl = HTMLSelectElement & {
    _fluteSel?: FluteAdminSel | null;
    _dispatchingSyntheticChange?: boolean;
  };

  interface FluteAdminSelLazy {
    pageSize?: number;
    searchParam?: string;
    pageParam?: string;
    headers?: Record<string, string>;
    /** The search endpoint's JSON: an array or `{data: [...]}` of rows the server shapes. */
    transformResponse?: (json: any) => FluteAdminSelOption[];
  }

  interface FluteAdminSelAsyncConfig {
    source: string;
    lazy: FluteAdminSelLazy;
  }

  interface FluteAdminSel {
    select: FluteAdminSelectEl;
    manager: FluteAdminSelectManager;
    open: boolean;
    highlight: number;
    options: FluteAdminSelOption[];
    filter: string;
    asyncPage: number;
    asyncLoading: boolean;
    asyncDone: boolean;
    _debounce: ReturnType<typeof setTimeout> | null;
    _silent: boolean;
    multiple: boolean;
    disabled: boolean;
    searchable: boolean;
    clearable: boolean;
    placeholder: string;
    async: boolean;
    creatable: boolean;
    maxItems: number;
    required: boolean;
    _guard?: MutationObserver | null;
    root: HTMLElement;
    trigger: HTMLElement;
    labelEl: HTMLElement;
    tagsEl: HTMLElement;
    clearBtn: HTMLElement;
    drop: HTMLElement;
    searchWrap: HTMLElement;
    search: HTMLInputElement;
    list: HTMLElement;
    empty: HTMLElement;
    _onDoc: (e: Event) => void;
    _onReposition: () => void;
    _onDocKey: (e: KeyboardEvent) => void;
    _onNativeChange: () => void;
    _onFormSubmit: (e: Event) => void;
    _typeTimer?: ReturnType<typeof setTimeout>;
    _typed?: string;
    _listRendered?: boolean;
    _hideTimer?: ReturnType<typeof setTimeout> | null;
    _asyncSeq?: number;

    _readOptionsFromSelect(): void;
    _build(): void;
    _bind(): void;
    _typeahead(ch: string): void;
    _onKey(e: KeyboardEvent): void;
    _focusTrigger(): void;
    _selectedValues(): string[];
    _setNative(values: string[]): void;
    _syncFromSelect(): void;
    _visibleOptions(): FluteAdminSelOption[];
    _renderList(): void;
    _paintHighlight(noReveal?: boolean): void;
    _choose(opt: FluteAdminSelOption): void;
    clear(): void;
    setValue(value: unknown, silent?: boolean): void;
    getValue(): string | string[];
    _iconNode(icon: string): HTMLElement;
    _metaFor(value: string): FluteAdminSelOption | null;
    _paint(): void;
    _emitChange(): void;
    toggle(): void;
    _themeDrop(drop?: HTMLElement | null, attrsOnly?: boolean): void;
    _showDropSurface(): void;
    _hideDropSurface(): void;
    show(instant?: boolean): void;
    hide(): void;
    _place(): void;
    _loadAsync(query: string, append?: boolean): void;
    setDisabled(on: boolean): void;
    destroy(): void;
  }

  interface FluteAdminSelCtor {
    new (select: FluteAdminSelectEl, manager: FluteAdminSelectManager): FluteAdminSel;
    prototype: FluteAdminSel;
    /** Above the admin surface stack. */
    DROP_Z: string;
    seq: number;
  }

  interface FluteAdminSelectManager {
    instances: Map<FluteAdminSelectEl, FluteAdminSel>;
    _swapping: boolean;
    _fluteNative?: boolean;
    cleanup(): void;
    init(root?: ParentNode | null): void;
    getSelectElements(root: ParentNode | null | undefined): FluteAdminSelectEl[];
    resolvePlaceholder(select: FluteAdminSelectEl): string;
    getEnableSearch(select: FluteAdminSelectEl): boolean;
    isAllowEmpty(select: FluteAdminSelectEl): boolean;
    collectRichOptions(select: FluteAdminSelectEl): FluteAdminSelOption[];
    getAsyncConfig(select: FluteAdminSelectEl): FluteAdminSelAsyncConfig;
    destroyInstance(select: FluteAdminSelectEl): void;
    getInstance(select: FluteAdminSelectEl): FluteAdminSel | null;
    get(select: FluteAdminSelectEl): FluteAdminSel | null;
    destroy(): void;
  }

  /** What select/core.js and select/manager.js hand to the other select chunks. */
  interface FluteAdminSelectNs {
    qs(el: ParentNode, sel: string): Element | null;
    qsa: {
      <K extends keyof HTMLElementTagNameMap>(el: ParentNode, sel: K): HTMLElementTagNameMap[K][];
      (el: ParentNode, sel: string): HTMLElement[];
    };
    cleanHtml(html: unknown): string;
    el<K extends keyof HTMLElementTagNameMap>(tag: K, cls?: string | null, html?: string | null): HTMLElementTagNameMap[K];
    t(key: string, fallback?: string): string;
    hideNative(select: HTMLSelectElement): void;
    ICON_CHEV: string;
    ICON_X: string;
    ICON_SEARCH: string;
    FluteSel: FluteAdminSelCtor;
    SelectManager: new () => FluteAdminSelectManager;
  }

  /** The A11yDialog instance as modals/*.js use it, internals included. */
  interface FluteAdminDialog {
    show(): void;
    hide(): void;
    on(type: string, fn: () => void): unknown;
    handleTriggerClicks?: EventListener;
    shown?: boolean;
  }

  interface FluteAdminDragHandlers {
    dragStart: (e: MouseEvent | TouchEvent) => void;
    dragging: (e: MouseEvent | TouchEvent) => void;
    dragEnd: () => void;
    keydown: (event: KeyboardEvent) => void;
  }

  /** A `.modal` / `.right_sidebar` with the state modals/*.js keep on it. */
  type FluteAdminModal = HTMLElement & {
    dialogInstance?: FluteAdminDialog | null;
    _heightReady?: boolean;
    _focusTrapBound?: boolean;
    _dragHandlers?: FluteAdminDragHandlers;
    _observer?: MutationObserver;
    _resizeHandler?: () => void;
    _removalObserver?: MutationObserver;
    _startHeightVh?: number;
    _maxHeightVh?: number;
    _closingBottomSheet?: boolean;
  };

  /** Where script/dropdowns.js portalled a menu from, to put it back. */
  interface FluteAdminDropdownState {
    originalParent: ParentNode | null;
    nextSibling: ChildNode | null;
    ownerZIndexEl: HTMLElement | null;
    prevOwnerZIndex: string | null;
  }

  /** A tab marker or hover ghost that remembers the box it was last parked on. */
  type FluteAdminTabInk = HTMLElement & { _inkBox?: FluteAdminTabBox | null };

  interface FluteAdminTabBox {
    x: number;
    y: number;
    w: number;
    h: number;
  }

  type FluteAdminTabsContainer = HTMLElement & { _stickyActive?: boolean };


  /** The `detail` of an htmx event, the members the legacy admin scripts read or set. */
  interface FluteAdminHtmxDetail {
    elt?: HTMLElement;
    target?: HTMLElement;
    xhr: XMLHttpRequest & { __fluteToastsRead?: boolean };
    serverResponse?: unknown;
    shouldSwap?: boolean;
    isError?: boolean;
    headers: Record<string, string>;
  }

  type FluteAdminHtmxEvent = CustomEvent<FluteAdminHtmxDetail>;

  interface Window {
    __fluteAdminSelect?: FluteAdminSelectNs;
  }
}

export {};
