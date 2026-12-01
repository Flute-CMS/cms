// @ts-check
// <x-server-connect>: the page carries every address; the pick happens here: own choice, remembered auto pick, country, reachability, then primary.
(function (window, document) {
    "use strict";
    if (window.FluteServerConnect) return;

    var KEY = "flute.server-connect.";

    /**
     * The owner's terms (data-remember-auto hours, data-remember-own days, data-check-ms), defaulted from settings when absent.
     * @param {HTMLElement} root
     */
    var timing = function (root) {
        /** @param {string|undefined} raw @param {number} fallback */
        var num = function (raw, fallback) {
            var n = Number(raw);
            return raw && isFinite(n) && n > 0 ? n : fallback;
        };
        return {
            auto: num(root.dataset.rememberAuto, 12) * 3600 * 1000,
            own: num(root.dataset.rememberOwn, 30) * 86400 * 1000,
            check: num(root.dataset.checkMs, 2500),
        };
    };

    /** @typedef {{address: string, label?: string, countries?: string[], check?: string, primary?: boolean}} ConnectAddress */
    /** @typedef {{a: string, own: boolean, t: number}} ConnectMemory */

    /**
     * The primary address first unless some spare one lists the visitor's country.
     * @param {ConnectAddress[]} list
     * @param {string} country
     * @returns {ConnectAddress[]}
     */
    var rank = function (list, country) {
        var local = country
            ? list.filter(function (a) {
                  return !a.primary && (a.countries || []).indexOf(country) >= 0;
              })
            : [];
        return local.concat(
            list.filter(function (a) {
                return local.indexOf(a) < 0;
            }),
        );
    };

    /**
     * The first ranked address, unless its check failed: then the first whose check passed,
     * else the first that has no check to fail.
     * @param {ConnectAddress[]} list
     * @param {string} country
     * @param {Record<string, boolean>} reachable address → its check answered (absent = not checked)
     * @returns {ConnectAddress}
     */
    var choose = function (list, country, reachable) {
        var ranked = rank(list, country),
            first = ranked[0];
        if (!first.check || reachable[first.address] !== false) return first;
        return (
            ranked.find(function (a) {
                return !!a.check && reachable[a.address] === true;
            }) ||
            ranked.find(function (a) {
                return !a.check;
            }) ||
            first
        );
    };

    /** @param {string} url @param {number} wait ms @returns {Promise<boolean>} any answer = reachable; a network error or the timeout = not */
    var probe = function (url, wait) {
        var controller = new AbortController(),
            timer = window.setTimeout(function () {
                controller.abort();
            }, wait);
        return fetch(url, { mode: "no-cors", cache: "no-store", credentials: "omit", signal: controller.signal }).then(
            function () {
                window.clearTimeout(timer);
                return true;
            },
            function () {
                window.clearTimeout(timer);
                return false;
            },
        );
    };

    /** @type {Promise<string>|null} */
    var countryOnce = null;
    /**
     * The edge's country header when the site sits behind one (asked once per tab), else the
     * region of the browser language.
     * @param {string} url
     * @returns {Promise<string>}
     */
    var country = function (url) {
        // ponytail: the browser language is a guess (ru-RU abroad stays RU); a site behind Cloudflare or a geo-aware proxy answers for real.
        var guess = function () {
            var lang = (navigator.languages && navigator.languages[0]) || navigator.language || "";
            var m = /-([A-Za-z]{2})\b/.exec(lang);
            return m ? m[1].toUpperCase() : "";
        };
        if (!countryOnce) {
            countryOnce = !url
                ? Promise.resolve(guess())
                : fetch(url, { credentials: "same-origin", headers: { Accept: "application/json" } })
                      .then(function (r) {
                          return r.ok ? r.json() : {};
                      })
                      .then(
                          /** @param {{country?: string}} body */ function (body) {
                              return typeof body.country === "string" && /^[A-Z]{2}$/.test(body.country) ? body.country : guess();
                          },
                          guess,
                      );
        }
        return countryOnce;
    };

    /** @param {string} id @returns {ConnectMemory|null} */
    var recall = function (id) {
        try {
            var raw = window.localStorage.getItem(KEY + id),
                memory = raw ? JSON.parse(raw) : null;
            return memory && typeof memory.a === "string" && memory.t > Date.now() ? memory : null;
        } catch (e) {
            return null;
        }
    };

    /** @param {HTMLElement} root @param {string|null} address @param {boolean} own */
    var remember = function (root, address, own) {
        var id = root.dataset.serverConnect || "",
            terms = timing(root);
        try {
            if (address === null) window.localStorage.removeItem(KEY + id);
            else window.localStorage.setItem(KEY + id, JSON.stringify({ a: address, own: own, t: Date.now() + (own ? terms.own : terms.auto) }));
        } catch (e) {
            /* storage off: the pick lasts for this page */
        }
    };

    /** @param {HTMLElement} root @returns {ConnectAddress[]} */
    var addressesOf = function (root) {
        try {
            var list = JSON.parse(root.dataset.addresses || "[]");
            return Array.isArray(list)
                ? list.filter(function (a) {
                      return a && typeof a.address === "string" && a.address !== "";
                  })
                : [];
        } catch (e) {
            return [];
        }
    };

    var ATTRIBUTES = ["data-copy-value", "href", "data-tooltip", "aria-label", "title"];

    /** @param {Element} el @param {string} from @param {string} to the address in its attributes and text, markup kept */
    var swap = function (el, from, to) {
        ATTRIBUTES.forEach(function (name) {
            var value = el.getAttribute(name);
            if (value && value.indexOf(from) >= 0) el.setAttribute(name, value.split(from).join(to));
        });
        var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT),
            node;
        while ((node = walker.nextNode())) {
            if (node.nodeValue && node.nodeValue.indexOf(from) >= 0) node.nodeValue = node.nodeValue.split(from).join(to);
        }
    };

    /**
     * Every element marked `data-server-connect-for="<id>"` shows the picked address; menu items mark the pick.
     * @param {string} id @param {string} address @param {boolean} own
     */
    var apply = function (id, address, own) {
        var sel = '="' + CSS.escape(id) + '"]',
            first = /** @type {HTMLElement|null} */ (document.querySelector("[data-server-connect" + sel)),
            primary = first ? (addressesOf(first)[0] || { address: "" }).address : "";
        document.querySelectorAll("[data-server-connect" + sel).forEach(function (root) {
            /** @type {HTMLElement} */ (root).dataset.serverConnectAddress = address;
        });
        document.querySelectorAll("[data-server-connect-for" + sel).forEach(function (node) {
            var el = /** @type {HTMLElement} */ (node);
            if (el.hasAttribute("data-server-connect-pick")) {
                var value = el.dataset.serverConnectPick || "";
                el.setAttribute("data-selected", String(own ? value === address : value === ""));
                return;
            }
            var from = el.dataset.serverConnectShown || primary;
            if (from && from !== address) swap(el, from, address);
            el.dataset.serverConnectShown = address;
        });
    };

    /** @type {Record<string, boolean>} */
    var running = {};

    /** @param {HTMLElement} root */
    var settle = function (root) {
        var id = root.dataset.serverConnect || "",
            list = addressesOf(root);
        if (!id || list.length < 2 || running[id]) return;
        var known = function (/** @type {string} */ address) {
            return list.some(function (a) {
                return a.address === address;
            });
        };
        var memory = recall(id);
        if (memory && known(memory.a)) {
            apply(id, memory.a, memory.own);
            return;
        }
        running[id] = true;
        var ruled = list.some(function (a) {
            return (a.countries || []).length > 0;
        });
        (ruled ? country(root.dataset.countryUrl || "") : Promise.resolve(""))
            .then(function (code) {
                var first = rank(list, code)[0];
                if (!first.check) return choose(list, code, {});
                var checked = list.filter(function (a) {
                    return !!a.check;
                });
                var answers = checked.map(function (a) {
                    return probe(/** @type {string} */ (a.check), timing(root).check);
                });
                var all = function () {
                    return Promise.all(answers).then(function (results) {
                        /** @type {Record<string, boolean>} */
                        var reachable = {};
                        checked.forEach(function (a, i) {
                            reachable[a.address] = results[i];
                        });
                        return choose(list, code, reachable);
                    });
                };
                // The first candidate answering settles it without waiting for the slow ones.
                return answers[checked.indexOf(first)].then(function (ok) {
                    return ok ? first : all();
                });
            })
            .then(function (picked) {
                remember(root, picked.address, false);
                apply(id, picked.address, false);
            })
            .finally(function () {
                delete running[id];
            });
    };

    /** @param {ParentNode} scope */
    var init = function (scope) {
        scope.querySelectorAll("[data-server-connect]").forEach(function (node) {
            settle(/** @type {HTMLElement} */ (node));
        });
    };

    document.addEventListener("click", function (event) {
        var target = /** @type {Element|null} */ (event.target instanceof Element ? event.target : null),
            // only a pick of the menu: the copy button and the link follow the address, they do not choose it
            item = /** @type {HTMLElement|null} */ (target && target.closest("[data-server-connect-pick]")),
            id = (item && item.dataset.serverConnectFor) || "",
            root = id ? /** @type {HTMLElement|null} */ (document.querySelector('[data-server-connect="' + CSS.escape(id) + '"]')) : null;
        if (!item || !root) return;
        var address = item.dataset.serverConnectPick || "",
            menu = item.closest("[data-dropdown]"),
            kit = /** @type {{close?: (menu: Element) => void}|undefined} */ (window.MenuKit);
        // a click inside a dropdown leaves it open; a pick is a final answer
        if (menu && kit && typeof kit.close === "function") kit.close(menu);
        if (address === "") {
            remember(root, null, false);
            settle(root);
        } else {
            remember(root, address, true);
            apply(id, address, true);
        }
    });
    document.addEventListener("htmx:afterSettle", function (event) {
        var target = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.target;
        init(target instanceof Element ? target : document);
    });

    window.FluteServerConnect = { rank: rank, choose: choose, init: init };
    init(document);
})(window, document);
