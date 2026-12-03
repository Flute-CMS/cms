{{--
  Native <dialog> cropper template: round or rect mask, zoom, rotate; Reset | Cancel | Submit.
--}}
<template id="image-cropper-template">
    <dialog class="image-cropper-dialog" id="image-cropper-dialog"
        aria-labelledby="image-cropper-dialog-title"
        data-unreadable="{{ __('admin.media.errors.invalid') }}">
        <div class="image-cropper" role="document">
            <header class="image-cropper__header">
                <h4 class="image-cropper__title" id="image-cropper-dialog-title">@t('def.crop_image')</h4>
                <button type="button" class="image-cropper__close" data-crop-action="cancel"
                    aria-label="{{ __('def.close') }}">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </header>

            <div class="image-cropper__body">
                <div class="image-cropper__stage" data-crop-stage>
                    <img class="image-cropper__image" alt="" draggable="false">
                    <div class="image-cropper__mask" aria-hidden="true"></div>
                </div>

                <div class="image-cropper__toolbar">
                    <button type="button" class="image-cropper__tool-btn" data-crop-action="zoom-out"
                        aria-label="{{ __('def.zoom_out') }}">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="5" y="7" width="10" height="10" rx="1.5" />
                            <path d="M9 17h8a1.5 1.5 0 0 0 1.5-1.5V9" />
                        </svg>
                    </button>

                    {{-- min/max rewritten in JS (round: full image inside circle ≈ 0.05–0.7). --}}
                    <input type="range" class="image-cropper__zoom" min="0.05" max="4" step="0.01" value="1"
                        aria-label="{{ __('def.zoom_in') }}">

                    <button type="button" class="image-cropper__tool-btn" data-crop-action="zoom-in"
                        aria-label="{{ __('def.zoom_in') }}">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
                            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="5" width="14" height="14" rx="1.5" />
                            <path d="M8 19h10a1.5 1.5 0 0 0 1.5-1.5V8" />
                        </svg>
                    </button>

                    <button type="button" class="image-cropper__tool-btn image-cropper__tool-btn--rotate"
                        data-crop-action="rotate" aria-label="{{ __('def.rotate_right') }}">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                            <path d="M21 3v6h-6" />
                        </svg>
                    </button>
                </div>
            </div>

            <footer class="image-cropper__footer">
                <button type="button" class="image-cropper__link" data-crop-action="reset">
                    @t('def.reset')
                </button>
                <div class="image-cropper__footer-actions">
                    <x-button type="secondary" size="small" class="w-auto" data-crop-action="cancel">
                        @t('def.cancel')
                    </x-button>
                    <x-button type="primary" size="small" class="w-auto" data-crop-action="apply">
                        @t('def.submit')
                    </x-button>
                </div>
            </footer>
        </div>
    </dialog>
</template>
