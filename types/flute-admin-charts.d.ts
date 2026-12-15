// Admin UI chart kit (charts-*.js) and the admin-*.js helpers next to it (app/Core/Modules/Admin/UI/Resources/assets).

declare global {
  type FluteVizValue = number | null;

  interface FluteVizSeries {
    name: string;
    tone: string | null;
    data: FluteVizValue[];
  }

  /** A chart config after normalize(): series and labels are always arrays. The rest comes from the server as written. */
  interface FluteVizCfg {
    type?: string;
    name?: string;
    label?: string;
    caption?: string;
    empty?: string;
    /** A way out of the empty state, shown under its text. */
    emptyLink?: { href: string; label: string };
    noData?: string;
    other?: string;
    series: FluteVizSeries[];
    labels: Array<string | number>;
    x?: 'category' | 'date' | 'week' | 'month' | 'hour';
    locale?: string;
    format?: Intl.NumberFormatOptions;
    suffix?: string;
    min?: number;
    max?: number;
    legend?: boolean;
    focusable?: boolean;
    yAxis?: boolean;
    xAxis?: boolean;
    reverse?: boolean;
    stacked?: boolean;
    highlight?: string;
    openLast?: boolean;
    gaps?: string;
    curve?: string;
    fill?: boolean;
    mode?: string;
  }

  interface FluteVizTipRow {
    s: number;
    tone?: string | null;
    gap?: boolean;
    name?: string;
    value: string;
  }

  interface FluteVizTipInfo {
    head?: string;
    rows: FluteVizTipRow[];
  }

  interface FluteVizPoint { x: number; y: number }

  /** What a chart type's draw function returns: hit testing, tooltip anchor and highlight for item i. */
  interface FluteVizGeo {
    count: number;
    hit(x: number, y: number): number | null;
    anchor(i: number): FluteVizPoint;
    highlight(i: number): void;
    tip?(i: number): FluteVizTipInfo;
  }

  interface FluteVizLegendItem {
    s: number;
    key?: number;
    name: string;
    tone?: string | null;
    value?: string;
  }

  type FluteVizAttrs = Record<string, string | number | boolean | null | undefined>;
  type FluteVizSvgFn = (name: string, attrs?: FluteVizAttrs | null, parent?: Element | null) => SVGElement;
  type FluteVizHtmlFn = (tag: string, cls?: string | null, text?: string) => HTMLElement;

  interface FluteVizCtx {
    svg: SVGElement;
    el: FluteVizSvgFn;
    html: FluteVizHtmlFn;
    hatch: string;
    empty: boolean;
    visible(si: number): boolean;
    legendItems: FluteVizLegendItem[] | null;
    legend: null;
    overlay: HTMLElement | null;
  }

  type FluteVizPlot = HTMLElement & { __fluteVizInst?: FluteVizInst };
  type FluteVizRoot = Element & { __fluteViz?: FluteVizInst };

  interface FluteVizInst {
    id: number;
    root: HTMLElement & FluteVizRoot;
    cfg: FluteVizCfg;
    values: FluteVizValue[][];
    active: number;
    hidden: Set<number>;
    geo: FluteVizGeo | null;
    plot: FluteVizPlot;
    live: HTMLElement;
    legend: HTMLElement | null;
    w: number;
    h: number;
    fmt?: Intl.NumberFormat | null;
    fmtCompact?: Intl.NumberFormat | null;
    wantEnter?: boolean;
    raf?: number;
  }

  type FluteVizDraw = (inst: FluteVizInst, ctx: FluteVizCtx) => FluteVizGeo | null | undefined;

  interface FluteVizScale { lo: number; hi: number; ticks: number[] }

  /** A visible series of an x/y chart (charts-cartesian.js): s is its index in cfg.series. */
  interface FluteVizShownSeries {
    s: number;
    tone: string | null;
    name: string;
    data: FluteVizValue[];
  }

  /** A donut slice (charts-round.js): i is its legend key, the last one may fold the tail into "Other". */
  interface FluteVizSlice { i: number; label: string | number; value: number }
  /** One arc of a ring (donut slice or meter fill). */
  interface FluteVizArc { value: number; s?: number; tone?: string | null }

  /** A period-aware chart card (charts-card.js); __vizAbort cancels the reload still in flight. */
  type FluteVizCard = Element & { __vizAbort?: AbortController };
  interface FluteVizCardState { period: string; from: string; to: string; f: Record<string, string> }
  /** data-spark JSON of a lazy sparkline (charts-spark.js). */
  interface FluteSparkSpec { s?: unknown; p?: unknown; per?: unknown; label?: string; mode?: string }

  /** The plot box of an x/y chart: y maps a value to px, xLabels draws the category labels. */
  interface FluteVizFrame {
    left: number;
    top: number;
    width: number;
    height: number;
    y(v: number): number;
    xLabels(xAt: (k: number) => number): void;
  }

  interface FluteChartsFormatApi {
    l10n(key: string, fallback: string): string;
    localeOf(cfg: FluteVizCfg): string | undefined;
    fmtValue(inst: FluteVizInst, v: FluteVizValue): string;
    fmtTick(inst: FluteVizInst, v: number): string;
    fmtLabel(inst: FluteVizInst, label: string | number, long: boolean): string;
    scale(min: number, max: number, count: number, integer: boolean): FluteVizScale;
    labelStep(n: number, slot: number, widest: number, plotW: number): number;
    textWidth(text: string | number, size?: number): number;
  }

  /** FluteCharts.util: the format helpers plus the element builders of charts-core.js. */
  interface FluteChartsUtil extends FluteChartsFormatApi {
    el: FluteVizSvgFn;
    html: FluteVizHtmlFn;
  }

  interface FluteChartsTipApi {
    show(inst: FluteVizInst, info: FluteVizTipInfo & FluteVizPoint): void;
    hide(inst?: FluteVizInst | null): void;
    owner(): FluteVizInst | null;
  }

  /** The public face of window.FluteAdminTables (admin-tables-boot.js) these scripts call. */
  type FluteAdminTablesApi = { confirm: FluteAdminTablesNs['fluteConfirm'] } & Pick<FluteAdminTablesNs, 'enhance' | 'reloadComponent'>;

  /** window.FluteAdminUI.dirty (Admin/Resources/assets/js/admin-ui/dirty-guard.js), the members the savebar calls. */
  interface FluteAdminDirtyGuard {
    init(): void;
    clean(payload: { id?: string; snapshot?: string }): void;
  }

  interface Window {
    /** @see app/Core/Modules/Admin/UI/Resources/assets/charts-format.js */
    FluteChartsFormat?: FluteChartsFormatApi;
    /** @see app/Core/Modules/Admin/UI/Resources/assets/charts-tip.js */
    FluteChartsTip?: FluteChartsTipApi;
    /** Once-flag of admin-wizard.js. */
    FluteAdminWizard?: boolean;
  }
}

export {};
