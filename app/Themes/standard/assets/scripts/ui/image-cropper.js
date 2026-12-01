// @ts-check

/**
 * Image cropper: dependency-free, native <dialog>, pan and zoom under a round or rect mask.
 * API:
 *   ImageCropper.open(file, { aspectRatio, round, width, height }) -> Promise<File>
 */

(function () {
    'use strict';

    "use strict";

    /**
     * @typedef {{
     *   imgEl: HTMLImageElement, stageEl: HTMLElement, naturalW: number, naturalH: number, stageW: number, stageH: number,
     *   coverScale: number, baseW: number, baseH: number, scale: number, minScale: number, maxScale: number, tx: number, ty: number,
     * }} CropSession
     * @typedef {{ x: number, y: number }} CropPoint
     */

    var MODAL_ID = "image-cropper-dialog";
    /** @type {HTMLDialogElement | null} */
    var _modalEl = null;
    /** @type {((file: File) => void) | null} */
    var _resolve = null;
    /** @type {((reason: string) => void) | null} */
    var _reject = null;
    /** @type {File | null} */
    var _file = null;
    /** @type {Partial<FluteCropOptions> | null} */
    var _opts = null;
    var _closing = false;
    /** @type {string | null} */
    var _objectUrl = null;

    /** @type {CropSession | null} */
    var S = null;

    function ensureModal() {
        if (_modalEl) return _modalEl;

        var tpl = /** @type {HTMLTemplateElement | null} */ (document.getElementById("image-cropper-template"));
        if (!tpl || !("content" in tpl) || !tpl.content.firstElementChild) return null;

        var el = /** @type {HTMLDialogElement} */ (tpl.content.firstElementChild.cloneNode(true));
        document.body.appendChild(el);
        _modalEl = el;

        el.addEventListener("cancel", function (e) {
            e.preventDefault();
            if (S) doCancel(true);
            else hideDialog();
        });

        el.addEventListener("click", function (e) {
            if (e.target === el) {
                e.preventDefault();
                if (S) doCancel();
            }
        });

        el.addEventListener("click", function (e) {
            var target = /** @type {Partial<Element> | null} */ (e.target);
            var btn = target && target.closest ? target.closest("[data-crop-action]") : null;
            if (!btn) return;
            e.preventDefault();
            var a = btn.getAttribute("data-crop-action");
            if (a === "apply") return doApply();
            if (a === "cancel") return doCancel();
            if (!S) return;
            if (a === "zoom-in") setScale(S.scale + Math.max(0.08, (S.maxScale - S.minScale) * 0.06));
            else if (a === "zoom-out") setScale(S.scale - Math.max(0.08, (S.maxScale - S.minScale) * 0.06));
            else if (a === "rotate") rotate90();
            else if (a === "reset") {
                S.scale = 1;
                S.tx = 0;
                S.ty = 0;
                syncZoom();
                applyTransform();
            }
        });

        _bindStage(el.querySelector("[data-crop-stage]"), /** @type {HTMLInputElement | null} */ (el.querySelector(".image-cropper__zoom")));

        return el;
    }

    /** @param {HTMLDialogElement | null} modal */
    function showDialog(modal) {
        if (!modal) return;
        try {
            if (typeof modal.showModal === "function") {
                if (!modal.open) modal.showModal();
                return;
            }
        } catch (err) {}
        if (typeof modal.show === "function" && !modal.open) modal.show();
        modal.setAttribute("open", "");
    }

    function hideDialog() {
        var modal = _modalEl;
        if (!modal) return;
        try {
            if (typeof modal.close === "function" && modal.open) {
                modal.close();
                return;
            }
        } catch (err) {}
        modal.removeAttribute("open");
    }

    /**
     * @param {Element | null} stage
     * @param {HTMLInputElement | null} zoom
     */
    function _bindStage(stage, zoom) {
        if (!stage) return;
        var host = /** @type {HTMLElement} */ (stage);
        /** @type {Map<number, CropPoint>} */
        var pointers = new Map();
        var pinchDist = 0;
        /** @type {CropPoint | null} */
        var last = null;

        host.addEventListener("pointerdown", function (e) {
            if (!S) return;
            host.setPointerCapture(e.pointerId);
            pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pointers.size === 2) pinchDist = _dist(pointers);
            last = { x: e.clientX, y: e.clientY };
            stage.classList.add("is-grabbing");
        });

        host.addEventListener("pointermove", function (e) {
            if (!S || !pointers.has(e.pointerId)) return;
            pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });

            if (pointers.size === 2) {
                var d = _dist(pointers);
                if (pinchDist > 0) setScale(S.scale * (d / pinchDist));
                pinchDist = d;
                return;
            }

            if (last) {
                S.tx += e.clientX - last.x;
                S.ty += e.clientY - last.y;
                last = { x: e.clientX, y: e.clientY };
                applyTransform();
            }
        });

        var up = function (/** @type {PointerEvent} */ e) {
            pointers.delete(e.pointerId);
            if (pointers.size < 2) pinchDist = 0;
            if (pointers.size === 0) {
                last = null;
                host.classList.remove("is-grabbing");
            } else {
                var p = /** @type {CropPoint} */ (pointers.values().next().value);
                last = { x: p.x, y: p.y };
            }
        };
        host.addEventListener("pointerup", up);
        host.addEventListener("pointercancel", up);

        host.addEventListener(
            "wheel",
            function (/** @type {WheelEvent} */ e) {
                if (!S) return;
                e.preventDefault();
                setScale(S.scale * (e.deltaY < 0 ? 1.06 : 0.94));
            },
            { passive: false }
        );

        if (zoom) {
            zoom.addEventListener("input", function () {
                if (!S) return;
                setScale(parseFloat(zoom.value));
            });
        }
    }

    /** @param {Map<number, CropPoint>} pointers */
    function _dist(pointers) {
        var pts = Array.from(pointers.values());
        return Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y);
    }

    /** @param {number} next */
    function setScale(next) {
        if (!S) return;
        S.scale = Math.min(S.maxScale, Math.max(S.minScale, next));
        syncZoom();
        applyTransform();
    }

    function syncZoom() {
        var zoom = /** @type {HTMLInputElement | null} */ (_modalEl && _modalEl.querySelector(".image-cropper__zoom"));
        if (!zoom || !S) return;
        // Range must track dynamic min/max (minScale can be << 1).
        zoom.min = String(S.minScale);
        zoom.max = String(S.maxScale);
        zoom.step = "0.01";
        zoom.value = String(S.scale);
    }

    function applyTransform() {
        if (!S) return;
        var dispW = S.baseW * S.scale;
        var dispH = S.baseH * S.scale;

        // When zoomed out past cover, allow panning so the crop can still move.
        var maxX = Math.max(0, Math.abs(dispW - S.stageW) / 2);
        var maxY = Math.max(0, Math.abs(dispH - S.stageH) / 2);
        S.tx = Math.min(maxX, Math.max(-maxX, S.tx));
        S.ty = Math.min(maxY, Math.max(-maxY, S.ty));

        var lx = S.stageW / 2 + S.tx - dispW / 2;
        var ly = S.stageH / 2 + S.ty - dispH / 2;
        S.imgEl.style.transform = "translate(" + lx + "px," + ly + "px) scale(" + S.scale + ")";
    }

    /** Bake a 90° CW rotation into the source image and re-init the session. */
    function rotate90() {
        if (!S) return;
        var src = S.imgEl;
        var c = document.createElement("canvas");
        c.width = S.naturalH;
        c.height = S.naturalW;
        var ctx = c.getContext("2d");
        if (!ctx) return;
        ctx.translate(c.width, 0);
        ctx.rotate(Math.PI / 2);
        ctx.drawImage(src, 0, 0);

        c.toBlob(function (blob) {
            if (!blob || !S) return;
            var next = new File([blob], (_file && _file.name) || "rotated.png", {
                type: blob.type || "image/png",
                lastModified: Date.now(),
            });
            _file = next;
            if (_objectUrl) URL.revokeObjectURL(_objectUrl);
            _objectUrl = URL.createObjectURL(next);
            src.onload = function () {
                if (!S) return;
                _initSession(src, S.stageEl || src.closest("[data-crop-stage]"));
            };
            src.src = _objectUrl;
        }, "image/png");
    }

    /**
     * @param {File} file
     * @param {Partial<FluteCropOptions>} [opts]
     * @returns {Promise<File>}
     */
    function openCropper(file, opts) {
        opts = opts || {};
        var modal = ensureModal();
        if (!modal) return Promise.reject(new Error("Image cropper template is missing"));

        var imgEl = modal.querySelector(".image-cropper__image");
        var stage = modal.querySelector(".image-cropper__stage");
        if (!(imgEl instanceof HTMLImageElement) || !(stage instanceof HTMLElement)) {
            return Promise.reject(new Error("Image cropper modal is missing required elements"));
        }

        if (S) doCancel(true);

        _file = file;
        _opts = opts;
        _closing = false;
        stage.classList.toggle("is-round", !!opts.round);

        if (opts.round) {
            stage.style.aspectRatio = "1";
        } else if (opts.aspectRatio && !isNaN(opts.aspectRatio)) {
            stage.style.aspectRatio = String(opts.aspectRatio);
        } else {
            stage.style.aspectRatio = "1";
        }

        const image = imgEl;
        return new Promise(function (/** @type {(file: File) => void} */ resolve, /** @type {(reason: string) => void} */ reject) {
            _resolve = resolve;
            _reject = reject;

            if (_objectUrl) URL.revokeObjectURL(_objectUrl);
            _objectUrl = URL.createObjectURL(file);
            image.onload = function () {
                showDialog(modal);
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        _initSession(image, stage);
                    });
                });
            };
            image.onerror = function () {
                var notyf = /** @type {FluteNotyf | undefined} */ (window.notyf);
                if (notyf) notyf.error((modal && modal.dataset.unreadable) || "");
                doCancel();
            };
            image.src = _objectUrl;
        });
    }

    /**
     * @param {HTMLImageElement} imgEl
     * @param {Element | null} stage
     */
    function _initSession(imgEl, stage) {
        if (!(stage instanceof HTMLElement)) return;
        var stageW = stage.clientWidth || stage.offsetWidth || 320;
        var stageH = stage.clientHeight || stage.offsetHeight || 320;
        if (stageW < 2) stageW = 320;
        if (stageH < 2) stageH = 320;

        var nW = imgEl.naturalWidth || 1;
        var nH = imgEl.naturalHeight || 1;
        // Display base = cover (fills the stage). scale is relative to that.
        var cover = Math.max(stageW / nW, stageH / nH);
        var contain = Math.min(stageW / nW, stageH / nH);
        var round = !!(stage.classList && stage.classList.contains("is-round"));

        // Round crop: the diagonal must fit the circle; contain would leave corners outside the ring.
        var minScale;
        if (round) {
            var diameter = Math.min(stageW, stageH);
            var diagonal = Math.hypot(nW, nH);
            // displayed diagonal at scale s = diagonal * cover * s
            minScale = diameter / (diagonal * cover);
        } else {
            minScale = contain / cover;
        }
        // Extra room so "full image" is clearly inside, not flush to the edge.
        minScale *= 0.88;
        // Never clamp min up to 0.15 — square images need ~0.62 for the circle.
        minScale = Math.max(0.05, Math.min(1, minScale));
        var maxScale = 4;

        S = {
            imgEl: imgEl,
            stageEl: stage,
            naturalW: nW,
            naturalH: nH,
            stageW: stageW,
            stageH: stageH,
            coverScale: cover,
            baseW: nW * cover,
            baseH: nH * cover,
            scale: 1,
            minScale: minScale,
            maxScale: maxScale,
            tx: 0,
            ty: 0,
        };

        imgEl.style.width = S.baseW + "px";
        imgEl.style.height = S.baseH + "px";
        syncZoom();
        applyTransform();
    }

    function doApply() {
        if (!S || !_resolve) return;

        var scaleDisp = S.coverScale * S.scale;
        var dispW = S.baseW * S.scale;
        var dispH = S.baseH * S.scale;
        var lx = S.stageW / 2 + S.tx - dispW / 2;
        var ly = S.stageH / 2 + S.ty - dispH / 2;

        // Stage viewport → source pixels (may extend past image when zoomed out).
        var srcW = S.stageW / scaleDisp;
        var srcH = S.stageH / scaleDisp;
        var srcX = -lx / scaleDisp;
        var srcY = -ly / scaleDisp;

        var targetW = _opts && _opts.width ? _opts.width : Math.max(1, Math.round(S.stageW));
        var targetH = _opts && _opts.height ? _opts.height : Math.max(1, Math.round(S.stageH));

        var canvas = document.createElement("canvas");
        canvas.width = targetW;
        canvas.height = targetH;
        var ctx = canvas.getContext("2d");
        if (!ctx) {
            doCancel();
            return;
        }
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";

        if (_opts && _opts.round) {
            ctx.beginPath();
            ctx.arc(targetW / 2, targetH / 2, Math.min(targetW, targetH) / 2, 0, Math.PI * 2);
            ctx.closePath();
            ctx.clip();
        }

        // Map source rect (possibly outside image) → dest via intersection.
        var sx0 = Math.max(0, srcX);
        var sy0 = Math.max(0, srcY);
        var sx1 = Math.min(S.naturalW, srcX + srcW);
        var sy1 = Math.min(S.naturalH, srcY + srcH);
        if (sx1 > sx0 && sy1 > sy0) {
            var dx = ((sx0 - srcX) / srcW) * targetW;
            var dy = ((sy0 - srcY) / srcH) * targetH;
            var dw = ((sx1 - sx0) / srcW) * targetW;
            var dh = ((sy1 - sy0) / srcH) * targetH;
            ctx.drawImage(S.imgEl, sx0, sy0, sx1 - sx0, sy1 - sy0, dx, dy, dw, dh);
        }

        // Prefer PNG when round (alpha), else original mime.
        var mime =
            _opts && _opts.round
                ? "image/png"
                : _file && _file.type && _file.type !== "image/svg+xml"
                  ? _file.type
                  : "image/png";

        canvas.toBlob(
            function (blob) {
                if (!blob) {
                    doCancel();
                    return;
                }
                var base = _file && _file.name ? _file.name.replace(/\.[^.]+$/, "") : "cropped";
                var ext = mime === "image/png" ? "png" : mime === "image/webp" ? "webp" : "jpg";
                var f = new File([blob], base + "." + ext, {
                    type: blob.type || mime,
                    lastModified: Date.now(),
                });
                /** @type {File & { _cropped?: boolean }} */ (f)._cropped = true;
                var cb = /** @type {(file: File) => void} */ (_resolve);
                cleanup();
                cb(f);
            },
            mime,
            0.92
        );
    }

    /** @param {boolean} [fromHide] */
    function doCancel(fromHide) {
        if (_closing) return;
        var cb = _reject;
        cleanup(fromHide);
        if (cb) cb("cancelled");
    }

    /** @param {boolean} [skipHide] */
    function cleanup(skipHide) {
        _closing = true;
        S = null;
        if (!skipHide) hideDialog();
        if (_modalEl) {
            var img = /** @type {HTMLElement | null} */ (_modalEl.querySelector(".image-cropper__image"));
            if (img) {
                if (_objectUrl) {
                    URL.revokeObjectURL(_objectUrl);
                    _objectUrl = null;
                }
                img.removeAttribute("src");
                img.style.transform = "";
                img.style.width = "";
                img.style.height = "";
            }
            var stage = _modalEl.querySelector(".image-cropper__stage");
            if (stage) stage.classList.remove("is-grabbing");
        }
        _resolve = null;
        _reject = null;
        _file = null;
        _opts = null;
        _closing = false;
    }

    window.ImageCropper = {
        open: openCropper,
        addEditButton: function () {},
        _modalId: MODAL_ID,
    };
})();
