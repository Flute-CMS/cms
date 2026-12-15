export {};

/**
 * The rich-text editor of the admin (app/Core/Modules/Admin/Resources/assets/js/richtext) and of the
 * standard theme (app/Themes/standard/assets/scripts/richtext): one set of shapes for both copies.
 */
declare global {
  /** ProseMirror node, as the editor scripts read it. Attributes depend on the node type. */
  interface FluteRtPmNode {
    type: FluteRtNodeType;
    attrs: Record<string, any>;
    marks: FluteRtPmMark[];
    isText: boolean;
    text?: string;
    textContent: string;
    content: { size: number };
    descendants(fn: (node: FluteRtPmNode, pos: number, parent: FluteRtPmNode | null) => boolean | void): void;
    textBetween(from: number, to: number, blockSeparator?: string, leafText?: string): string;
    resolve(pos: number): FluteRtResolvedPos;
    nodeAt(pos: number): FluteRtPmNode | null;
  }
  interface FluteRtPmMark { type: { name: string; spec: { code?: boolean } }; attrs: Record<string, any> }
  interface FluteRtNodeType {
    name: string;
    spec: { code?: boolean };
    create(attrs?: Record<string, unknown> | null, content?: null, marks?: FluteRtPmMark[]): FluteRtPmNode;
  }
  interface FluteRtResolvedPos {
    pos: number;
    depth: number;
    parentOffset: number;
    parent: FluteRtPmNode;
    node(depth: number): FluteRtPmNode;
    before(depth: number): number;
    after(depth: number): number;
  }
  interface FluteRtSelection {
    from: number;
    to: number;
    empty: boolean;
    $from: FluteRtResolvedPos;
    $anchor: FluteRtResolvedPos;
    /** Set on a NodeSelection. */
    node?: FluteRtPmNode;
    /** Set on a table CellSelection. */
    $anchorCell?: FluteRtResolvedPos;
  }
  interface FluteRtTransaction {
    doc: FluteRtPmNode;
    setNodeMarkup(pos: number, type: undefined, attrs: Record<string, unknown>): FluteRtTransaction;
    delete(from: number, to: number): FluteRtTransaction;
    replaceWith(from: number, to: number, node: FluteRtPmNode): FluteRtTransaction;
    setMeta(key: string, value: unknown): FluteRtTransaction;
  }
  interface FluteRtState {
    doc: FluteRtPmNode;
    selection: FluteRtSelection;
    tr: FluteRtTransaction;
  }
  interface FluteRtCoords { left: number; right: number; top: number; bottom: number }
  interface FluteRtView {
    dom: HTMLElement;
    state: FluteRtState;
    dispatch(tr: FluteRtTransaction): void;
    domAtPos(pos: number): { node: Node; offset: number };
    nodeDOM(pos: number): Node | null;
    posAtDOM(node: Node, offset: number): number;
    coordsAtPos(pos: number): FluteRtCoords;
  }

  type FluteRtRange = { from: number; to: number };
  type FluteRtContent = string | Record<string, unknown> | Record<string, unknown>[];
  /** Commands that take no argument, so a table menu can run one by name. */
  type FluteRtPlainCommand =
    | 'toggleBold' | 'toggleItalic' | 'toggleUnderline' | 'toggleStrike' | 'toggleCode' | 'toggleCodeBlock'
    | 'toggleBlockquote' | 'toggleBulletList' | 'toggleOrderedList' | 'toggleTaskList' | 'toggleHighlight'
    | 'toggleSuperscript' | 'toggleSubscript' | 'setParagraph' | 'setHorizontalRule' | 'clearNodes' | 'unsetAllMarks'
    | 'unsetColor' | 'unsetHighlight' | 'unsetLink' | 'undo' | 'redo' | 'deleteSelection'
    | FluteRtTableCommand;
  type FluteRtTableCommand =
    | 'addColumnBefore' | 'addColumnAfter' | 'addRowBefore' | 'addRowAfter' | 'deleteColumn' | 'deleteRow'
    | 'toggleHeaderColumn' | 'toggleHeaderRow' | 'mergeCells' | 'deleteTable';
  interface FluteRtChain extends Record<FluteRtPlainCommand, () => FluteRtChain> {
    run(): boolean;
    focus(position?: number | 'start' | 'end' | null): FluteRtChain;
    toggleHeading(attrs: { level: number }): FluteRtChain;
    setTextAlign(align: string): FluteRtChain;
    setColor(color: string): FluteRtChain;
    setHighlight(attrs: { color: string }): FluteRtChain;
    setImage(attrs: { src: string; alt?: string }): FluteRtChain;
    setLink(attrs: { href: string; title?: string; target?: string | null }): FluteRtChain;
    extendMarkRange(mark: string): FluteRtChain;
    insertTable(options: { rows: number; cols: number; withHeaderRow: boolean }): FluteRtChain;
    setYoutubeVideo(options: { src: string }): FluteRtChain;
    updateAttributes(type: string, attrs: Record<string, unknown>): FluteRtChain;
    setTextSelection(position: number | FluteRtRange): FluteRtChain;
    insertContent(content: FluteRtContent): FluteRtChain;
    insertContentAt(position: number | FluteRtRange, content: FluteRtContent, options?: Record<string, unknown>): FluteRtChain;
    deleteRange(range: FluteRtRange): FluteRtChain;
  }
  /** editor.getJSON(): a ProseMirror document as plain data. */
  interface FluteRtJson {
    type: string;
    text?: string;
    attrs?: Record<string, any>;
    marks?: FluteRtJson[];
    content?: FluteRtJson[];
  }
  /** The TipTap editor of public/assets/js/libs/tiptap-editor.js, reduced to what the scripts call. */
  interface FluteRtEditor {
    state: FluteRtState;
    view: FluteRtView;
    schema: { nodes: Record<string, FluteRtNodeType | undefined> };
    isDestroyed: boolean;
    isFocused: boolean;
    isEditable: boolean;
    commands: {
      focus(position?: number | 'start' | 'end' | null): boolean;
      setContent(content: string): boolean;
      updateAttributes(type: string, attrs: Record<string, unknown>): boolean;
    };
    chain(): FluteRtChain;
    isActive(name: string | Record<string, unknown>, attrs?: Record<string, unknown>): boolean;
    getAttributes(name: string): Record<string, any>;
    getHTML(): string;
    getText(options?: { blockSeparator?: string }): string;
    getJSON(): FluteRtJson;
    setEditable(editable: boolean, emitUpdate?: boolean): void;
    on(event: string, fn: (props: { editor: FluteRtEditor }) => void): unknown;
    off(event: string, fn: (props: { editor: FluteRtEditor }) => void): unknown;
    registerPlugin(plugin: unknown): void;
    destroy(): void;
    /** variables.js: where the open `{` trigger starts and which one was dismissed. */
    _rtVarState?: { from: number; dismissed: number };
    /** buttons.js: inserts an e-mail button at the caret. */
    _rtButtons?: { insert(): void };
    /** ai-kit.js: the in-document AI card. */
    __rtAiWidget?: FluteRtAiWidget;
  }
  interface FluteRtEditorOptions {
    element: HTMLElement;
    extensions: FluteRtExtension[];
    content: string;
    autofocus?: boolean;
    editable?: boolean;
    editorProps?: Record<string, unknown>;
    onUpdate?(props: { editor: FluteRtEditor }): void;
    onSelectionUpdate?(props: { editor: FluteRtEditor }): void;
    onFocus?(): void;
    onBlur?(): void;
  }
  interface FluteRtExtension { configure(options: Record<string, unknown>): FluteRtExtension }
  /** window.TipTapBundle (public/assets/js/libs/tiptap-editor.js). */
  interface FluteTipTapBundle {
    Editor: new (options: FluteRtEditorOptions) => FluteRtEditor;
    StarterKit: FluteRtExtension;
    CharacterCount: FluteRtExtension;
    Placeholder: FluteRtExtension;
    Underline: FluteRtExtension;
    TextAlign: FluteRtExtension;
    Link: FluteRtExtension;
    /** The bundle exports no Node class: a node is made through a bundled node's own class. */
    Image: FluteRtExtension & { constructor: { create(spec: Record<string, unknown>): FluteRtExtension } };
    Table: FluteRtExtension;
    TableRow: FluteRtExtension;
    TableCell: FluteRtExtension;
    TableHeader: FluteRtExtension;
    TaskList: FluteRtExtension;
    TaskItem: FluteRtExtension;
    Youtube: FluteRtExtension;
    Color: FluteRtExtension;
    TextStyle: FluteRtExtension;
    Highlight: FluteRtExtension;
    Superscript: FluteRtExtension;
    Subscript: FluteRtExtension;
    Focus: FluteRtExtension;
    marked: { parse(markdown: string): string };
  }

  /** Pickr colour picker (window.Pickr once loaded). */
  interface FluteRtPickr {
    on(event: 'change', fn: (color: { toHEXA(): { toString(): string } } | null) => void): void;
    setColor(color: string, silent?: boolean): void;
  }
  interface FluteRtPickrLib { create(options: Record<string, unknown>): FluteRtPickr }
  interface FluteRtAssetLoader { ensure(name: string, cb: () => void, root?: ParentNode | null): void }
  /** The A11yDialog instance an admin editor modal is driven by. */
  interface FluteRtDialog { show(): void; hide(): void; destroy(): void; on(type: string, fn: () => void): unknown }

  /** Expando state the editor keeps on its own elements. */
  interface FluteRtElement extends HTMLElement {
    /** Toolbar: aborts the document listeners of its editor. */
    _rtAc?: AbortController;
    _rtDdBound?: boolean;
    _rtDdClose?: () => void;
    /** Overflow box / colour picker: bound once. */
    _rtBound?: boolean;
    /** Portalled menu: the comment marking its home. */
    _rtDdHome?: Comment | null;
    _rtColorHome?: Comment | null;
    /** Colour picker: its menu while portalled to body. */
    _rtColorMenu?: FluteRtElement | null;
    /** Fullscreen wrapper. */
    _fsPlaceholder?: Comment | null;
    _fsEsc?: (e: KeyboardEvent) => void;
    /** Admin editor modal. */
    dialogInstance?: FluteRtDialog;
    /** ai.js: the live editor of a re-initialised wrapper. */
    __rtAi?: { editor: FluteRtEditor; format: string };
  }

  /** One `data-variables` entry. */
  interface FluteRtVarDef { name: string; label?: string; description?: string; sample?: string }
  interface FluteRtVarConfig {
    list: FluteRtVarDef[];
    byName: Record<string, FluteRtVarDef | undefined>;
    find: RegExp;
    open: RegExp;
    write: (name: string) => string;
  }

  /** A toolbar config entry: a button name, a separator or a group. */
  type FluteRtToolbarItem = string | FluteRtToolbarGroup;
  interface FluteRtToolbarGroup {
    group?: string;
    type?: 'dropdown' | 'color' | 'overflow' | 'slot' | 'spacer';
    name?: string;
    label?: string;
    icon?: string;
    mode?: string;
    items?: (string | FluteRtToolbarOption)[];
    rows?: (string | FluteRtToolbarGroup)[];
  }
  /** A dropdown entry: the action it runs and its label. */
  interface FluteRtToolbarOption { name: string; label: string; icon?: string }
  /** What a toolbar action needs besides the editor. */
  interface FluteRtActionContext {
    modals: FluteRtModals;
    uploader: FluteRtUploader;
    toolbar: FluteRtElement;
    uploadUrl?: string;
    toggleFullscreen(): void;
    insertButton?: () => void;
  }
  interface FluteRtToolbar {
    getConfig(textarea: Element): FluteRtToolbarItem[];
    build(config: FluteRtToolbarItem[], uploadEnabled: boolean, editorId: string): FluteRtElement;
    execAction(editor: FluteRtEditor, action: string | undefined, ctx: FluteRtActionContext): void;
    updateState(editor: FluteRtEditor, toolbar: HTMLElement): void;
    cleanupDropdowns(editorId: string): void;
    bindDropdowns?(toolbarEl: FluteRtElement, editor: FluteRtEditor, ctx: FluteRtActionContext): void;
    bindOverflow?(toolbarEl: FluteRtElement): void;
  }
  /** The admin toolbar: toolbar.js plus the toolbar-presets.js and toolbar-menus.js chunks copied onto it. */
  interface FluteRtAdminToolbar extends FluteRtToolbar {
    Icons: Record<string, string>;
    _t(key: string, fallback?: string): string;
    getMarkdown(): FluteRtToolbarItem[];
    getCompact(textarea: Element): FluteRtToolbarItem[];
    getDefault(): FluteRtToolbarItem[];
    _title(name: string): string;
    _keyboard(toolbar: HTMLElement): void;
    _btn(name: string): HTMLElement;
    _overflow(config: FluteRtToolbarGroup, editorId: string): HTMLElement;
    _dropdown(config: FluteRtToolbarGroup, editorId: string): HTMLElement;
    _colorPicker(config: FluteRtToolbarGroup, editorId: string): HTMLElement;
    bindDropdowns(toolbarEl: FluteRtElement, editor: FluteRtEditor, ctx: FluteRtActionContext): void;
    bindOverflow(toolbarEl: FluteRtElement): void;
  }

  interface FluteRtModals {
    showLink(editor: FluteRtEditor): void;
    showTable(editor: FluteRtEditor): void;
    showYoutube(editor: FluteRtEditor): void;
    showImageAlt(editor: FluteRtEditor): void;
  }
  /** Admin: images through the media library; theme: uploads to the field's own URL. */
  interface FluteRtUploader {
    setup(editor: FluteRtEditor, wrapper?: HTMLElement, uploadUrl?: string): void;
    trigger(editor: FluteRtEditor, toolbar?: Element, uploadUrl?: string): void;
  }

  type FluteRtBubbleType = 'text' | 'link' | 'image';
  type FluteRtIconFn = (name: string) => string;
  /** BubbleManager: bubble-menu.js plus the bubble-position.js chunk copied onto it. */
  interface FluteRtBubble {
    elements: Partial<Record<FluteRtBubbleType, HTMLElement>>;
    _cleanups: Partial<Record<string, () => void>>;
    _visible: Partial<Record<FluteRtBubbleType, boolean>>;
    _wrapper: HTMLElement | null;
    _editor: FluteRtEditor | null;
    _modals: FluteRtModals | null;
    _t(key: string, fallback?: string): string;
    _h(key: string, fallback?: string): string;
    createElements(wrapper: HTMLElement): Partial<Record<FluteRtBubbleType, HTMLElement>>;
    bindEvents(editor: FluteRtEditor, modals: FluteRtModals): void;
    destroy(): void;
    _el(className: string): HTMLElement;
    _createTextBubble(wrapper: HTMLElement, icon: FluteRtIconFn): HTMLElement;
    _colorDropdownHtml(mode: string, label: string, icon: FluteRtIconFn): string;
    _bindTextEvents(editor: FluteRtEditor, modals: FluteRtModals): void;
    _updateTextState(): void;
    _createLinkBubble(wrapper: HTMLElement, icon: FluteRtIconFn): HTMLElement;
    _bindLinkEvents(editor: FluteRtEditor, modals: FluteRtModals): void;
    _updateLinkDisplay(): void;
    _createImageBubble(wrapper: HTMLElement, icon: FluteRtIconFn): HTMLElement;
    _bindImageEvents(editor: FluteRtEditor, modals: FluteRtModals): void;
    _getImageContainer(): Element | null;
    _setImageParentAlign(editor: FluteRtEditor | null, align: string | undefined): void;
    _updateBubbles(): void;
    _toggleBubble(type: FluteRtBubbleType, show: boolean): void;
    _hideBubble(type: FluteRtBubbleType): void;
    _getRefElement(type: FluteRtBubbleType): FluteAnchor | null;
    _isRefVisible(refEl: FluteAnchor | null): boolean;
    _boundary(): { x: number; y: number; width: number; height: number } | null;
    _startPositioning(type: FluteRtBubbleType, refEl: FluteAnchor): void;
    _stopPositioning(type: FluteRtBubbleType): void;
  }

  interface FluteRtTableAction { type?: 'separator'; label?: string; cmd?: FluteRtTableCommand; danger?: boolean }
  /** TableControls: table-controls.js plus the table-menus.js chunk copied onto it. */
  interface FluteRtTableControls {
    editor: FluteRtEditor;
    wrapper: HTMLElement;
    contentArea: HTMLElement | null;
    _overlay: HTMLElement | null;
    _contextMenu: HTMLElement | null;
    _gripDropdown: HTMLElement | null;
    _visible: boolean;
    _hoverTW: Element | null;
    _selTW: Element | null;
    _raf?: number | null;
    _leaveTimer?: number;
    _boundUpdate: () => void;
    _boundHideMenus: (e: MouseEvent) => void;
    _boundCtxMenu: (e: MouseEvent) => void;
    _boundMouseMove: (e: MouseEvent) => void;
    _boundMouseLeave: () => void;
    _boundScroll: () => void;
    _boundKeydown: (e: KeyboardEvent) => void;
    _t(key: string, fallback?: string): string;
    _selectionTW(): Element | null;
    _activeTW(): Element | null;
    _createOverlay(): void;
    _bindEvents(): void;
    _onMouseMove(e: MouseEvent): void;
    _onMouseLeave(): void;
    _onGlobalDown(e: MouseEvent): void;
    _onKeydown(e: KeyboardEvent): void;
    _scheduleUpdate(): void;
    _doUpdate(): void;
    _renderColumnGrips(table: HTMLTableElement, tRect: DOMRect, gW: number, gH: number): void;
    _renderRowGrips(table: HTMLTableElement, tRect: DOMRect, gW: number, gH: number): void;
    _renderAddColumnBtn(table: HTMLTableElement, tRect: DOMRect, gW: number, gH: number, pad: number): void;
    _renderAddRowBtn(table: HTMLTableElement, tRect: DOMRect, gW: number, gH: number, pad: number): void;
    _showColumnDropdown(gripBtn: HTMLElement, cell: Element): void;
    _showRowDropdown(gripBtn: HTMLElement, row: Element): void;
    _buildDropdown(actions: FluteRtTableAction[], anchorBtn: HTMLElement): HTMLElement;
    _hideGripDropdown(): void;
    _focusCellAt(cell: Element): void;
    _focusLastCell(table: HTMLTableElement, direction: 'row' | 'col'): void;
    _onContextMenu(e: MouseEvent): void;
    _showContextMenu(x: number, y: number): void;
    _hideContextMenu(): void;
    destroy(): void;
  }

  /** The form field an editor writes to: a textarea, or an input for a one-line plain editor. */
  type FluteRtField = HTMLTextAreaElement | HTMLInputElement;
  /** One live editor of window.fluteRichTextEditor.instances. */
  interface FluteRtInstance {
    editor: FluteRtEditor;
    wrapper: HTMLElement;
    textarea: FluteRtField;
    bubble: { destroy(): void };
    tableControls: FluteRtTableControls | null;
    toolbar?: FluteRtElement;
    statusbar?: HTMLElement;
    ctx?: FluteRtActionContext;
    uploadUrl?: string;
    uploadEnabled?: boolean;
    /** Admin: how the stored value is written back, and whether anyone has edited since load. */
    serialize?: (editor: FluteRtEditor) => string;
    format?: string;
    changed?: boolean;
  }
  type FluteRtTarget = string | ParentNode | NodeListOf<Element> | Element[] | undefined;
  /** window.fluteRichTextEditor of the admin: main.js plus the main-fields.js and main-events.js chunks. */
  interface FluteRtRegistry {
    instances: Record<string, FluteRtInstance | undefined>;
    toolbarBuilder: FluteRtAdminToolbar;
    modals: FluteRtModals;
    uploader: FluteRtUploader;
    isMarkdown(content: string): boolean;
    initialize(target?: FluteRtTarget): void;
    _initEditor(textarea: FluteRtField): void;
    _serializer(format: string, vars: FluteRtVarConfig | null): (editor: FluteRtEditor) => string;
    _write(id: string, field: FluteRtField, value: string): void;
    _value(inst: FluteRtInstance): string;
    _initPlain(field: FluteRtField, vars: FluteRtVarConfig | null): void;
    _destroyWithField(id: string, field: FluteRtField): void;
    _toggleFullscreen(wrapper: FluteRtElement): void;
    destroyInstance(id: string): void;
    destroy(container?: string | ParentNode | null): void;
    updateEditorsTheme(): void;
    saveContent(container: ParentNode | null | undefined): void;
    _setupThemeObserver(): void;
    _setupEventListeners(): void;
    _setupEditorObserver(): void;
  }

  interface FluteRtAiAction { id: string; group: string; label: string; icon?: string; seg?: boolean; sub?: boolean; lang?: string; flat?: string }
  interface FluteRtAiCommand { action: string; lang?: string; instruction?: string }
  interface FluteRtAiAnchor { left: number; top: number; bottom: number; boundLeft: number; boundRight: number }
  interface FluteRtAiWidget { show(pos: number, dom: HTMLElement): void; hide(): void }
  interface FluteRtAiTarget { kind: 'cursor' | 'sel' | 'all'; from: number; to: number }
  interface FluteRtAiPayload { action: string; lang: string; instruction: string; humanize: boolean; text?: string; format?: string; avoid?: string }
  interface FluteRtAiPaletteOptions {
    anchor: () => FluteRtAiAnchor | null;
    hasText: boolean;
    targets: { code: string; name: string }[];
    scope: string;
    keyboard?: boolean;
    onRun: (cmd: FluteRtAiCommand) => void;
    onClose?: () => void;
  }
  interface FluteRtAiProposalOptions {
    editor: FluteRtEditor;
    wrapper: HTMLElement;
    target: FluteRtAiTarget;
    format: string;
    payload: FluteRtAiPayload;
    empty?: boolean;
  }
  /** FluteRichText.ai: ai-kit.js, ai-palette.js and ai-proposal.js fill it in that order. */
  interface FluteRtAi {
    t(key: string, fallback: string): string;
    icon(name: string): string;
    localeOf(el: Element): { code: string; name: string };
    langLabel(l: { code: string; name: string }): string;
    translateTargets(el: Element): { code: string; name: string }[];
    actions(hasText: boolean, targets: { code: string; name: string }[]): FluteRtAiAction[];
    matches(a: FluteRtAiAction, q: string): boolean;
    humanize(): boolean;
    setHumanize(on: boolean): void;
    mark(name: string, view: FluteRtView, from: number | null, to?: number): void;
    unmark(name: string): void;
    widget(editor: FluteRtEditor): FluteRtAiWidget | null;
    esc(s: string): string;
    textToHtml(text: string, block?: boolean): string;
    safeHtml(html: string): string;
    errorText(err: unknown): string;
    stream(
      payload: FluteRtAiPayload,
      on: { delta: (s: string) => void; done: (s: string) => void; error: (e: unknown) => void },
      signal: AbortSignal,
    ): Promise<void>;
    palette: { open(o: FluteRtAiPaletteOptions): void; close(): void; isOpen(): boolean };
    proposal: { start(o: FluteRtAiProposalOptions): void; isOpen(): boolean; cancel(): void };
  }

  /** window.FluteRichText: every file of the editor adds its part; the admin has more parts than the theme. */
  interface FluteRtNs {
    i18n?: Record<string, string | undefined>;
    /** Content locales offered by the AI translate action (admin). */
    locales?: { code: string; name: string }[];
    Icons: Record<string, string>;
    icon(name: string): string;
    ensurePickr(cb: () => void): void;
    bindColorPicker(picker: Element, editor: FluteRtEditor): void;
    createPickr(container: HTMLElement, initialColor: string, onChange: (hex: string) => void): FluteRtPickr | null;
    closeColorMenu?(picker: Element | null): void;
    createExtensions(textarea: Element, T: FluteTipTapBundle, vars?: FluteRtVarConfig | null): FluteRtExtension[];
    ImageUploader: new () => FluteRtUploader;
    ToolbarBuilder: new () => FluteRtToolbar;
    ToolbarPresetsMixin?: { prototype: object };
    ToolbarMenusMixin?: { prototype: object };
    Modals: new () => FluteRtModals;
    _modals?: FluteRtModals;
    BubbleManager: new () => FluteRtBubble;
    BubblePositionMixin?: { prototype: object };
    TableControls?: new (editor: FluteRtEditor, wrapper: HTMLElement) => FluteRtTableControls;
    TableMenusMixin?: { prototype: object };
    EditorFieldsMixin?: { prototype: object };
    EditorEventsMixin?: { prototype: object };

    varConfig?: (el: Element) => FluteRtVarConfig | null;
    tokenizeHtml(html: string, cfg: FluteRtVarConfig): string;
    untokenizeHtml(html: string, cfg: FluteRtVarConfig): string;
    textToHtml(text: string): string;
    variableChip(name: string, cfg: FluteRtVarConfig): HTMLElement;
    variableNode(T: FluteTipTapBundle, cfg: FluteRtVarConfig): FluteRtExtension;
    unknownVariables(editor: FluteRtEditor, cfg: FluteRtVarConfig): string[];
    closeVariableMenu(): void;
    attachVariables(editor: FluteRtEditor, cfg: FluteRtVarConfig, host: HTMLElement): void;
    variableToolbar(editor: FluteRtEditor, cfg: FluteRtVarConfig, toolbar: HTMLElement, wrapper: HTMLElement): void;

    buttonsOn?: (el: Element) => boolean;
    buttonText(label: string, url: string): string;
    tokenizeButtons(html: string): string;
    emailButtonNode(T: FluteTipTapBundle): FluteRtExtension;
    attachButtons(editor: FluteRtEditor, host: HTMLElement, field: HTMLElement, vars: FluteRtVarConfig | null): void;

    Markdown: { serialize(json: FluteRtJson | null | undefined, writeVar?: ((name: string) => string) | null): string };
    ai: FluteRtAi;
    AiAssist?: { attach(editor: FluteRtEditor, toolbarEl: HTMLElement, wrapper: HTMLElement, textarea: FluteRtField): void };
  }

  interface Window {
    /** @see public/assets/js/libs/tiptap-editor.js */
    TipTapBundle?: FluteTipTapBundle;
    /** Inline in app/Core/Modules/Admin/Resources/views/ui/shell-chrome.blade.php */
    AdminAssetLoader?: FluteRtAssetLoader;
  }
}
