export {};

declare global {
  /** The `detail` of an htmx event, only the members these scripts read. */
  interface AdminHtmxDetail {
    elt?: Element;
    target?: Element;
    boosted?: boolean;
    xhr?: XMLHttpRequest;
  }



  /** window.Yoyo (public/assets/js/htmx/yoyo.js), only what the confirm dialog calls. */
  interface AdminYoyo {
    url: string;
    processEmitEvents(component: Element, header: string): void;
    processBrowserEvents(header: string): void;
  }

  /** Crop settings an admin upload field passes to window.ImageCropper. */
  interface AdminCropOptions { aspectRatio: number; round: boolean; width?: number; height?: number }

  /** window.ImageCropper in the admin. @see app/Core/Modules/Admin/Resources/assets/js/image-cropper.js */
  interface AdminImageCropper {
    open(file: File, opts?: Partial<AdminCropOptions>): Promise<File>;
    addEditButton(pond: unknown, container: HTMLElement, cropCfg: Partial<AdminCropOptions>): void;
  }

  /** Cropper.js (public/assets/js/libs), only what the admin cropper calls. */
  interface AdminCropperInstance {
    rotate(degree: number): void;
    scaleX(value: number): void;
    scaleY(value: number): void;
    zoom(ratio: number): void;
    reset(): void;
    getData(): { scaleX: number; scaleY: number };
    setAspectRatio(ratio: number): void;
    getCroppedCanvas(options?: Record<string, unknown>): HTMLCanvasElement;
    destroy(): void;
  }
  type AdminCropperCtor = new (image: HTMLImageElement, options: Record<string, unknown>) => AdminCropperInstance;

  /** Interface words of the admin datepicker for the page language. */
  interface AdminDatepickerLocale {
    code: string;
    months: string[];
    monthsShort: string[];
    weekdaysMin: string[];
    weekStart: number;
    done: string;
    prev: string;
    next: string;
    hour: string;
    minute: string;
  }

  /** `data-datepicker-config` of an admin date field. */
  interface AdminDatepickerConfig {
    enableTime?: boolean;
    noCalendar?: boolean;
    maxDate?: string;
    dateFormat?: string;
    defaultTime?: string;
  }

  type AdminDatepickerMode = 'days' | 'months' | 'years' | 'time';

  /** One admin datepicker. @see app/Core/Modules/Admin/Resources/assets/js/datepicker/core.js */
  interface AdminDatePicker {
    wrapper: HTMLElement;
    config: AdminDatepickerConfig;
    enableTime: boolean;
    timeOnly: boolean;
    maxDate: Date | null;
    loc: AdminDatepickerLocale;
    mode: AdminDatepickerMode;
    yearPage: number;
    view: Date;
    selected: Date | null;
    open: boolean;
    panel: HTMLElement | null;
    backdrop: HTMLElement | null;
    input: HTMLInputElement;
    display: HTMLInputElement;
    clearBtn: HTMLElement | null;
    iconBtn: HTMLElement | null;
    initial: string;
    _onDoc: (e: Event) => void;
    _onKey: (e: KeyboardEvent) => void;
    _onScroll: () => void;
    _onMq: () => void;
    _prev?: HTMLButtonElement;
    _next?: HTMLButtonElement;
    _monthBtn?: HTMLButtonElement;
    _yearBtn?: HTMLButtonElement;
    _body: HTMLElement;
    _hour?: HTMLInputElement;
    _minute?: HTMLInputElement;
    _timeRow?: HTMLElement;
    _buildDisplay(): void;
    _loadFromInput(): void;
    _syncUI(): void;
    _emit(): void;
    _bind(): void;
    _applyMobileClass(): void;
    show(): void;
    hide(): void;
    destroy(): void;
    _place(): void;
    _buildPanel(): void;
    _unsetTime(): Date;
    _fillTimeInputs(): void;
    _setTime(h: number, m: number): void;
    _applyTimeFromInputs(): void;
    _setMode(mode: AdminDatepickerMode): void;
    _step(delta: number): void;
    _render(): void;
  }

  interface AdminDatePickerCtor {
    new (wrapper: HTMLElement, config: AdminDatepickerConfig): AdminDatePicker;
    prototype: AdminDatePicker;
  }

  /** A `[data-datepicker]` wrapper with its picker. */
  type AdminDatepickerHost = HTMLElement & { _fluteDp?: AdminDatePicker | null };

  /** Shared by the datepicker/*.js chunks; datepicker.js comes last. */
  interface AdminDatepickerNs {
    ICONS: { prev: string; next: string; minus: string; plus: string };
    buildLocale(): AdminDatepickerLocale;
    cap(s: string): string;
    pad(n: number | string): string;
    parseValue(str: string | null | undefined, enableTime: boolean, timeOnly: boolean): Date | null;
    formatCanonical(d: Date | null, enableTime: boolean, timeOnly: boolean, joint?: string): string;
    formatDisplay(d: Date | null, enableTime: boolean, timeOnly: boolean, loc: AdminDatepickerLocale): string;
    sameDay(a: Date | null, b: Date | null): boolean | null;
    el<K extends keyof HTMLElementTagNameMap>(tag: K, cls?: string | null, html?: string | null): HTMLElementTagNameMap[K];
    isMobile(): boolean;
    FluteDatePicker: AdminDatePickerCtor;
  }

  /** One option of the admin entity picker (inline config or a remote row). */
  interface AdminPickerOption {
    value: string | number;
    label?: string;
    desc?: string | null;
    group?: string;
    color?: string;
    /** A face before the label: a picture address, or '' for the first letter. */
    image?: string;
    typed?: boolean;
  }

  /** The admin entity picker. @see app/Core/Modules/Admin/Resources/assets/js/picker/core.js */
  interface AdminPicker {
    root: HTMLElement;
    name: string;
    multiple: boolean;
    required: boolean;
    remote: { url: string; entity: string } | null;
    custom: boolean;
    text: Record<string, string>;
    byValue: Record<string, AdminPickerOption>;
    list: AdminPickerOption[];
    selected: string[];
    pop: HTMLElement;
    search: HTMLInputElement;
    listEl: HTMLElement;
    trigger: HTMLButtonElement;
    active: number;
    page: number;
    timer: number;
    fetched?: boolean;
    loading?: boolean;
    more?: boolean;
    onDoc: (e: Event) => void;
    onMove: () => void;
    addOptions(opts: AdminPickerOption[]): void;
    bind(): void;
    isOpen(): boolean;
    open(): void;
    close(): void;
    place(): void;
    fetch(append: boolean): void;
    matches(o: AdminPickerOption, q: string): boolean;
    render(keepScroll?: boolean): void;
    groupHead(g: string, hits: AdminPickerOption[]): HTMLElement;
    row(o: AdminPickerOption): HTMLElement;
    rows(): HTMLElement[];
    paintActive(reveal?: boolean): void;
    paintCount(): void;
    toggle(v: string): void;
    keepTyped(): void;
    bulk(g: string, on: boolean): void;
    renderChips(): void;
    sync(): void;
  }

  interface AdminPickerCtor {
    new (root: HTMLElement): AdminPicker;
    prototype: AdminPicker;
  }

  /** Shared by picker/core.js and picker/render.js; picker.js comes last. */
  interface AdminPickerNs {
    Picker: AdminPickerCtor;
    CAP: number;
    HEX: RegExp;
    CHIPS: number;
  }

  /** A `[data-picker]` root with the instance page scripts read. */
  type AdminPickerHost = HTMLElement & { flutePicker?: AdminPicker };

  /** One file row of an admin upload field. */
  interface AdminUploadEntry {
    id: string;
    file: File | null;
    url: string | null;
    name: string;
    isDefault?: boolean;
    preview?: string | null;
  }

  interface Window {
    /** @see app/Core/Modules/Admin/Resources/assets/js/picker/core.js */
    __fluteAdminPicker?: AdminPickerNs;
    /** @see app/Core/Modules/Admin/Resources/assets/js/datepicker/util.js */
    __fluteAdminDatepicker?: AdminDatepickerNs;
    /** The htmx parameter hook of the admin sortable lists is bound once per document. */
    __fluteSortableParam?: boolean;
    /** Interface strings for the admin image cropper, printed by shell-chrome. */
    __imageCropperI18n?: Record<string, string>;
    /** htmx under the name yoyo.js gives it. */
    YoyoEngine?: Window['htmx'];
    /** @see app/Core/Modules/Admin/Resources/assets/js/input/icon-picker.js */
    __fluteLegacyIconInput?: boolean;
  }
}
