export {};

declare global {
  /** window.notyf once kit/toast.js has run. */
  interface FluteNotyf {
    success(message: string, extra?: Record<string, unknown>): HTMLElement | null;
    error(message: string, extra?: Record<string, unknown>): HTMLElement | null;
    warning(message: string, extra?: Record<string, unknown>): HTMLElement | null;
    info(message: string, extra?: Record<string, unknown>): HTMLElement | null;
    open(options: Record<string, unknown>): unknown;
  }

  /** window.FluteTheme. @see app/Themes/standard/assets/scripts/core/utils.js */
  interface FluteThemeUtils {
    isMobileDevice(): boolean;
    csrfToken(): string | null;
    debounce(fn: (...args: any[]) => void, wait: number): (...args: any[]) => void;
    escapeHtml(value: unknown): string;
    onReady(fn: (root: ParentNode) => void): void;
    onMount(fn: (root: ParentNode) => void): void;
    findAll(root: Partial<ParentNode> | null | undefined, selector: string): Element[];
  }

  /** Shared by ui/steps-kit.js and ui/steps.js. */
  interface FluteStepsKit {
    raf(cb: FrameRequestCallback): number;
    getContainer(el: Element | null | undefined): Element | null | undefined;
    getStepsId(container: Element | null | undefined): string;
    isLinear(container: Element | null | undefined): boolean;
    getStepItems(container: Element | null | undefined): Element[];
    getActiveIndex(items: Element[]): number;
    getStepPanel(container: Element | null | undefined, stepId: string | null | undefined): Element | null;
    updateProgress(container: Element | null | undefined): void;
    updateLinearLocks(container: Element | null | undefined): void;
    validatePanel(panel: Element | null | undefined): boolean;
  }

  /** One file row of an upload field. @see app/Themes/standard/assets/scripts/ui/file-upload.js */
  interface FluteUploadEntry { id: string; file: File | null; url: string | null; name: string; isDefault?: boolean }

  /** What ui/file-upload-render.js reads from the UploadInstance its methods are copied onto. */
  interface FluteUploadHost {
    multiple: boolean;
    files: FluteUploadEntry[];
    fileList: HTMLElement;
    _batchIndex: number;
    _t(key: string, fallback: string): string;
    _formatSize(bytes: number): string;
    _removeFile(id: string): void;
    _syncInput(): void;
    _bindReorder(li: HTMLElement): void;
    _commitReorder(): void;
  }

  /** The row renderer ui/file-upload-render.js copies onto UploadInstance. */
  interface FluteUploadRender { _renderFile(entry: FluteUploadEntry): void }

  /** Crop settings an upload field passes to window.ImageCropper. */
  interface FluteCropOptions { aspectRatio: number; round: boolean; width?: number; height?: number }

  /** window.ImageCropper. @see app/Themes/standard/assets/scripts/ui/image-cropper.js */
  interface FluteImageCropper {
    open(file: File, opts?: Partial<FluteCropOptions>): Promise<File>;
    addEditButton(pond: FlutePond, container: Element, config: FluteCropOptions): void;
  }

  /** The part of the FilePond library core/filepond.js uses. */
  interface FlutePondItem { id: string; origin: number; file: File & { _cropped?: boolean } }
  interface FlutePond {
    onaddfile: ((error: unknown, item: FlutePondItem | null) => void) | null;
    destroy(): void;
    removeFile(id: string, options?: { revert?: boolean }): void;
    addFile(source: File): Promise<unknown>;
  }
  interface FluteFilePondLib {
    create(element: Element, options?: Record<string, unknown>): FlutePond;
    registerPlugin(...plugins: unknown[]): void;
  }
  /** Set by assets/js/libs/filepond.js and its plugins once the asset loader has fetched them. */
  var FilePond: FluteFilePondLib | undefined;
  var FilePondPluginImagePreview: unknown;
  var FilePondPluginFileValidateType: unknown;
  var FilePondPluginFileValidateSize: unknown;
  var FilePondPluginImageExifOrientation: unknown;

  /** window.Upload. @see app/Themes/standard/assets/scripts/ui/file-upload.js */
  interface FluteUploadManager {
    instances: Map<Element, { destroy(): void }>;
    init(root?: Node | null): void;
    destroyIn(container: Node | null | undefined): void;
    destroyAll(): void;
  }


  interface Window {
    /** @see app/Themes/standard/assets/scripts/ui/steps-kit.js */
    __fluteStepsKit?: FluteStepsKit;
    /** @see app/Themes/standard/assets/scripts/ui/file-upload-render.js */
    UploadRenderMixin?: { prototype: object };
    /** Inline in app/Themes/standard/views/layouts/partials/asset-loader.blade.php */
    ThemeAssetLoader?: {
      ensure(key: string, cb: (() => void) | null, root?: ParentNode | null): void;
      loadScripts(srcs: string[], cb: () => void): void;
      scan(root?: ParentNode | null): void;
    };
  }
}
