// @ts-check

(function () {
    'use strict';

    const floatingLib = () => window.FloatingUIDOM;
    const { computePosition, offset, flip, shift, autoUpdate } =
        /** @type {FluteFloatingUIDOM} */ (floatingLib() || {});

    // Any link straight to a profile in page content opens the card: modules print names without the marker.
    // Menus and the site frame keep plain navigation; `data-no-user-card` opts a link out.
    const PROFILE_PATH = /\/profile\/(?!settings\b|search\b|editor\b|cosmetics\b|privacy\b|social\b)[^/?#]+\/?$/;
    /** @param {EventTarget | null} target @returns {HTMLAnchorElement | null} */
    const cardTrigger = (target) => {
        const link = target instanceof Element ? target.closest('a[href*="/profile/"]') : null;
        if (!(link instanceof HTMLAnchorElement) || link.hasAttribute('data-no-user-card')) return null;
        if (link.hasAttribute('data-user-card')) return link;
        if (link.closest('header, nav, [role="menu"], .dropdown, .popover, .navbar, .sidebar-nav')) return null;
        try {
            const u = new URL(link.href, window.location.origin);
            return u.origin === window.location.origin && u.search === '' && PROFILE_PATH.test(u.pathname) ? link : null;
        } catch {
            return null;
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (!floatingLib()) {
            console.error("FloatingUIDOM library is not loaded");
            return;
        }
    
        if (window.matchMedia && window.matchMedia('(max-width: 480px)').matches) {
            return;
        }

        const miniProfileEl = /** @type {HTMLElement} */ (document.getElementById('user-card'));
        const miniProfileInner = /** @type {HTMLElement} */ (document.getElementById('user-card-inner'));
    
        if (!miniProfileEl || !miniProfileInner) {
            return;
        }
    
        const overlay = document.createElement('div');
        overlay.className = 'user-card-overlay';
        document.body.appendChild(overlay);
    
        /** @type {Element | null} */ let activeTrigger = null;
        /** @type {number | undefined} */ let hoverTimeout = undefined;
        /** @type {number | undefined} */ let hideTimeout = undefined;
        /** @type {(() => void) | null} */ let cleanupAutoUpdate = null;
        let isAnimating = false;
        /** @type {Record<string, string>} */ const profileCache = {};
        /** @type {Record<string, number>} */ let cacheExpiry = {};
        let currentPlacement = 'right';
        let interactionType = 'hover'; // 'hover' or 'click'
    
        const CACHE_LIFETIME = 5 * 60 * 1000;
        const HOVER_DELAY = 200;
        const HOVER_OUT_DELAY = 200;

        miniProfileEl.setAttribute('aria-hidden', 'true');
        miniProfileEl.setAttribute('tabindex', '-1');
    
        miniProfileEl.style.transform = 'scale(1)';

        /** @param {Element} el */ function resetPlacementClasses(el) {
            el.classList.remove(
                'from-right',
                'from-left',
                'from-top',
                'from-bottom',
            );
        }

        /** @param {Element} el @param {string} placement */
        function applyPlacementClass(el, placement) {
            resetPlacementClasses(el);
        
            if (placement.startsWith('right')) {
                el.classList.add('from-right');
            } else if (placement.startsWith('left')) {
                el.classList.add('from-left');
            } else if (placement.startsWith('top')) {
                el.classList.add('from-top');
            } else if (placement.startsWith('bottom')) {
                el.classList.add('from-bottom');
            } else {
                el.classList.add('from-right');
            }
        }

        function showOverlay() {
            overlay.classList.add('active');
        }

        function hideOverlay() {
            overlay.classList.remove('active');
        }

        /** @param {{ keepContent?: boolean } | Event} [opts] */ function hideMiniProfile(opts) {
            const keepContent = opts && 'keepContent' in opts && opts.keepContent;
            if (!miniProfileEl.classList.contains('active') || isAnimating) return;
        
            isAnimating = true;
            miniProfileEl.classList.remove('active');
            miniProfileEl.classList.add('hide');
            miniProfileEl.setAttribute('aria-hidden', 'true');
            hideOverlay();
        
            const finishHide = () => {
                if (miniProfileEl.classList.contains('hide')) {
                    if (!keepContent) {
                        miniProfileInner.innerHTML = '';
                    }
                    miniProfileEl.classList.remove('hide');
                    miniProfileEl.style.top = '0';
                    miniProfileEl.style.left = '0';
                    resetPlacementClasses(miniProfileEl);
                }
                isAnimating = false;
            };

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                finishHide();
            } else {
                miniProfileEl.addEventListener('animationend', finishHide, {
                    once: true,
                });
            }
        
            if (cleanupAutoUpdate) {
                cleanupAutoUpdate();
                cleanupAutoUpdate = null;
            }
        
            activeTrigger = null;
            interactionType = 'hover';
        }

        /** @param {Element} triggerEl @param {string} username @param {string} [type] */
        async function showMiniProfile(triggerEl, username, type = 'hover') {
            if (isAnimating) return;
        
            if (!document.body.contains(triggerEl)) {
                if (miniProfileEl.classList.contains('active')) {
                    hideMiniProfile();
                }
                return;
            }
        
            if (activeTrigger === triggerEl && miniProfileEl.classList.contains('active')) {
                hideMiniProfile();
                return;
            }
        
            clearTimeout(hideTimeout);
            interactionType = type;
        
            if (activeTrigger && activeTrigger !== triggerEl) {
                if (miniProfileEl.classList.contains('active')) {
                    hideMiniProfile();
                    await new Promise(resolve => setTimeout(resolve, 200));
                } else {
                    miniProfileEl.classList.remove('active', 'hide');
                    resetPlacementClasses(miniProfileEl);
                    miniProfileInner.innerHTML = '';
                    if (cleanupAutoUpdate) {
                        cleanupAutoUpdate();
                        cleanupAutoUpdate = null;
                    }
                }
            }
        
            activeTrigger = triggerEl;
        
            if (type === 'click') {
                showOverlay();
            }
        
            miniProfileInner.innerHTML = `
            <div class="dc-card dc-skeleton">
                <div class="skeleton dc-sk-banner"></div>
                <div class="skeleton dc-sk-avatar"></div>
                <div class="dc-card__body">
                    <div class="skeleton dc-sk-name"></div>
                    <div class="skeleton dc-sk-sub"></div>
                    <div class="dc-sk-roles">
                        <div class="skeleton dc-sk-role-pill"></div>
                        <div class="skeleton dc-sk-role-pill"></div>
                        <div class="skeleton dc-sk-role-pill" style="width:44px"></div>
                    </div>
                    <div class="skeleton dc-sk-msg"></div>
                </div>
            </div>`;
            miniProfileEl.classList.remove('hide');
            isAnimating = true;
        
            try {
                if (!document.body.contains(triggerEl)) {
                    throw new Error("Trigger element removed from DOM");
                }
            
                const { placement } = await updatePosition(triggerEl);
                currentPlacement = placement;
                applyPlacementClass(miniProfileEl, placement);
                miniProfileEl.classList.add('active', 'showing');
                miniProfileEl.setAttribute('aria-hidden', 'false');
            
                let html;
                try {
                    html = await loadMiniProfile(username);
                    if (html.includes('error-message')) {
                        throw new Error('Failed to load profile data');
                    }
                } catch (e) {
                    hideMiniProfile();
                    isAnimating = false;
                    return;
                }
            
                if (!document.body.contains(triggerEl) || activeTrigger !== triggerEl) {
                    hideMiniProfile();
                    isAnimating = false;
                    return;
                }
            
                miniProfileInner.innerHTML = html;
                if (window.htmx) {
                    window.htmx.process(miniProfileInner);
                }
            
                cleanupAutoUpdate = autoUpdate(triggerEl, miniProfileEl, async () => {
                    if (!activeTrigger) return;
                
                    if (!document.body.contains(triggerEl)) {
                        hideMiniProfile();
                        return;
                    }
                
                    try {
                        const { placement: newPlacement } = await computeAndUpdatePosition(
                            triggerEl,
                        );
                        if (newPlacement !== currentPlacement) {
                            currentPlacement = newPlacement;
                            if (!miniProfileEl.classList.contains('showing')) {
                                applyPlacementClass(miniProfileEl, newPlacement);
                            }
                        }
                    } catch (error) {
                        console.error('Error updating position:', error);
                        if (!document.body.contains(triggerEl)) {
                            hideMiniProfile();
                        }
                    }
                });
            
                miniProfileEl
                    .querySelectorAll('.user-card-avatar')
                    .forEach((el) => {
                        el.addEventListener('click', hideMiniProfile);
                    });
            
                miniProfileEl
                    .querySelectorAll('.uc-profile-btn')
                    .forEach((el) => {
                        el.addEventListener('click', () => {
                            hideMiniProfile({ keepContent: true });
                            setTimeout(() => { miniProfileInner.innerHTML = ''; }, 500);
                        });
                    });
                // remove showing flag after initial paint
                requestAnimationFrame(() => miniProfileEl.classList.remove('showing'));
                
            } catch (error) {
                console.error('Error showing mini profile:', error);
                hideMiniProfile();
            } finally {
                isAnimating = false;
            }
        }

        /** @param {string} username @returns {Promise<string>} */
        async function loadMiniProfile(username) {
            const now = Date.now();
            if (profileCache[username] && cacheExpiry[username] > now) {
                return profileCache[username];
            }
        
            try {
                const r = await fetch(u(`profile/${username}/mini`));
                if (!r.ok) {
                    throw new Error(`Failed to load profile: ${r.status}`);
                }
                const t = await r.text();
            
                profileCache[username] = t;
                cacheExpiry[username] = now + CACHE_LIFETIME;
            
                return t;
            } catch (e) {
                console.error(`Error loading profile for ${username}:`, e);
                throw e;
            }
        }

        /** @param {HTMLAnchorElement | null} link */ function getUsernameFromLink(link) {
            if (!link) return null;
            try {
                const u = new URL(link.href, window.location.origin);
                const p = u.pathname.split('/');
                const idx = p.findIndex((v) => v === 'profile');
                if (idx < 0) return null;
                const seg = p[idx + 1];
                if (!seg || seg === 'settings') return null;
                if (seg === 'search') {
                    const val = p[idx + 2];
                    return val || null;
                }
                return seg;
            } catch (e) {
                console.error('Error parsing link URL:', e);
                return null;
            }
        }

        /** @param {Element} triggerEl */ async function updatePosition(triggerEl) {
            return computeAndUpdatePosition(triggerEl);
        }

        /** @param {Element} triggerEl */ async function computeAndUpdatePosition(triggerEl) {
            try {
                if (!document.body.contains(triggerEl)) {
                    throw new Error("Trigger element is not in the DOM");
                }
            
                const r = await computePosition(triggerEl, miniProfileEl, {
                    placement: 'right',
                    strategy: 'fixed',
                    middleware: [offset(10), flip(), shift({ padding: 8 })],
                });
            
                const { x, y, placement } = r;
            
                miniProfileEl.style.position = 'fixed';
                miniProfileEl.style.left = `${Math.round(x)}px`;
                miniProfileEl.style.top = `${Math.round(y)}px`;
                miniProfileEl.style.transform = 'scale(1)';
            
                return { x, y, placement };
            } catch (error) {
                console.error('Error computing position:', error);
                if (!document.body.contains(triggerEl) && miniProfileEl.classList.contains('active')) {
                    hideMiniProfile();
                }
                return { x: 0, y: 0, placement: 'right' };
            }
        }
    
        /** @template {unknown[]} A @param {(...args: A) => void} fn @param {number} delay */
        const debounce = (fn, delay) => {
            /** @type {number | undefined} */ let timer = undefined;
            return (/** @type {A} */ ...args) => {
                clearTimeout(timer);
                timer = setTimeout(() => fn(...args), delay);
            };
        };

        document.addEventListener('mouseover', debounce((/** @type {MouseEvent} */ e) => {
            if (interactionType === 'click') return;
        
            const linkEl = cardTrigger(e.target);
            if (
                !linkEl ||
                linkEl === activeTrigger ||
                miniProfileEl.contains(/** @type {Node | null} */ (e.target))
            ) return;
        
            clearTimeout(hoverTimeout);
            hoverTimeout = setTimeout(async () => {
                const username = getUsernameFromLink(linkEl);
                if (!username) return;
                try {
                    await showMiniProfile(linkEl, username, 'hover');
                } catch (error) {
                    console.error('Error in hover handler:', error);
                }
            }, HOVER_DELAY);
        }, 50));

        document.addEventListener('click', (e) => {
            const linkEl = cardTrigger(e.target);
            if (linkEl) {
                if (linkEl.hasAttribute('hx-boost')) return;
                e.preventDefault();
                const username = getUsernameFromLink(linkEl);
                if (username) showMiniProfile(linkEl, username, 'click');
                return;
            }
        
            if (miniProfileEl.classList.contains('active') && 
                !miniProfileEl.contains(/** @type {Node | null} */ (e.target)) && 
                !activeTrigger?.contains(/** @type {Node | null} */ (e.target))) {
                hideMiniProfile();
                return;
            }
        });

        document.addEventListener('mouseout', (e) => {
            if (interactionType === 'click') return;
        
            clearTimeout(hoverTimeout);
            const r = /** @type {Node | null} */ (e.relatedTarget);
            if (
                activeTrigger &&
                !miniProfileEl.contains(r) &&
                !activeTrigger.contains(r)
            ) {
                hideTimeout = setTimeout(() => {
                    if (!miniProfileEl.matches(':hover')) {
                        hideMiniProfile();
                    }
                }, HOVER_OUT_DELAY);
            }
        });

        miniProfileEl.addEventListener('mouseleave', () => {
            if (interactionType === 'click') return;
        
            hideTimeout = setTimeout(() => {
                if (
                    !miniProfileEl.matches(':hover') &&
                    !activeTrigger?.matches(':hover')
                ) {
                    hideMiniProfile();
                }
            }, HOVER_OUT_DELAY);
        });

        miniProfileEl.addEventListener('mouseenter', () => {
            clearTimeout(hideTimeout);
        });
    
        overlay.addEventListener('click', () => {
            if (miniProfileEl.classList.contains('active')) {
                hideMiniProfile();
            }
        });
    
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && miniProfileEl.classList.contains('active')) {
                hideMiniProfile();
            }
        });
    
        document.addEventListener('focusin', (e) => {
            const cardLinks = Array.from(miniProfileEl.querySelectorAll('a, button, [tabindex="0"]'));
        
            if (miniProfileEl.classList.contains('active') && 
                !miniProfileEl.contains(/** @type {Node | null} */ (e.target)) && 
                !cardLinks.includes(/** @type {Element} */ (e.target))) {
                hideMiniProfile();
            }
        });
    
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden' && miniProfileEl.classList.contains('active')) {
                hideMiniProfile();
            }
        });
    
        window.addEventListener('beforeunload', () => {
            if (cleanupAutoUpdate) {
                cleanupAutoUpdate();
            }
        });
    
        function setupTriggerChecking() {
            setInterval(() => {
                if (activeTrigger && !document.body.contains(activeTrigger) && miniProfileEl.classList.contains('active')) {
                    hideMiniProfile();
                }
            }, 1000);
        }
    
        setupTriggerChecking();
    });
})();
