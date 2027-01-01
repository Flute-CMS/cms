// @ts-check

(function () {
    'use strict';

    function setGlowColor() {
        const img = document.getElementById('avatar-image');
        const container = document.getElementById('avatar-container');

        if (!(img instanceof HTMLImageElement) || !(container instanceof HTMLElement)) {
            return;
        }
        const host = container;

        /**
         * @param {number} r
         * @param {number} g
         * @param {number} b
         */
        function getLuminance(r, g, b) {
            return 0.299 * r + 0.587 * g + 0.114 * b;
        }

        /**
         * @param {HTMLImageElement} image
         * @returns {number[]}
         */
        function getDominantColor(image) {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            if (!ctx || image.naturalWidth === 0 || image.naturalHeight === 0) {
                return [0, 0, 0];
            }

            canvas.width = image.naturalWidth;
            canvas.height = image.naturalHeight;

            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);

            try {
                const imageData = ctx.getImageData(
                    0,
                    0,
                    canvas.width,
                    canvas.height,
                );
                const data = imageData.data;

                /** @type {Record<string, number>} */
                const colorCount = {};
                let maxCount = 0;
                let dominantColor = [0, 0, 0];

                for (let i = 0; i < data.length; i += 4) {
                    const r = data[i];
                    const g = data[i + 1];
                    const b = data[i + 2];
                    const a = data[i + 3];

                    if (a === 0) continue;

                    const key = `${Math.round(r / 10) * 10},${
                    Math.round(g / 10) * 10
                },${Math.round(b / 10) * 10}`;

                    const luminance = getLuminance(r, g, b);
                    if (luminance < 40 || luminance > 215) continue;

                    colorCount[key] = (colorCount[key] || 0) + 1;

                    if (colorCount[key] > maxCount) {
                        maxCount = colorCount[key];
                        dominantColor = key.split(',').map(Number);
                    }
                }

                return dominantColor;
            } catch (error) {
                console.error('Error accessing image data:', error);
                return [0, 0, 0];
            }
        }

        /**
         * @param {number[]} startColor
         * @param {number[]} endColor
         * @param {number} factor
         */
        function interpolateColor(startColor, endColor, factor) {
            const result = startColor.slice();
            for (let i = 0; i < 3; i++) {
                result[i] = Math.round(
                    result[i] + factor * (endColor[i] - startColor[i]),
                );
            }
            return result;
        }

        /**
         * https://gist.github.com/gre/1650294
         * @param {number} t
         */
        function easeInOutQuad(t) {
            return t < 0.5 ? 2 * t * t : -1 + (4 - 2 * t) * t;
        }

        /**
         * @param {number[]} startColor
         * @param {number[]} endColor
         * @param {number} duration
         */
        function animateGlowColorChange(startColor, endColor, duration) {
            const startTime = performance.now();

            /** @param {number} currentTime */
            function animate(currentTime) {
                const elapsed = currentTime - startTime;
                let factor = Math.min(elapsed / duration, 1);
                factor = easeInOutQuad(factor);

                const currentColor = interpolateColor(startColor, endColor, factor);
                const rgbColor = `rgb(${currentColor[0]}, ${currentColor[1]}, ${currentColor[2]})`;

                host.style.setProperty('--glow-color', rgbColor);

                if (elapsed < duration) {
                    requestAnimationFrame(animate);
                }
            }

            requestAnimationFrame(animate);
        }

        function getCurrentGlowColor() {
            const computedStyle = getComputedStyle(host);
            const glowColor = computedStyle.getPropertyValue('--glow-color').trim();

            const matches = glowColor.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
            if (matches) {
                return [
                    parseInt(matches[1]),
                    parseInt(matches[2]),
                    parseInt(matches[3]),
                ];
            }
            return [0, 0, 0];
        }

        let currentGlowColor = getCurrentGlowColor();

        function executeSetGlowColor() {
            try {
                const dominantColor = getDominantColor(/** @type {HTMLImageElement} */ (img));
                const newGlowColor = dominantColor;

                animateGlowColorChange(currentGlowColor, newGlowColor, 500);

                currentGlowColor = newGlowColor;
            } catch (error) {
                console.error('Error setting glow color:', error);
            }
        }

        if (img.complete) {
            executeSetGlowColor();
        } else {
            img.addEventListener('load', executeSetGlowColor);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setGlowColor());
    } else {
        setGlowColor();
    }

    document.addEventListener('user-change', function (e) {
        const detail = /** @type {CustomEvent<{ name: string, avatar: string, banner: string, balance: number, uri: string, email: string } | null>} */ (e).detail;
        if (!detail || typeof detail !== 'object') return;
        const { name, avatar, banner, balance, uri, email } = detail;

        const profileAvatar = document.querySelector('[data-profile-avatar]');

        if (profileAvatar instanceof HTMLImageElement) {
            profileAvatar.src = u(avatar);
        }

        const profileBanner = document.querySelector('[data-profile-banner]');

        if (profileBanner instanceof HTMLImageElement) {
            profileBanner.src = u(banner);
        }

        const profileName = document.querySelector('[data-profile-name]');

        if (profileName) {
            profileName.textContent = name;
        }

        const profileBalance = document.querySelector('[data-profile-balance]');

        if (profileBalance) {
            const formatted = new Intl.NumberFormat('ru-RU').format(balance);
            profileBalance.textContent = formatted;
        }
    
        const profileUri = document.querySelector('[data-profile-uri]');

        if (profileUri instanceof HTMLAnchorElement) {
            profileUri.href = uri;
        }

        const profileEmail = document.querySelector('[data-profile-email]');

        if (profileEmail) {
            profileEmail.textContent = email;
        }
    });

    if (window.htmx) window.htmx.onLoad(() => {
        setGlowColor();
    });

    window.addEventListener('load', () => {
        setGlowColor();
    });

    document.body.addEventListener('htmx:afterSwap', function (evt) {
        const detail = /** @type {CustomEvent<{ target?: Element, xhr?: XMLHttpRequest } | undefined>} */ (evt).detail;
        const target = detail?.target;
        const xhr = detail?.xhr;
        if (target?.id === 'tab-content' && xhr?.responseURL) {
            const urlParams = new URLSearchParams(
                new URL(xhr.responseURL).search,
            );
            const currentTab = urlParams.get('tab') || 'main';

            document
                .querySelectorAll('.profile-edit__sidebar-item')
                .forEach(function (link) {
                    link.classList.remove('active');
                });

            const activeLink = document.querySelector(
                `.profile-edit__sidebar-item[data-tab-path="${currentTab}"]`,
            );
            if (activeLink) {
                activeLink.classList.add('active');
            }
        }
    });

    var listenerAdded = false;

    /**
     * @param {string} pageURL
     * @param {string} pageTitle
     * @param {number} popupWinWidth
     * @param {number} popupWinHeight
     */
    function createSocialWind(pageURL, pageTitle, popupWinWidth, popupWinHeight) {
        let left = (screen.width - popupWinWidth) / 2;
        let top = (screen.height - popupWinHeight) / 4;

        let myWindow = window.open(
            pageURL,
            pageTitle,
            'toolbar=no, location=no, directories=no, status=no, menubar=no, resizable=yes, width=' +
                popupWinWidth +
                ', height=' +
                popupWinHeight +
                ', top=' +
                top +
                ', left=' +
                left,
        );

        return myWindow;
    }

    document.addEventListener('click', function (e) {
        const trigger = e.target instanceof Element ? e.target.closest('[data-connect]') : null;
        if (!trigger) return;

        e.preventDefault();
        let url = trigger.getAttribute('data-connect');
        let newWindow = createSocialWind(url || '', 'Social bind', 1000, 800);

        if (!listenerAdded) {
            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin) return;

                if (event.data === 'authorization_success') {
                    if (window.FluteUI && document.querySelector('[data-wire-fragment="profile-socials"]')) {
                        /** @type {any} */ (window.FluteUI).components.reload({ id: 'profile-socials' });
                    } else {
                        location.reload();
                    }
                } else if (typeof event.data === 'string' && event.data.startsWith('authorization_error:')) {
                    // The message itself may contain colons — keep everything after the prefix.
                    /** @type {FluteNotyf} */ (window.notyf).error(event.data.slice('authorization_error:'.length));
                }
            });

            listenerAdded = true;
        }
    });

    // Game link: polls while a code or claim is pending (`data-gamelink-waiting="CODE:state"`); swaps only on a state change so focus survives.
    // ponytail: plain polling (4 s, only while visible); SSE if it ever matters.
    /** @param {Element | null} root */
    function revealGameLink(root) {
        const node = root && root.querySelector('.us-claim, [data-gamelink-waiting]');
        if (!node) return;
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        node.scrollIntoView({ block: 'nearest', behavior: reduce ? 'auto' : 'smooth' });
    }

    // "Get code" re-renders the block: bring the steps into view.
    document.addEventListener('flute:ui.reloaded', function (e) {
        revealGameLink(e.target instanceof Element ? e.target : null);
    });

    // Countdowns tick locally from the seconds the server rendered (no clock skew).
    setInterval(function () {
        document.querySelectorAll('[data-countdown]').forEach(function (el) {
            const node = /** @type {HTMLElement} */ (el);
            if (!node.dataset.until) {
                node.dataset.until = String(Date.now() + Number(node.dataset.countdown || 0) * 1000);
            }
            const left = Math.max(0, Math.round((Number(node.dataset.until) - Date.now()) / 1000));
            node.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
        });
    }, 1000);

    var gameLinkPolling = false;
    setInterval(function () {
        const waiting = /** @type {HTMLElement | null} */ (document.querySelector('[data-gamelink-waiting]'));
        if (!waiting || gameLinkPolling || document.hidden || !waiting.offsetParent || !window.FluteUI || !window.Flute) {
            return;
        }
        const marker = 'data-gamelink-waiting="' + waiting.getAttribute('data-gamelink-waiting') + '"';
        gameLinkPolling = true;
        fetch(window.Flute.url('/wire') + '?_surface=profile.edit&_fragment=profile-game-link', {
            credentials: 'same-origin', cache: 'no-store',
            headers: { Accept: 'text/html' },
        })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                if (html !== null && html.indexOf(marker) === -1) {
                    /** @type {any} */ (window.FluteUI).components.replace({ target: '#us-game-link', html: html });
                    revealGameLink(document.getElementById('us-game-link'));
                }
            })
            .catch(function () {})
            .finally(function () {
                gameLinkPolling = false;
            });
    }, 4000);

    (function () {
        /**
         * @param {string} name
         * @param {string | undefined} url
         */
        function setPreviewImage(name, url) {
            if (!url) return;
            var el = /** @type {HTMLImageElement | null} */ (document.querySelector('[data-preview-' + name + ']'));
            if (el) el.src = url;
        }

        document.addEventListener('flute:upload-change', function (e) {
            /** @type {{ name?: string, url?: string }} */
            var d = /** @type {CustomEvent} */ (e).detail || {};
            if (d.name === 'avatar' || d.name === 'banner') setPreviewImage(d.name, d.url);
        });

        document.addEventListener('input', function (e) {
            var t = /** @type {HTMLInputElement | null} */ (e.target);
            if (!t || t.id !== 'name') return;
            var nameEl = /** @type {HTMLElement | null} */ (document.querySelector('[data-preview-name]'));
            if (nameEl) nameEl.textContent = t.value.trim() || nameEl.dataset.fallback || '';
        });
    })();
})();
