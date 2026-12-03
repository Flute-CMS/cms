// @ts-check
// Installer: the scenes beyond a form: the owner's pass, the password reels and the game shelf.
(function () {
    const { boot, S, $, $$, field } = window.FluteInstall;
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;

    function pass() {
        const email = field('you-email').value.trim();
        const site = field('you-site').value.trim();
        $('#pass-site').textContent = site || 'Flute';
        $('#pass-mark').textContent = (email || site || 'F')[0].toUpperCase();
        $('#pass-email').textContent = email || '—';
        $('#pass-login').textContent = field('you-login').value || '—';
    }
    ['you-email', 'you-site', 'you-login'].forEach((id) => field(id).addEventListener('input', pass));
    const card = $('.pass__card');
    $('#layer-pass').addEventListener('pointermove', (e) => {
        if (still) return;
        const box = card.getBoundingClientRect();
        const x = (e.clientX - box.left) / box.width - 0.5;
        const y = (e.clientY - box.top) / box.height - 0.5;
        card.style.setProperty('--rx', (Math.max(-1, Math.min(1, y)) * -7).toFixed(2) + 'deg');
        card.style.setProperty('--ry', (Math.max(-1, Math.min(1, x)) * 9).toFixed(2) + 'deg');
    });

    const ABC = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const letters = (/** @type {number} */ n) => [...crypto.getRandomValues(new Uint8Array(n))].map((b) => ABC[b % ABC.length]).join('');
    let rolling = 0;
    $('#you-generate').addEventListener('click', () => {
        const input = field('you-pass');
        const final = letters(14);
        const done = () => {
            input.value = final;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };
        cancelAnimationFrame(rolling);
        if (still) return done();
        const t0 = performance.now();
        const roll = (/** @type {number} */ now) => {
            const stopped = Math.floor(((now - t0) / 700) * final.length);
            if (stopped >= final.length) return done();
            input.value = final.slice(0, stopped) + letters(final.length - stopped);
            rolling = requestAnimationFrame(roll);
        };
        rolling = requestAnimationFrame(roll);
    });

    const shelf = document.getElementById('games');
    const covers = shelf ? $$('.game', shelf) : [];
    /** @param {HTMLElement} cover @param {ScrollBehavior} how */
    const centre = (cover, how) => shelf?.scrollTo({ left: cover.offsetLeft + cover.offsetWidth / 2 - shelf.clientWidth / 2, behavior: how });
    function lean() {
        if (!shelf) return;
        const mid = shelf.scrollLeft + shelf.clientWidth / 2;
        let best = covers[0];
        let near = Infinity;
        covers.forEach((cover) => {
            const d = (cover.offsetLeft + cover.offsetWidth / 2 - mid) / cover.offsetWidth;
            cover.style.setProperty('--d', String(Math.min(2, Math.abs(d))));
            cover.style.setProperty('--side', String(Math.max(-2, Math.min(2, d))));
            if (Math.abs(d) < near) [near, best] = [Math.abs(d), cover];
        });
        const radio = best?.querySelector('input');
        if (radio instanceof HTMLInputElement && !radio.checked) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    shelf?.addEventListener('scroll', () => requestAnimationFrame(lean), { passive: true });
    covers.forEach((cover) => cover.addEventListener('click', () => centre(cover, 'smooth')));

    function tint() {
        const picked = document.querySelector('#games input:checked');
        const cover = picked instanceof HTMLInputElement ? boot.covers[picked.value] : null;
        const box = $('#backdrop');
        const on = !!cover && !['db', 'check', 'you', 'lang', 'host'].includes(S.current);
        let img = $$('img', box).find((i) => i.dataset.cover === cover);
        if (on && !img) {
            img = Object.assign(document.createElement('img'), { alt: '', src: cover });
            img.dataset.cover = cover;
            box.append(img);
        }
        // The new cover fades in once it is decoded; the old one fades out under it.
        const show = () => $$('img', box).forEach((i) => i.classList.toggle('is-on', on && i === img));
        if (img instanceof HTMLImageElement && !img.complete) img.addEventListener('load', show, { once: true });
        else show();
    }
    shelf?.addEventListener('change', tint);

    // Back on a step the game does not tint, its colour goes: the hook of each such step asks again.
    ['db', 'check', 'lang', 'host'].forEach((name) => {
        const hook = S.hooks[name];
        S.hooks[name] = () => {
            hook?.();
            tint();
        };
    });
    const [you, game] = [S.hooks.you, S.hooks.game];
    S.hooks.you = () => {
        you?.();
        pass();
        tint();
    };
    S.hooks.game = () => {
        game?.();
        const picked = covers.find((cover) => cover.querySelector('input:checked')) || covers[0];
        if (picked) centre(picked, 'auto');
        lean();
        tint();
    };
})();
