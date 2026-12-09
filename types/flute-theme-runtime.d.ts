export {};

declare global {
  /** The members of an htmx event's `detail` the theme runtime reads or sets. */
  interface FluteThemeHtmxDetail {
    xhr?: XMLHttpRequest & { __fluteToastsRead?: boolean };
    elt?: Element;
    target?: HTMLElement;
    requestConfig?: FluteThemeHtmxRequestConfig;
    pathInfo?: { requestPath?: string };
    shouldSwap?: boolean;
    isError?: boolean;
    boosted?: boolean;
  }
  interface FluteThemeHtmxRequestConfig {
    elt?: Element;
    verb: string;
    path: string;
    target?: Element;
    swap?: string;
    parameters?: Record<string, unknown>;
    boosted?: boolean;
  }
  type FluteThemeHtmxEvent = CustomEvent<FluteThemeHtmxDetail>;



  /** @see app/Core/UI/Resources/assets/kit/menu.js */
  interface FluteThemeMenuKit { close(menu: Element): void; press(selector: string, toggle: (trigger: HTMLElement) => void): () => boolean }

  /** The shared navbar card. @see app/Themes/standard/assets/scripts/runtime/navigation.js */
  interface FluteNavbarMenu {
    openGroup: Element | null;
    addGroup(group: HTMLElement): void;
    close(): void;
    place(panel: HTMLElement): void;
  }
  interface FluteNavGroup extends HTMLElement { _panel: FluteNavPanel; _index: number }
  interface FluteNavPanel extends HTMLElement { _group: FluteNavGroup }

  /** What app.js asks of the confirmation dialog. @see app/Themes/standard/assets/scripts/runtime/ui-state-confirm.js */
  interface FluteConfirmOptions {
    message?: string | null;
    title?: string;
    confirmText?: string;
    cancelText?: string;
    type?: string;
    actionKey?: string | null;
    withoutTrigger?: unknown;
    onConfirm?: () => void;
    onCancel?: () => void;
  }
  interface FluteConfirmations { showConfirmDialog(options: FluteConfirmOptions): void }

  /** A Yoyo `confirm` event: the server's question is the first entry of `detail`. */
  interface FluteYoyoConfirmDetail {
    0: FluteConfirmOptions & { action?: string; originalRequestData?: Record<string, any> };
    elt?: Element;
  }

  /** window.Yoyo (public/assets/js/htmx/yoyo.js), only what the confirmation dialog calls. */
  interface FluteThemeYoyo {
    url: string;
    processEmitEvents(component: Element, header: string): void;
    processBrowserEvents(header: string): void;
  }
  var Yoyo: FluteThemeYoyo;
  /** htmx under the name yoyo.js gives it. */
  var YoyoEngine: NonNullable<Window["YoyoEngine"]>;

  /** public/assets/js/libs/nprogress.js, a classic script global. */
  var NProgress: NonNullable<Window['NProgress']> | undefined;

  /** @see app/Core/UI/Resources/assets/kit/overlay.js */
  function openModal(id: string, trigger?: Element): void;
  function closeModal(id: string): void;

  /** A row the bell lists fetch into; `_pending`/`_leaving` mark work in flight. */
  interface FluteNotificationList extends HTMLElement { _pending?: Promise<void> | null }
  interface FluteNotificationItem extends HTMLElement { _leaving?: Promise<void> }

  /** One notification of the `api/notifications/unread` answer. */
  interface FluteNotificationData {
    id: number;
    url?: string | null;
    type?: string;
    title?: unknown;
    content?: unknown;
    mention?: boolean;
  }

  /**
   * NotificationManager with the methods its mixins copy onto it.
   * @see app/Themes/standard/assets/scripts/runtime/notifications.js
   */
  interface FluteNotificationHost {
    notyf: FluteNotyf;
    rev: number;
    unread: number;
    total: number;
    polling: boolean;
    readTimers: Map<Element, number>;
    soundOn: boolean;
    mentionOn: boolean;
    audio: HTMLAudioElement | null;
    bd: HTMLElement | null;
    popupEnabled?: boolean;
    soundEnabled?: boolean;
    newest: number;
    bellLabel?: string;
    seen?: IntersectionObserver;
    morphAnim?: Animation;
    refreshTimer?: number;
    bdTimer?: number;
    pollTimer?: number;
    readonly csrfToken: string | null;
    readonly toggle: HTMLElement | null;
    readonly dropdown: HTMLElement | null;
    readonly isOpen: boolean;
    apiFetch(url: string, method?: string, keepalive?: boolean): Promise<Response>;
    bind(): void;
    onClick(e: MouseEvent): void;
    preload(target: EventTarget | null): void;
    place(): void;
    backdrop(show: boolean): void;
    openItem(item: HTMLElement, e: MouseEvent): void;
    onSeen(entries: IntersectionObserverEntry[]): void;
    greet(): void;
    arrivals(after: number): Promise<FluteNotificationData[]>;
    onArrival(prev: number): void;
    setOpen(open: boolean, viaKeyboard?: boolean): void;
    resync(): void;
    navigate(url: string): void;
    watchSeen(): void;
    schedulePoll(): void;
    poll(): void;

    morph(change: () => void | Promise<unknown>): void;
    lists(): FluteNotificationList[];
    activeList(): FluteNotificationList | null;
    load(list: FluteNotificationList | null): void;
    refreshAll(): void;
    fetchList(list: FluteNotificationList): void;
    render(list: FluteNotificationList, html: string): void;
    showEmpty(list: HTMLElement): void;
    pruneRead(): void;
    shown(item: HTMLElement): boolean;
    enter(item: HTMLElement): void;
    collapse(item: FluteNotificationItem): Promise<void>;
    collapseAll(items: HTMLElement[]): Promise<unknown>;

    findItems(id: string): HTMLElement[];
    badgeEl(sel: string): Element | null;
    badgeValue(sel: string): number;
    setCounts(unread: number, total: number): void;
    paintRead(item: HTMLElement): boolean;
    markRead(id: string, keepalive?: boolean): void;
    removeItem(id: string, server: boolean): void;
    markAllRead(): void;
    clearAll(): void;

    setSound(on: boolean): void;
    updateSoundIcons(): void;
    setMentionSound(on: boolean): void;
    saveSoundChoice(field: 'sound' | 'mention_sound', on: boolean): void;
    playSound(kind?: string): void;
    isSiteNotification(n: { url?: string | null }): boolean;
    showNotificationPopup(notification: FluteNotificationData): void;
    escapeHtml(str: unknown): string;
    handleToasts(evt: FluteThemeHtmxEvent | null | undefined): void;
    displayToast(toast: Record<string, unknown> | null | undefined): unknown;
    initCustomEvents(): void;
  }

  /** A gateway of the top-up form's config (`data-config` on #lk-app). */
  interface FluteLkMethod { name: string; min?: number | string; max?: number | string; fee?: number | string; bonus?: number | string }
  interface FluteLkGateway {
    name: string;
    code?: string;
    widget?: boolean;
    minimum_amount?: number | string;
    fee?: number | string;
    bonus?: number | string;
    methods?: Record<string, FluteLkMethod>;
    method_min?: number | string;
    method_max?: number | string;
  }
  interface FluteLkConfig {
    guest?: boolean;
    ofertaView?: unknown;
    locale?: string;
    currencyView: string;
    currencies: string[];
    gateways: Record<string, Record<string, FluteLkGateway>>;
    minimumAmounts: Record<string, number | string>;
    maxAmount: number;
    presets: Record<string, number[]>;
    exchangeRates: Record<string, number>;
    balance?: number | string;
    i18n: Record<string, string>;
    nativeWire?: { endpoint?: string; surface?: string; actions?: Record<string, string> };
  }
  interface FluteLkState {
    currency: string;
    gateway: string;
    method: string;
    amount: number;
    promoCode: string;
    promoValid: boolean;
    promoDetails: { type: string; value: number | string } | null;
    agree: boolean;
    touched: boolean;
  }
  interface FluteLkElements {
    amountInput: HTMLInputElement | null;
    hintEl: HTMLElement | null;
    presetsWrap: HTMLElement | null;
    promoForm: HTMLElement | null;
    promoOpen: HTMLElement | null;
    promoInput: HTMLInputElement | null;
    promoBtn: HTMLElement | null;
    promoMsgEl: HTMLElement | null;
    promoChip: HTMLElement | null;
    promoChipText: HTMLElement | null;
    promoClear: HTMLElement | null;
    submitBtn: HTMLElement | null;
    submitText: HTMLElement | null;
    reasonEl: HTMLElement | null;
    nextBtn: HTMLElement | null;
    backBtn: HTMLElement | null;
    stepLabel: HTMLElement | null;
    agreeWrap: HTMLElement | null;
    agreeMsg: HTMLElement | null;
    agreeCheckbox: HTMLInputElement | null;
  }
  type FluteLkRecipient = ReturnType<NonNullable<NonNullable<Window['FlutePayment']>['initRecipient']>>;
  /** What compute() works out for the summary. */
  interface FluteLkTotals {
    gateway: FluteLkGateway | null;
    amount: number;
    feeAmount: number;
    bonusPercent: number;
    bonusAmount: number;
    promoAmount: number;
    receive: number;
    total: number;
  }
  /** One top-up form: its config, state and elements, and the functions the lk-payment/form-*.js chunks put on it. */
  interface FluteLkContext {
    root: HTMLElement;
    cfg: FluteLkConfig;
    state: FluteLkState;
    P: FlutePaymentRuntime;
    el: FluteLkElements;
    recipient: FluteLkRecipient | null;

    money(value: number, code: string): string;
    fc(value: number): string;
    fmt(template: string | undefined, value: string): string;
    getGatewayData(): FluteLkGateway | null;
    pickRadio(radio: HTMLInputElement | null): void;
    codePage(): string;
    formatAmountDisplay(str: string): string;
    parseAmount(value: unknown): number;
    setAmount(value: number): void;
    renderPresets(): void;
    amountProblem(): string;
    updateHint(): void;
    showError(message: string | undefined): void;
    updateGatewayFields(gw: string): void;
    onCurrencyChange(cur: string): void;
    onGatewayChange(radio: HTMLInputElement): void;
    compute(): FluteLkTotals;
    firstStageReason(): string;
    blockingReason(): string;
    recalculate(): void;

    setPromoError(message: unknown): void;
    renderPromo(): void;
    validatePromo(): void;
    clearPromo(): void;
    flagAgree(on: boolean): void;
    setStage(stage: number): void;
    reveal(reason: string): void;

    onSubmit(e: Event): void;
  }
  /** window.FlutePayment with the members the top-up form uses beyond the shared declaration. */
  type FlutePaymentRuntime = NonNullable<Window['FlutePayment']> & {
    round2(value: number): number;
    percentOf(amount: number, percent: number): number;
    notify(type: string, message: string): void;
    formAmount?(ctx: FluteLkContext): void;
    formPromo?(ctx: FluteLkContext): void;
    formSubmit?(ctx: FluteLkContext): void;
  };

  /** The classes runtime/app.js builds the page from. */
  interface FluteThemeRuntimeClasses {
    NotificationManager: new (notyf: FluteNotyf) => FluteNotificationHost;
    ThemeManager: new () => object;
    FormManager: new () => { initInputHandlers(): void };
    ConfirmationManager: new () => FluteConfirmations;
    NavbarPriorityPlus: new () => object;
    TransparentNavbarHandler: new () => object;
    ProfileDropdownManager: new () => object;
  }

  interface Window {
    /** @see app/Themes/standard/assets/scripts/runtime/navigation.js */
    NavbarMenu?: new () => FluteNavbarMenu;
    /** @see app/Themes/standard/assets/scripts/runtime/app.js */
    navbarMenu?: FluteNavbarMenu;
    /** @see app/Themes/standard/assets/scripts/runtime/app.js */
    FluteApp?: new () => object;
  }
}
