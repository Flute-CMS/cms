/**
 * Video embeds of authored components: a player address only on the provider's fixed origin, only for an id of its shape.
 *
 *     node tests/js/component-embeds.test.cjs   (or node --test)
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const FILE = path.join(__dirname, '../../app/Core/Modules/Studio/Resources/assets/site/studio-component-behaviours.js');

function behaviours() {
    const win = {
        location: { search: '', hostname: 'example.test' },
        document: { readyState: 'loading', addEventListener() {}, documentElement: {} },
    };
    win.window = win;
    win.parent = win;
    vm.runInContext(fs.readFileSync(FILE, 'utf8'), vm.createContext(win));

    return win.FluteComponentBehaviours;
}

test('each provider builds its player on its own origin', () => {
    const { embedUrl } = behaviours();

    assert.equal(embedUrl('youtube', 'dQw4w9WgXcQ', 'site.test'), 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0');
    assert.equal(embedUrl('twitch', 'esl_csgo', 'site.test'), 'https://player.twitch.tv/?channel=esl_csgo&parent=site.test&autoplay=true');
    assert.equal(embedUrl('twitch', 'v2041234567', 'site.test'), 'https://player.twitch.tv/?video=v2041234567&parent=site.test&autoplay=true');
    assert.equal(embedUrl('vk', '-22822305_456241864', 'site.test'), 'https://vk.com/video_ext.php?oid=-22822305&id=456241864&autoplay=1');
    assert.equal(embedUrl('rutube', 'c6cc4d620b1d4338901770a44b3e82f4', 'site.test'), 'https://rutube.ru/play/embed/c6cc4d620b1d4338901770a44b3e82f4?autoplay=1');
});

test('an unknown provider or an id of another shape builds nothing', () => {
    const { embedUrl } = behaviours();

    for (const [provider, id] of [
        ['vimeo', '123456'],
        ['constructor', 'x'],
        ['__proto__', 'x'],
        ['youtube', 'dQw4w9WgXcQ&list=1'],
        ['youtube', '../../evil'],
        ['youtube', 'https://evil.test/watch?v=dQw4w9WgXcQ'],
        ['twitch', 'a&parent=evil.test'],
        ['vk', '-1_2&hash=x'],
        ['rutube', 'C6CC4D620B1D4338901770A44B3E82F4/../x'],
        ['youtube', ''],
    ]) {
        assert.equal(embedUrl(provider, id, 'site.test'), null, provider + ' ' + id);
    }
});

test('the parent host is encoded into the twitch address', () => {
    assert.equal(
        behaviours().embedUrl('twitch', 'esl_csgo', 'a.test&x=1'),
        'https://player.twitch.tv/?channel=esl_csgo&parent=a.test%26x%3D1&autoplay=true',
    );
});
