export {};

declare global {
    /** The public face of the admin tables runtime as the package scripts use it. */
    interface FlutePkgAdminTables {
        confirm(message?: string | null, okLabel?: string | null, tone?: string): Promise<boolean>;
        postAction(name: string, params: Record<string, unknown>): unknown;
        reloadComponent(id: string): unknown;
    }

    /** One source line of the exception page's boot payload. */
    interface FluteFxCodeRow {
        no: number;
        highlight?: boolean;
        html?: string;
        code?: string;
    }

    interface FluteFxFrame {
        index: number;
        call: string;
        file: string;
        abs: string;
        line: number;
        loc: string;
        vendor: boolean;
        args: unknown[];
        code: FluteFxCodeRow[];
    }

    interface FluteFxLink {
        short: string;
        class: string;
        message: string;
        file: string;
        abs: string;
        line: number;
        code: FluteFxCodeRow[];
        app: number | null;
        frames: FluteFxFrame[];
    }

    /** JSON that FluteExceptionAssets writes over the placeholder before it serves exception.js. */
    interface FluteFxBoot {
        chain?: FluteFxLink[];
        active?: { chain: number; frame: number };
        counts?: string[];
        reports?: { ai?: string; markdown?: string };
        i18n?: Record<string, string>;
    }

    const __FX_BOOT__: FluteFxBoot;

    /** html-to-image, loaded on demand from assets/js/libs; only the call page-thumbs.js makes. */
    interface FluteHtmlToImage {
        toJpeg(node: HTMLElement, options: Record<string, unknown> & { filter?: (node: Node) => boolean }): Promise<string>;
    }

    interface FluteI18nItem {
        key: string;
        text: string;
        format: string;
        targets: string[];
    }

    interface FluteI18nBatch {
        source: string;
        items: FluteI18nItem[];
    }

    interface FluteI18nWork {
        batches: FluteI18nBatch[];
        cells: number;
        overwrite: number;
        moves: Array<{ cell: HTMLElement; text: string }>;
        trigger?: HTMLElement | null;
    }

    /** Shared by translations-cells.js, translations-run.js and translations.js, which may load in any order. */
    interface FluteTranslationsNs {
        parts: { cells?: boolean; run?: boolean };
        boot?: () => void;
        booted?: boolean;
        running?: { abort(): void } | null;
        PARALLEL: number;
        table(): HTMLElement | null;
        toolbar(): HTMLElement | null;
        texts(): Record<string, string>;
        toast(message: string, type: string): void;
        confirmed(message: string): Promise<boolean>;
        field(cell: Element | null): HTMLInputElement | null;
        cellOf(row: Element, locale: string): HTMLElement | null;
        valueOf(cell: Element | null): string;
        usable(cell: Element | null): boolean;
        sourceOf(row: Element, locale: string): { text: string; move: HTMLElement | null } | null;
        needs(cell: Element): boolean;
        mark(cell: Element, kind: string, text: string): void;
        plan(t: HTMLElement, mode: string, column: string, source: string, only?: string): FluteI18nWork;
        put(t: HTMLElement, key: string, locale: string, value: string, text: Record<string, string>): boolean;
        fill(cell: HTMLElement | null, value: string, kind: string, label: string): boolean;
        reveal(cell: Element): void;
        shown(cell: Element | null): Element | null;
        grow(el: HTMLElement): void;
        start(t: HTMLElement, mode: string, column: string, source: string, only?: string, trigger?: HTMLElement | null): void;
        run(t: HTMLElement, work: FluteI18nWork, text: Record<string, string>): void;
    }

    /** One menu row as the structure preview draws it. */
    interface FluteStructureRow {
        key: string;
        title: string;
        url: string;
        description: string;
        icon: Node | null;
        chips: string[];
        children: FluteStructureRow[];
    }

    /** Shared by structure-tree.js, structure-preview.js and structure.js, which may load in any order. */
    interface FluteStructureNs {
        parts: { tree?: boolean; preview?: boolean };
        boot?: () => void;
        booted?: boolean;
        /** Preview zone -> key of its open dropdown. */
        openKey: Record<string, string>;
        el(tag: string, cls?: string, text?: string): HTMLElement;
        formOf(node: Element): HTMLFormElement | null;
        prefixOf(li: Element): string;
        keyOf(li: Element): string;
        rows(list: Element): Element[];
        nested(li: Element): Element | null;
        serialize(list: Element): Array<{ id: string; children: unknown[] }>;
        maxLevels(zone: Element): number;
        levelOf(li: Element): number;
        depthBelow(li: Element): number;
        normalizeLevels(zone: Element): void;
        setHidden(form: HTMLFormElement, name: string, value: string): void;
        toggleEmpty(section: Element, list: Element | null): void;
        commit(form: HTMLFormElement): void;
        rekey(root: Element, prefix: string, from: string, to: string): void;
        freshKey(form: HTMLFormElement): string;
        wake(li: Element): void;
        fromTemplate(section: Element, key: string): Element | null;
        focusTitle(li: Element): void;
        addRow(section: Element, list: Element): void;
        duplicate(li: Element): void;
        run(li: Element, op: string): void;
        togglePanel(li: Element): void;
        remove(li: Element): void;
        prepareMenu(menu: HTMLDetailsElement): void;
        draw(): void;
        schedule(): void;
        fromPreview(target: Element, jump: boolean): void;
    }

    /** One hit from /api/search/global, or a landing row read from the markup. */
    interface FluteGlobalSearchItem {
        title?: string;
        subtitle?: string;
        url?: string;
        image?: string | null;
        iconHtml?: string;
        provider?: string;
        providerTitle?: string;
        meta?: {
            card?: { banner?: string; effect?: string; themeStyle?: string; avatarHtml?: string; rowHtml?: string };
            preview?: Array<{ label?: unknown; value?: unknown } | null>;
        };
    }

    interface FluteGlobalSearchEntry {
        el: HTMLElement;
        link: HTMLElement;
        data: FluteGlobalSearchItem;
    }

    interface FluteGlobalSearchState {
        searchModal: HTMLElement | null;
        searchField: Element | null;
        searchInput: HTMLInputElement | null;
        modalSearchInput: HTMLInputElement | null;
        triggerInput: HTMLInputElement | null;
        searchResults: HTMLElement | null;
        searchEmpty: HTMLElement | null;
        searchNoResults: HTMLElement | null;
        searchUnavailable: HTMLElement | null;
        searchSpinner: Element | null;
        searchClear: Element | null;
        searchFilters: HTMLElement | null;
        groupTemplate: HTMLElement | null;
        itemTemplate: HTMLElement | null;
        recentsSection: HTMLElement | null;
        recentsChips: HTMLElement | null;
        previewEmpty: HTMLElement | null;
        previewCard: HTMLElement | null;
        previewVisual: HTMLElement | null;
        previewTitle: HTMLElement | null;
        previewSub: HTMLElement | null;
        previewMeta: HTMLElement | null;
        previewBanner: HTMLElement | null;
        previewEffect: HTMLElement | null;
        debounceTimer: ReturnType<typeof setTimeout> | null;
        abortController: AbortController | null;
        selectedIndex: number;
        flatItems: FluteGlobalSearchEntry[];
        currentFilter: string;
        lastResults: FluteGlobalSearchItem[];
        availableProviders: Array<{ key: string; title: string }>;
        providersLoaded: boolean;
        activeTrigger: HTMLElement | null;
        isDropdown: boolean;
        optionSeq: number;
        initialized: boolean;
    }

    /** Shared by the global-search*.js parts, which may load in any order. */
    interface FluteGlobalSearchNs {
        parts: { filters?: boolean; recents?: boolean; preview?: boolean; results?: boolean; entry?: boolean };
        st: FluteGlobalSearchState;
        boot?: () => void;
        booted?: boolean;
        open(e?: Event): void;
        close(reset?: boolean | Event): void;
        loadProviders(): Promise<void>;
        setFilterActive(btn: HTMLElement, active: boolean): void;
        createFilterButton(filter: string, text: string, active: boolean): HTMLButtonElement;
        renderFilters(): void;
        updateFiltersScroll(): void;
        applyFilter(filter: string): void;
        onFilterClick(e: Event): void;
        cycleFilter(direction: number): void;
        readRecents(): Array<{ url: string; title: string }>;
        pushRecent(url: string, title: string): void;
        trackVisit(): void;
        rememberLink(el: Element): void;
        renderRecents(): void;
        onItemHover(e: Event): void;
        setPreview(data: FluteGlobalSearchItem | null): void;
        applyPreviewCardChrome(data: FluteGlobalSearchItem): boolean;
        applyClientThumb(data: FluteGlobalSearchItem): void;
        renderPreviewMeta(rows: Array<{ label?: unknown; value?: unknown } | null> | null): void;
        collectLanding(): void;
        updateSelection(): void;
        applySuggestion(term: string): void;
        cancelSearch(): void;
        clearInput(): void;
        updateClearButton(): void;
        showEmpty(): void;
        showNoResults(): void;
        clearSelection(): void;
        showUnavailable(message: string | null): void;
        showResults(): void;
        syncFilled(): void;
        setLoading(loading: boolean): void;
        onInput(): void;
        refreshList(): void;
        doSearch(query: string): Promise<void>;
        renderResults(results: FluteGlobalSearchItem[]): void;
        highlightMatch(text: string, query: string): string;
        processIcons(container: Element): void;
    }

    interface Window {
        __fluteApiKeysJs?: boolean;
        __fluteAnnPreview?: boolean;
        __flutePlayerMerge?: boolean;
        __fluteSettingsUi?: boolean;
        __fluteNotifEditor?: boolean;
        __fluteRolesEditor?: boolean;
        __fluteTranslationsReady?: boolean;
        __fluteLanguagesReady?: boolean;
        __fluteTranslations?: FluteTranslationsNs;
        __fluteStructure?: FluteStructureNs;
        __fluteStructureDrag?: boolean;
        __fluteProfileLayout?: boolean;
        __fluteGlobalSearch?: FluteGlobalSearchNs;
        searchTranslations?: { all?: string };
        htmlToImage?: FluteHtmlToImage;
        FluteSearchThumbs?: { get(path: string): Promise<string | null> };
    }
}
