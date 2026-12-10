/* =========================================================
   BELLA VISTA BACKGROUND MUSIC (shared by every page)
   - Creates the audio + the floating music button itself,
     so just add <script src="music.js"></script> to a page.
   - Remembers "playing / paused" and the song position, so the
     music continues when the visitor opens another page.
   ========================================================= */
(function () {
    "use strict";

    // The music file, played in a loop
    var SRC = "bella_vista_bgm.mp3";
    var KEY = "bvMusic";   // saved as {playing, time, saved}

    // ---------- saved state (per browser tab) ----------
    function load() {
        try { return JSON.parse(sessionStorage.getItem(KEY)) || {}; }
        catch (e) { return {}; }
    }
    function save(data) {
        try { sessionStorage.setItem(KEY, JSON.stringify(data)); } catch (e) {}
    }

    var state = load();

    // ---------- build the audio + button ----------
    // The hidden audio player
    var music = document.createElement("audio");
    music.id = "backgroundMusic";
    music.loop = true;
    music.preload = "auto";
    music.src = SRC;

    // The floating round music button
    var btn = document.createElement("button");
    btn.id = "musicButton";
    btn.type = "button";
    btn.className = "music-toggle";
    btn.innerHTML = '<span id="musicIcon">\u266A</span>';

    // Adds the audio and the button to the page, then continues the music if it was playing on the previous page
    function mount() {
        document.body.appendChild(music);
        document.body.appendChild(btn);
        render(false);
        resume();
    }

    // ---------- button look ----------
    function render(isPlaying) {
        btn.classList.toggle("playing", isPlaying);
        btn.querySelector("#musicIcon").textContent = isPlaying ? "\u266B" : "\u266A";
        btn.title = isPlaying ? "Pause Music" : "Play Music";
        btn.setAttribute("aria-label", isPlaying ? "Pause background music" : "Play background music");
        btn.setAttribute("aria-pressed", isPlaying ? "true" : "false");
    }

    // Saves "playing or paused" and the song position
    function persist(playing) {
        state = { playing: playing, time: music.currentTime || 0, saved: Date.now() };
        save(state);
    }

    // ---------- play / pause ----------
    // Starts the music and updates the button
    function play() {
        var p = music.play();
        if (p && p.then) {
            return p.then(function () { render(true); persist(true); });
        }
        render(true); persist(true);
        return Promise.resolve();
    }

    // Pauses the music and updates the button
    function pause() {
        music.pause();
        render(false);
        persist(false);
    }

    // Clicking the button toggles play / pause
    btn.addEventListener("click", function () {
        if (music.paused) {
            play().catch(function (err) { console.error("Music playback error:", err); });
        } else {
            pause();
        }
    });

    // ---------- continue from the previous page ----------
    // Continues the music where the previous page stopped
    function resume() {
        if (!state.playing) return;

        // jump to where the song was, plus the short time the page change took
        function seek() {
            var d = music.duration;
            var t = (state.time || 0) + (Date.now() - (state.saved || Date.now())) / 1000;
            if (isFinite(d) && d > 0) t = t % d;
            try { music.currentTime = t; } catch (e) {}
        }
        if (music.readyState >= 1) seek();
        else music.addEventListener("loadedmetadata", seek, { once: true });

        play().catch(function () {
            // The browser blocked autoplay on the new page.
            // Start the music on the visitor's first click / key / touch instead.
            var events = ["pointerdown", "keydown", "touchstart"];
            function retry() {
                events.forEach(function (e) { document.removeEventListener(e, retry, true); });
                if (state.playing && music.paused) play().catch(function () {});
            }
            events.forEach(function (e) { document.addEventListener(e, retry, true); });
        });
    }

    // ---------- keep the saved position up to date ----------
    setInterval(function () { if (!music.paused) persist(true); }, 1000);
    window.addEventListener("pagehide", function () { persist(!music.paused); });

    // page restored from the back/forward cache
    window.addEventListener("pageshow", function (e) {
        if (e.persisted) { state = load(); render(!music.paused); resume(); }
    });


    /* =========================================================
       SMOOTH PAGE CHANGES (so the music never stops)
       A normal link reloads the whole page, which kills the audio.
       Here, links and forms load the next page in the background and
       swap only the page content. The <audio> element, the music button
       and the chatbot stay alive, so the song keeps playing.
       Any problem -> fall back to a normal page load.
       ========================================================= */
    // Elements that must stay alive when the page content is swapped
    var KEEP_IDS = ["backgroundMusic", "musicButton", "chatToggle", "chatWindow"];
    // Pages that always load normally (admin pages and logout)
    var NO_SWAP  = /(^|\/)(admin[^\/]*|logout)\.php$/i;   // always do a normal load
    // Counts page changes, so only the newest click is shown
    var navToken = 0;
    var pageListeners = [];                                // document/window listeners added by page scripts

    // True for elements that must not be removed (music, chat)
    function isKept(node) { return node.nodeType === 1 && KEEP_IDS.indexOf(node.id) !== -1; }

    // Can this link be loaded in the background? (same site, a page address)
    function swappable(url) {
        if (url.origin !== location.origin) return false;
        if (NO_SWAP.test(url.pathname)) return false;
        return /\.(php|html?)$/i.test(url.pathname) || /\/$/.test(url.pathname);
    }

    // Normal page load (fallback)
    function hardGo(url) { location.href = url; }

    // Track document/window listeners added by page scripts (booking.js etc.) so they
    // can be removed on the next page change instead of piling up.
    // While a swapped-in page's scripts run, DOMContentLoaded/load handlers are
    // collected in `capture` and fired by hand, because those events already happened.
    var capture = null;
    var docAdd = document.addEventListener, winAdd = window.addEventListener;

    // Wraps addEventListener so listeners added by a page can be removed on the next page change
    function tracker(target, orig) {
        return function (type, fn, opts) {
            if (capture && (type === "DOMContentLoaded" || type === "load")) {
                capture.push(fn);
                return;
            }
            var cs = document.currentScript;
            if (cs && !/(^|\/)(music|chatbot)\.js(\?|$)/.test(cs.getAttribute("src") || "")) {
                pageListeners.push([target, type, fn, opts]);
            }
            return orig.call(target, type, fn, opts);
        };
    }
    document.addEventListener = tracker(document, docAdd);
    window.addEventListener = tracker(window, winAdd);

    // run the new page's scripts in order, as if the page had just loaded
    // Runs the scripts of the new page in order, as if it had just loaded
    function runScripts(scripts, baseUrl) {
        var queue = capture = [];

        function finish() {
            capture = null;
            queue.forEach(function (fn) {
                try { fn.call(document, new Event("DOMContentLoaded")); } catch (e) { console.error(e); }
            });
        }

        return scripts.reduce(function (chain, old) {
            return chain.then(function () {
                return new Promise(function (resolve) {
                    var el = document.createElement("script");
                    if (old.getAttribute("src")) {
                        el.src = new URL(old.getAttribute("src"), baseUrl).href;
                        el.onload = el.onerror = resolve;
                        document.body.appendChild(el);
                    } else {
                        el.textContent = old.textContent;
                        document.body.appendChild(el);
                        resolve();
                    }
                });
            });
        }, Promise.resolve()).then(finish, function (e) { capture = null; throw e; });
    }

    // Loads the new page's stylesheets and removes the old page's stylesheets
    function swapStyles(newDoc, baseUrl) {
        var wanted = Array.prototype.slice.call(newDoc.querySelectorAll('link[rel="stylesheet"]'));
        var wantedHrefs = wanted.map(function (l) { return new URL(l.getAttribute("href"), baseUrl).href; });
        var current = Array.prototype.slice.call(document.head.querySelectorAll('link[rel="stylesheet"]'));
        var currentHrefs = current.map(function (l) { return l.href; });

        var loading = [];
        wanted.forEach(function (l, i) {
            if (currentHrefs.indexOf(wantedHrefs[i]) !== -1) return;
            loading.push(new Promise(function (resolve) {
                var n = document.createElement("link");
                n.rel = "stylesheet";
                n.href = wantedHrefs[i];
                n.onload = n.onerror = resolve;
                document.head.appendChild(n);
            }));
        });
        return Promise.all(loading).then(function () {
            current.forEach(function (l, i) {
                if (wantedHrefs.indexOf(currentHrefs[i]) === -1) l.remove();
            });
        });
    }

    // Puts the new page's content into the current page (keeps the music and chat)
    function show(html, finalUrl, push) {
        var newDoc = new DOMParser().parseFromString(html, "text/html");

        // pages without the music script (e.g. admin) get a normal load
        var hasMusic = Array.prototype.some.call(newDoc.scripts, function (s) {
            return /(^|\/)music\.js(\?|$)/.test(s.getAttribute("src") || "");
        });
        if (!hasMusic) { hardGo(finalUrl.href); return Promise.resolve(); }

        return swapStyles(newDoc, finalUrl.href).then(function () {
            // forget listeners the previous page added to document/window
            pageListeners.forEach(function (l) { l[0].removeEventListener(l[1], l[2], l[3]); });
            pageListeners = [];

            // collect scripts to run (skip the ones that are already alive)
            var scripts = Array.prototype.filter.call(newDoc.body.querySelectorAll("script"), function (s) {
                return !/(^|\/)(music|chatbot)\.js(\?|$)/.test(s.getAttribute("src") || "");
            });
            Array.prototype.forEach.call(newDoc.body.querySelectorAll("script"), function (s) { s.remove(); });

            // remove old content, keep music + chatbot
            Array.prototype.slice.call(document.body.childNodes).forEach(function (n) {
                if (!isKept(n)) n.remove();
            });
            // put new content in front of the kept elements
            var firstKept = Array.prototype.find.call(document.body.childNodes, isKept) || null;
            Array.prototype.slice.call(newDoc.body.childNodes).forEach(function (n) {
                if (isKept(n)) return;
                document.body.insertBefore(document.importNode(n, true), firstKept);
            });

            document.body.className = newDoc.body.className;
            document.title = newDoc.title;
            if (push) history.pushState({ bvSwap: true }, "", finalUrl.href);

            if (finalUrl.hash && document.getElementById(finalUrl.hash.slice(1))) {
                document.getElementById(finalUrl.hash.slice(1)).scrollIntoView();
            } else {
                window.scrollTo(0, 0);
            }
            return runScripts(scripts, finalUrl.href);
        });
    }

    // Loads a page in the background (fetch) and then swaps it in; falls back to a normal load on any problem
    function go(url, options, push) {
        var token = ++navToken;
        document.documentElement.style.cursor = "progress";
        options = options || {};
        options.credentials = "same-origin";

        return fetch(url.href, options).then(function (res) {
            var type = res.headers.get("content-type") || "";
            if (!res.ok || type.indexOf("text/html") === -1) { hardGo(url.href); return null; }
            var finalUrl = new URL(res.url);
            if (!swappable(finalUrl)) { hardGo(finalUrl.href); return null; }
            return res.text().then(function (html) {
                if (token !== navToken) return;               // a newer click won
                return show(html, finalUrl, push);
            });
        }).catch(function (err) {
            console.error("Page swap failed, loading normally:", err);
            hardGo(url.href);
        }).then(function () {
            if (token === navToken) document.documentElement.style.cursor = "";
        });
    }

    // ---- links ----
    document.addEventListener("click", function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest("a[href]");
        if (!a || (a.target && a.target !== "_self") || a.hasAttribute("download")) return;

        var url = new URL(a.href, location.href);
        if (!swappable(url)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return; // in-page anchor

        e.preventDefault();
        go(url, {}, true);
    });

    // ---- forms (GET and POST) ----
    document.addEventListener("submit", function (e) {
        var form = e.target;
        if (e.defaultPrevented || form.id === "chatForm" || form.target && form.target !== "_self") return;

        var url = new URL(form.getAttribute("action") || location.href, location.href);
        if (!swappable(url)) return;

        var method = (e.submitter && e.submitter.getAttribute("formmethod") || form.method || "get").toLowerCase();
        var data = new FormData(form, e.submitter);

        e.preventDefault();
        if (method === "post") {
            go(url, { method: "POST", body: data }, true);
        } else {
            new URLSearchParams(data).forEach(function (v, k) { url.searchParams.append(k, v); });
            go(url, {}, true);
        }
    });

    // ---- back / forward buttons ----
    history.replaceState({ bvSwap: true }, "", location.href);
    window.addEventListener("popstate", function () {
        go(new URL(location.href), {}, false);
    });

    // Start: add the audio and button to the page
    if (document.body) mount();
    else document.addEventListener("DOMContentLoaded", mount);
})();
