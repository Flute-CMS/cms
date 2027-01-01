// Shapes shared by the admin shell's AI chunks (app/Core/Modules/Admin/UI/Resources/assets/shell-ai-*.js).
// Their window globals stay as flute-globals.d.ts declares them; these are the contracts inside.

declare global {
  /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-files.js */
  interface FluteAIFilesDeps {
    app: Element;
    input: HTMLTextAreaElement;
    on: FluteAIOn;
    T: FluteAIL10nTable;
    parts: FluteAIPartsKit;
    store: FluteAIStoreApi;
    onChange: () => void;
  }
  /** The collapsible every block shares (shell-ai-primitives.js fold()). */
  interface FluteAIFold { el: HTMLDetailsElement; trigger: HTMLElement; body: HTMLDivElement; setOpen(next: boolean): void }
  /** The DOM builders of shell-ai-primitives.js create(). */
  interface FluteAIBase {
    icon(name: string): string;
    toolButton(cls: string, label: string, svgPath: string): HTMLButtonElement;
    iconButton(cls: string, label: string, name: string, fallbackPath?: string): HTMLButtonElement;
    copyButton(text: string | (() => string), cls?: string): HTMLButtonElement;
    fold(cls: string, open?: boolean): FluteAIFold;
    shimmer(el: HTMLElement, on: boolean): void;
  }
  /** Word fade cursor of shell-ai-md.js: `count` words from `now` → their first start and spacing. */
  type FluteAITimeline = (count: number, now: number) => { start: number; step: number };
  interface FluteAIStreamPart { src: string; nodes: Node[]; starts: number[]; open: boolean }
  /** A streaming markdown renderer (shell-ai-md.js `new Stream(el, opts)`). */
  interface FluteAIStream {
    el: HTMLElement;
    plain: boolean;
    raw: string;
    parts: FluteAIStreamPart[];
    base: number;
    frozen: number;
    take: FluteAITimeline;
    done: boolean;
    still: boolean;
    smooth: { target(text: string): void; end(done: () => void): void; stop(): void } | null;
    append(delta: string): void;
    finish(): void;
    paint(text: string, final: boolean): void;
    put(index: number, src: string, still: boolean, now: number, open: boolean): void;
    settle(part: FluteAIStreamPart): void;
  }
  /** A run the browser remembers so a reload can reattach (shell-ai-session.js, localStorage). */
  interface FluteAILiveRun { run: string; dialog: string | null; seq: number; ts: number }
  /** A tool call as the run stream announces it; `auto` is the server's own verdict. */
  interface FluteAIToolCall { /** The server's call id: matches its tool_result in the run journal. */ id?: string; title?: string; call?: string; /** The tool's own name; a follow-up message starts with it loaded. */ tool?: string; kind?: string; confirm: boolean; diff: unknown; ui: boolean; auto?: boolean }
  /** One frame of a run's journal (GET /runs/{run}/events). */
  interface FluteAIJournalEvent { event: string; id: number; data: Record<string, any> }
  /** What a RunSession calls back; other events go through `emit` to an optional handler of the same name. */
  interface FluteAIRunCallbacks {
    error(message: string, why: string, detail: string): void;
    done(): void;
    thinkingDelta(text: string): void;
    thinkingDone(): void;
    textDelta(text: string): void;
    toolCall(call: FluteAIToolCall): Promise<boolean | string>;
    toolResult(result: string | { text: string; diff?: unknown; widget?: unknown; error: boolean; ms?: number }): void;
  }
  /** One agent run seen from the browser (shell-ai-session.js `new RunSession(...)`). */
  interface FluteAIRunSession {
    base: string;
    runId: string;
    events: FluteAIRunCallbacks;
    dialogId: string | null;
    seq: number;
    alive: boolean;
    finished: boolean;
    attempt: number;
    controller: AbortController | null;
    timer: number | null;
    stalledSince?: number;
    post(path: string, data?: Record<string, unknown>): Promise<Response>;
    emit(name: string, payload: unknown): any;
    settle(kind: string, message?: string, why?: string, detail?: string): void;
    handle(event: string, data: Record<string, any>): void;
    consume(response: Response): Promise<undefined>;
    dropped(): void;
    start(request: Record<string, unknown>): void;
    follow(after?: number): void;
    detach(): void;
    cancel(): void;
  }
  /** What shell-ai-md.js exports; window.FluteAIMarkdown stays loosely typed in flute-globals.d.ts. */
  interface FluteAIMarkdownKit {
    esc(text: string): string;
    render(src: unknown): string;
    inline(src: unknown): string;
    blocks(src: string): string[];
    repair(block: string): string;
    Stream: new (container: HTMLElement, opts?: { plain?: boolean }) => FluteAIStream;
    StreamRenderer: new (container: HTMLElement, opts?: { plain?: boolean }) => FluteAIStream;
  }
  /** A tool row as a reply part or a live call (shell-ai-tool.js toolNode). */
  interface FluteAIToolPart {
    kind?: string;
    title?: string;
    name?: string;
    call?: string;
    status?: string;
    result?: unknown;
    diff?: unknown;
    note?: string;
    ms?: number;
  }
  interface FluteAITaskItem { status?: string; title?: string }
  /** A plan, task list or subagent card part (shell-ai-task.js). */
  interface FluteAICardPart {
    title?: string;
    status?: string;
    steps?: string[];
    tasks?: FluteAITaskItem[];
    task?: string;
    parts?: FluteAIPart[];
    summary?: string;
  }
  /** A saved reply part as the store or the server hands it back: its fields depend on `t` (see shell-ai-parts.js). */
  type FluteAIStoredPart = { t: string } & Record<string, any>;
  interface FluteAIReasoningLive { el: HTMLDetailsElement; append(delta: string): void; raw(): string; done(): number }
  interface FluteAIQuestionControls { focus(): void }
  /** The transcript kit shell-ai-parts.js create() returns. */
  interface FluteAIPartsApi extends FluteAIPartsKit {
    icon: FluteAIBase['icon'];
    iconButton: FluteAIBase['iconButton'];
    copyButton: FluteAIBase['copyButton'];
    fold: FluteAIBase['fold'];
    shimmer: FluteAIBase['shimmer'];
    reasoningNode(part: FluteAIPart): HTMLDetailsElement;
    reasoningLive(): FluteAIReasoningLive;
    toolNode(p: FluteAIToolPart): HTMLDetailsElement;
    setToolState(el: Element, status: string, result?: unknown, diff?: unknown, note?: string): void;
    setToolTime(el: Element, ms?: unknown): void;
    approvalButtons(el: Element, okLabel: string, noLabel: string, decide: (ok: boolean, rest: boolean, note: string) => void, alwaysLabel?: string, askWhy?: boolean): void;
    workNode(label: string): HTMLDetailsElement;
    setWorkLabel(el: Element, label: string, live?: boolean): void;
    workSummary(steps: number, ms?: number): string;
    setWorkLive(el: Element, step: string, ms?: number): void;
    planNode(part: FluteAICardPart): HTMLDetailsElement;
    setPlanState(el: Element, status: string): void;
    tasksNode(part: FluteAICardPart, settled?: boolean): HTMLDetailsElement;
    setTasks(el: Element, tasks: FluteAITaskItem[], settled?: boolean): void;
    agentNode(part: FluteAICardPart): HTMLDetailsElement;
    setAgentState(el: Element, status: string, summary?: string): void;
    questionNode(part: { answer?: string; topic?: string; question?: string }): HTMLDivElement;
    questionControls(card: Element, options: Array<string | { label?: string; description?: string }>, decide: (answer: string) => void): FluteAIQuestionControls;
    widgetNode(w: FluteAIWidget): HTMLElement;
    textNode(part: FluteAIStoredPart): HTMLDivElement;
    foldNarration(el: HTMLElement): HTMLElement;
    changesNode(part: FluteAIStoredPart): HTMLDivElement;
    limitNode(part?: FluteAIStoredPart): HTMLDivElement;
    actionsNode(part: FluteAIStoredPart): HTMLDivElement;
    sourcesNode(part: FluteAIStoredPart): HTMLDetailsElement;
    paintChanges(el: Element, part: FluteAIStoredPart, error?: string): void;
    renderParts(container: Element, parts?: FluteAIStoredPart[]): void;
  }
  /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-message.js */
  interface FluteAIMessageDeps {
    T: FluteAIL10nTable;
    parts: FluteAIPartsApi;
    store: FluteAIStoreApi;
    busy: () => boolean;
    onRetry: () => void;
    onFork: (msg: FluteAIMsg, offset: number) => void;
    onRevert: (msg: FluteAIMsg) => void;
    onChange: () => void;
  }
  /** What shell-ai-message.js create() returns. */
  interface FluteAIMessageApi {
    user(msg: FluteAIMsg): HTMLDivElement;
    assistant(msg: FluteAIMsg): HTMLDivElement;
    live(): { el: HTMLDivElement; body: HTMLDivElement };
    actions(el: Element, msg: FluteAIMsg): void;
    undoable(msg: FluteAIMsg): FluteAIStoredPart | null;
    undoRun(part: FluteAIStoredPart): Promise<void>;
  }
  /** @see app/Core/Modules/Admin/UI/Resources/assets/shell-ai-thread.js */
  interface FluteAIThreadDeps {
    app: Element;
    conv: HTMLElement;
    input: HTMLTextAreaElement;
    T: FluteAIL10nTable;
    store: FluteAIStoreApi;
    parts: FluteAIPartsApi;
    aside: FluteAIAsideApi;
    on: FluteAIOn;
    dispose?: (fn: () => void) => void;
    autosize: () => void;
    startReply: (message: string, variantBase?: FluteAIMsg | null) => void;
    cancelStream: (discard: boolean) => void;
    renderChrome: () => void;
  }
  /** What FluteAIDock.open() takes (shell-ai-dock.js). */
  type FluteAIDockOpen = NonNullable<Parameters<NonNullable<Window['FluteAIDock']>['open']>[0]>;
  /** One memory note as {base}/memory lists it (shell-ai-memory.js). */
  interface FluteAIMemoryRow { id: number; name: string; content: string; updated: string; scope: string; canEdit: boolean }
}

export {};
