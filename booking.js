/* =========================================================
   BOOKING PAGE: room picker + summary (Book Now goes to guest_info.php)
   Prices shown here are a preview; booking_process.php
   re-calculates everything on the server.
   ========================================================= */
// Everything is wrapped in a function so its variables stay private
(function () {
    "use strict";

    // Settings sent by booking.php (prices, rooms, rules); stop if they are missing
    var cfg = window.BOOKING_CFG;
    if (!cfg) { return; }

    // Rooms by id for quick lookup
    var rooms = {};
    cfg.rooms.forEach(function (r) { rooms[r.id] = r; });

    var items = [];          // { room, rate, qty, adults, children }
    var left = {};           // units still free per room for the chosen dates (from availability.php)
    var availToken = 0;
    var pop = null;          // popover working copy
    var addOpen = false;     // is the "Add guest" Adult / Child menu open?
    var guestsHidden = false; // has the guest collapsed the extra guest box (when it holds extra guests)?
    var extraShown = false;   // has the guest answered "Yes, add an extra guest"?
    var popAnchor = null;
    /* NEW (guest number box): the guests chosen in the GUESTS dropdown of the banner. Only adults + children count toward a room. */
    var party = { adults: 0, children: 0, infants: 0, pets: 0 };   // CHANGED (booking banner): + infants and pets (they do not count toward room capacity)
    var PARTY_MAX = { adults: 99, children: 99, infants: 9, pets: 9 };

    // Short names for finding one element or a list of elements
    function $(sel, ctx) { return (ctx || document).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }

    // The check-in and check-out date boxes
    var ci = $("#check_in");
    var co = $("#check_out");

    /* ---------- helpers ---------- */
    // Makes text safe to show in HTML
    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
        });
    }
    // Formats a number as money (2 decimals)
    function money(n) {
        return Number(n).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function peso(n) { return cfg.currency + money(n); }
    function round2(n) { return Math.round(n * 100) / 100; }

    // Date helpers: format a date, read a date, and show it as text
    function pad(n) { return (n < 10 ? "0" : "") + n; }
    function toISO(d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }
    function parseDate(v) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(v || "")) { return null; }
        var p = v.split("-");
        return Date.UTC(+p[0], +p[1] - 1, +p[2]);
    }
    function prettyDate(v) {
        var t = parseDate(v);
        if (t === null) { return "-"; }
        return new Date(t).toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric", timeZone: "UTC" });
    }

    /* NEW: full day name, e.g. "Tuesday" */
    function dayName(v) {
        var t = parseDate(v);
        if (t === null) { return ""; }
        return new Date(t).toLocaleDateString("en-US", { weekday: "long", timeZone: "UTC" });
    }
    /* NEW: date with short day name, e.g. "Tue, Nov 24, 2026" */
    function prettyDateDay(v) {
        var t = parseDate(v);
        if (t === null) { return "-"; }
        return new Date(t).toLocaleDateString("en-US", { weekday: "short", month: "short", day: "numeric", year: "numeric", timeZone: "UTC" });
    }

    // Number of nights between check-in and check-out (0 if the dates are not valid)
    function nights() {
        var a = parseDate(ci.value), b = parseDate(co.value);
        if (a === null || b === null || b <= a) { return 0; }
        return Math.round((b - a) / 86400000);
    }
    function nightsLabel(n) { return n + (n === 1 ? " Night" : " Nights"); }

    // PRICING: same calculation as booking_process.php (the server checks it again)
    /* ---------- pricing (mirrors booking_process.php) ---------- */
    // Number of guests (adults + children) of one chosen room line
    function guestsOf(it) { return it.adults + it.children; }
    // Price per night of a room line: room price + meals for each guest
    function nightlyRate(it) {
        var r = rooms[it.room];
        return r.price + ((cfg.meals && cfg.meals[it.rate]) || 0) * guestsOf(it);
    }
    /* Extra person fee: guests above r.extraAfter pay r.extraFee each (Standard > 3, Event Hall > 30) */
    function extraPersons(roomId, guests) {
        var r = rooms[roomId];
        return (r && r.extraFee > 0) ? Math.max(0, guests - r.extraAfter) : 0;
    }
    // Extra person fee for ONE room for the whole stay
    function extraFeeUnit(it) {
        var r = rooms[it.room];
        if (!r || !(r.extraFee > 0)) { return 0; }
        return extraPersons(it.room, guestsOf(it)) * r.extraFee * (cfg.extraPerNight ? nights() : 1);
    }
    // Price of one room for the stay (before and after taxes)
    function unitSub(it) { return nightlyRate(it) * nights() + extraFeeUnit(it); }
    function unitTotal(it) { return round2(unitSub(it) * (1 + cfg.taxRate)); }

    // Totals of the whole summary: subtotal, taxes, total and number of rooms
    function totals() {
        var sub = 0, total = 0, count = 0;
        items.forEach(function (it) {
            sub += unitSub(it) * it.qty;
            total += unitTotal(it) * it.qty;
            count += it.qty;
        });
        sub = round2(sub); total = round2(total);
        return { sub: sub, tax: round2(total - sub), total: total, count: count };
    }

    /* units that can still be booked of a room (all rate plans share the same units) */
    // Units of a room that can still be booked
    function unitsLeft(roomId) {
        return (left[roomId] !== undefined) ? left[roomId] : rooms[roomId].units;
    }

    /* CHANGED (guest number box): the same room can now be in the summary on several lines (e.g. 3 guests and 4 guests),
       so this counts every line of the room except the line being edited (skipIdx, or -1 for a new line). */
    // Counts the rooms of a type already in the summary (skipping the line being edited)
    function roomsUsedExcept(roomId, skipIdx) {
        return items.reduce(function (s, it, i) {
            return s + (it.room === roomId && i !== skipIdx ? it.qty : 0);
        }, 0);
    }
    // Finds the summary line with the same room and rate plan
    function findItem(roomId, rate) {
        for (var i = 0; i < items.length; i++) {
            if (items[i].room === roomId && items[i].rate === rate) { return items[i]; }
        }
        return null;
    }

    // DATES: set up the date boxes (today as the earliest check-in; values from the saved booking or the homepage bar)
    /* ---------- dates ---------- */
    function initDates() {
        var today = new Date();
        var todayISO = toISO(today);
        var tomorrow = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1);

        ci.min = todayISO;

        var params = new URLSearchParams(window.location.search);
        var pIn = params.get("check_in");
        var pOut = params.get("check_out");

        var saved = cfg.initial;
        if (saved) {
            pIn = saved.check_in;
            pOut = saved.check_out;
            (saved.cart || []).forEach(function (c) {
                if (rooms[c.room_id] && cfg.rates[c.rate]) {
                    items.push({ room: +c.room_id, rate: c.rate, qty: +c.qty, adults: +c.adults, children: +c.children });
                }
            });
        }

        ci.value = (pIn && parseDate(pIn) !== null && pIn >= todayISO) ? pIn : todayISO;

        // The day after a given date
        var nextDay = function (iso) {
            var t = parseDate(iso) + 86400000;
            var d = new Date(t);
            return d.getUTCFullYear() + "-" + pad(d.getUTCMonth() + 1) + "-" + pad(d.getUTCDate());
        };

        co.min = nextDay(ci.value);
        co.value = (pOut && parseDate(pOut) !== null && pOut > ci.value) ? pOut : nextDay(ci.value);

        // When the dates change: fix the other date, refresh the page and check availability again
        ci.addEventListener("change", function () {
            if (!ci.value) { ci.value = todayISO; }
            co.min = nextDay(ci.value);
            if (!co.value || co.value <= ci.value) { co.value = nextDay(ci.value); }
            refresh();
            loadAvailability();
        });
        co.addEventListener("change", function () {
            if (!co.value || co.value <= ci.value) { co.value = nextDay(ci.value); }
            refresh();
            loadAvailability();
        });

        /* CHANGED (guest number box): this replaces the old cfg.defaultGuests / cfg.wantGuests lines.
           The guest number now starts from: last room of a saved booking (Edit) > guests chosen on the homepage bar > zero */
        // Starting guests: last room of a saved booking, or guests chosen on the homepage bar, or zero
        var g = parseInt(params.get("guests"), 10);
        if (items.length) {
            party.adults = items[items.length - 1].adults;       // the last room's guests
            party.children = items[items.length - 1].children;
        } else if (g > 0) {
            party.adults = Math.min(g, 99);
        }
        /* NEW (booking banner): infants and pets of a saved booking (Edit) */
        party.infants = Math.max(0, Math.min(9, +cfg.initialInfants || 0));
        party.pets = Math.max(0, Math.min(9, +cfg.initialPets || 0));
    }

    /* ---------- NEW (guest number box): the guests in the banner ----------
       CHANGED: the guest number is the number of guests for the room you add NEXT. Each "Add" uses it as it is,
       so you can change the number and Add another room (or the same room again) as many times as you like.
       Everything from here to "setParty": the status note, the badge on each room, and the quick add
       (Add goes straight to the Reservation Summary, with a Yes / No question for extra guests). */
    // Total adults + children (infants and pets do not count)
    function partyTotal() { return party.adults + party.children; }
    // Returns text like "2 adults" or "1 child"
    function plural(n, one, many) { return n + " " + (n === 1 ? one : many); }

    /* CHANGED (booking banner): shows the guests in the banner button (e.g. "2 adults, 1 child, 1 pet"),
       keeps the dropdown numbers in sync, and refreshes the cancellation reminder. */
    // Shows the guests in the banner button, keeps the dropdown numbers in sync and refreshes the cancel reminder
    function renderParty() {
        var parts = [];
        if (party.adults) { parts.push(plural(party.adults, "adult", "adults")); }
        if (party.children) { parts.push(plural(party.children, "child", "children")); }
        if (party.infants) { parts.push(plural(party.infants, "infant", "infants")); }
        if (party.pets) { parts.push(plural(party.pets, "pet", "pets")); }
        $("#guestsLabel").textContent = parts.length ? parts.join(", ") : "Add guests";
        $("#guestsBtn").title = $("#guestsLabel").textContent;     // full text on hover when it is cut with "..."

        /* FIX: never overwrite the box the guest is typing in (the 10 s availability refresh, a scroll or a window focus
           used to put the old number back / flash 0 while typing) */
        [["#partyAdults", "adults"], ["#partyChildren", "children"], ["#partyInfants", "infants"], ["#partyPets", "pets"]].forEach(function (p) {
            var box = $(p[0]);
            if (document.activeElement !== box) { box.value = party[p[1]]; }
        });
        $$('[data-pstep][data-dir="-1"]').forEach(function (b) { b.disabled = party[b.getAttribute("data-pstep")] <= 0; });
        $$('[data-pstep][data-dir="1"]').forEach(function (b) { b.disabled = party[b.getAttribute("data-pstep")] >= PARTY_MAX[b.getAttribute("data-pstep")]; });

        /* NEW (banner hides on scroll): text of the small pill, e.g. "Dec 5 \u2192 Dec 6 \u00b7 2 adults, 1 child" */
        var shortDate = function (iso) {
            var ms = parseDate(iso);
            return ms === null ? "" : new Date(ms).toLocaleDateString("en-US", { month: "short", day: "numeric", timeZone: "UTC" });
        };
        $("#bkMiniText").textContent = shortDate(ci.value) + " \u2192 " + shortDate(co.value) + " \u00b7 " + $("#guestsLabel").textContent;

        $("#partyNote").hidden = true;          // a message from remindGuestNumber() goes away on the next change
        $("#cancelNote").hidden = false;
        renderCancelNote();
        updateFit();
    }

    // Shows the "you can cancel until ..." reminder
    /* NEW (booking banner): "you can cancel until ..." reminder, from the hotel's cancellation rule (CANCEL_MIN_DAYS) */
    function renderCancelNote() {
        var el = $("#cancelNote");
        var inMs = parseDate(ci.value);
        if (inMs === null) { el.textContent = ""; return; }
        var days = +cfg.cancelDays || 0;
        var last = inMs - days * 86400000;
        var todayMs = parseDate(toISO(new Date()));
        if (last >= todayMs) {
            el.textContent = "Reminder: you can cancel your reservation until " +
                new Date(last).toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric", timeZone: "UTC" }) +
                " (" + plural(days, "day", "days") + " before check-in). Refunds take " + cfg.refundText + ".";
        } else {
            el.textContent = "Reminder: check-in is less than " + plural(days, "day", "days") +
                " away, so this reservation cannot be cancelled after booking.";
        }
    }

    // Opens or closes the GUESTS dropdown
    /* NEW (booking banner): open / close the GUESTS dropdown */
    function toggleGuests(open) {
        var panel = $("#guestsPanel");
        if (open === undefined) { open = panel.hidden; }
        panel.hidden = !open;
        $("#guestsBtn").setAttribute("aria-expanded", open ? "true" : "false");
    }

    /* NEW: small badge on every room card: does the guest number fit? (replaces the old initGuestFilter badges) */
    // Adds a small badge to every room card saying whether the guest number fits
    function initFitBadges() {
        $$(".bk-room").forEach(function (card) {
            var h2 = $(".bk-room-info h2", card);
            if (!h2) { return; }
            var badge = document.createElement("span");
            badge.className = "bk-fit";
            badge.hidden = true;
            h2.insertAdjacentElement("afterend", badge);
        });
    }
    // Updates the badges when the guest number changes
    function updateFit() {
        var want = partyTotal();
        $$(".bk-room").forEach(function (card) {
            var r = rooms[+card.dataset.room];
            var badge = $(".bk-fit", card);
            if (!r || !badge) { return; }
            badge.hidden = !want;
            if (!want) { return; }
            var base = baseCap(r);
            var warn = true;
            if (want <= base) {
                badge.textContent = "Fits your " + plural(want, "guest", "guests");
                warn = false;
            } else if (want <= r.capacity) {
                badge.textContent = "Covers " + base + " guests \u00b7 " + plural(want - base, "extra guest", "extra guests") + " pays the extra fee";
            } else {
                badge.textContent = "Holds up to " + r.capacity + " guests \u00b7 too many for one room";
            }
            badge.classList.toggle("is-small", warn);
        });
    }

    // Splits a room's guests into those included in the price and extra guests
    /* split the guests of a room into "included in the price" and "extra guests" (same split the popup uses) */
    function splitGuests(r, fill) {
        var base = baseCap(r), maxExtra = extraCap(r);
        var pa = Math.min(fill.adults, base);
        var pc = Math.min(fill.children, base - pa);
        var xa = Math.min(fill.adults - pa, maxExtra);
        var xc = Math.min(fill.children - pc, Math.max(0, maxExtra - xa));
        return { adults: pa, children: pc, xa: xa, xc: xc };
    }

    // QUICK ADD: "Add" on a room goes straight to the Reservation Summary
    /* ---- quick add: "Add" on a room goes straight to the Reservation Summary ---- */
    var askState = null;
    var askEl = $("#bkAsk");

    /* puts the room in the summary. Same room + same plan + same guests as a line already there: that line gets one more room.
       Anything else becomes a NEW line, so one room can be booked again with a different guest number. */
    // Puts the room in the summary (same room + plan + guests adds one more room; anything else is a new line)
    function addToSummary(roomId, rate, fill) {
        var s = splitGuests(rooms[roomId], fill);
        var adults = s.adults + s.xa, children = s.children + s.xc;
        for (var i = 0; i < items.length; i++) {
            var it = items[i];
            if (it.room === roomId && it.rate === rate && it.adults === adults && it.children === children) {
                it.qty++;
                refresh();
                return;
            }
        }
        items.push({ room: roomId, rate: rate, qty: 1, adults: adults, children: children, xa: s.xa, xc: s.xc });
        refresh();
    }

    /* CHANGED (booking banner): flashes the GUESTS button and can show a message in the banner
       (the message replaces the cancellation reminder until the next refresh()). focusIt opens the dropdown. */
    // Flashes the GUESTS button and can show a message in the banner
    function remindGuestNumber(message, focusIt) {
        var btn = $("#guestsBtn");
        showBanner();                              // NEW (banner hides on scroll): open the banner so the message and the button can be seen
        if (message) {
            var note = $("#partyNote");
            note.textContent = message;
            note.hidden = false;
            $("#cancelNote").hidden = true;
        }
        btn.classList.remove("is-flash");
        void btn.offsetWidth;                      // restart the animation
        btn.classList.add("is-flash");
        if (focusIt) { toggleGuests(true); $("#partyAdults").focus(); }
    }

    // Clicking "Add" on a room: checks units left, adults and the guest limit, then asks about the extra guest fee or adds the room
    function quickAdd(roomId, rate, anchor) {
        var r = rooms[roomId];
        var total = partyTotal();
        var maxQty = Math.max(0, unitsLeft(roomId) - roomsUsedExcept(roomId, -1));

        if (maxQty < 1) {
            remindGuestNumber("All the available " + r.name + " rooms are already added.", false);
            return;
        }
        if (party.adults < 1) {
            remindGuestNumber("Please add at least 1 adult.", true);
            return;
        }
        if (total > r.capacity) {
            remindGuestNumber(r.name + " holds up to " + r.capacity + " guests, but the guest number is " + total +
                ". Lower the guest number, or choose a bigger room.", false);
            return;
        }

        var base = baseCap(r);

        /* more guests than the room price covers (the room allows extra guests): ask Yes / No */
        if (total > base && r.extraFee > 0) {
            var extraN = total - base;
            askState = { room: roomId, rate: rate, anchor: anchor, total: total, base: base };
            var fee = peso(r.extraFee) + (cfg.extraPerNight ? " per night" : "");
            $("#askTitle").textContent = "Extra guest fee";
            $("#askText").textContent = "This room fits " + base + " guests. You have " + total + ".";
            $("#askFee").textContent = "Extra guest: " + fee + " each" +
                (extraN > 1 ? " (" + peso(extraN * r.extraFee) + (cfg.extraPerNight ? " per night" : "") + " total)" : "") + ".";
            $("#askQ").textContent = "Add the extra " + (extraN === 1 ? "guest?" : "guests?");
            $("#askYes").textContent = "Yes";
            $("#askNo").textContent = "No";
            askEl.hidden = false;
            backdrop.hidden = false;
            document.body.classList.add("bk-lock");
            askEl.style.top = askEl.style.left = "";
            $("#askYes").focus();
            return;
        }

        addToSummary(roomId, rate, { adults: party.adults, children: party.children });
    }

    // Closes the "extra guest fee" question
    function closeAsk() {
        askEl.hidden = true;
        backdrop.hidden = true;
        document.body.classList.remove("bk-lock");
        var a = askState && askState.anchor;
        askState = null;
        if (a) { a.focus(); }
    }

    // Answer to the extra guest question: Yes adds the room, No shows a reminder
    function answerAsk(yes) {
        if (!askState) { return; }
        var st = askState;
        closeAsk();
        if (yes) {
            addToSummary(st.room, st.rate, { adults: party.adults, children: party.children });
        } else {
            remindGuestNumber("Not added. " + rooms[st.room].name + " covers " + st.base + " guests. Lower the guest number to " + st.base + ", or choose a bigger room.", false);
        }
    }

    // Changes the guest number from the + / - buttons, then redraws everything
    /* NEW: change the guest number from the + / - buttons, then redraw everything */
    function setParty(field, n) {
        party[field] = Math.max(0, Math.min(PARTY_MAX[field], n));
        refresh();
    }

    // SUMMARY: draws the Reservation Summary (dates, nights, one block per room, totals)
    /* ---------- summary ---------- */
    function renderSummary() {
        var n = nights();
        $("#bkNightsChip").textContent = nightsLabel(n || 0);
        $("#sumNights").textContent = nightsLabel(n || 0);

        /* CHANGED: summary dates now include the short day name */
        $("#sumIn").textContent = prettyDateDay(ci.value);
        $("#sumOut").textContent = prettyDateDay(co.value);

        /* NEW: day name next to the Check-in / Check-out labels */
        $("#ciDay").textContent = dayName(ci.value);
        $("#coDay").textContent = dayName(co.value);

        var lines = $("#sumLines");
        var empty = $("#sumEmpty");
        var tot = $("#sumTotals");

        if (!items.length) {
            lines.innerHTML = "";
            empty.hidden = false;
            tot.hidden = true;
        } else {
            empty.hidden = true;
            tot.hidden = false;
            // One block for every room line: name, plan, price, guests, Edit and remove buttons, extra fee note
            lines.innerHTML = items.map(function (it, i) {
                var r = rooms[it.room];
                var lineSub = round2(unitSub(it) * it.qty);
                return '<div class="bk-line">' +
                    '<div class="bk-line-main">' +
                        '<div><strong>' + esc(r.name) + (it.qty > 1 ? ' <span class="bk-x">&times; ' + it.qty + '</span>' : '') + '</strong>' +
                        '<span class="bk-line-rate">' + esc(cfg.rates[it.rate]) + '</span></div>' +
                        '<span class="bk-line-price">' + money(lineSub) + '</span>' +
                    '</div>' +
                    '<div class="bk-line-foot">' +
                        '<span class="bk-guestchip" title="Guests per room">' +
                            '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.2"/><path d="M5 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/></svg>' +
                            (it.adults < 1 ? '<small>add guests</small>' : guestsOf(it)) + (it.children ? ' <small>(' + it.adults + ' adult' + (it.adults > 1 ? 's' : '') + ', ' + it.children + ' child' + (it.children > 1 ? 'ren' : '') + ')</small>' : '') +
                        '</span>' +
                        '<span class="bk-line-actions">' +
                            '<button type="button" class="bk-mini" data-edit="' + i + '">Edit</button>' +
                            '<button type="button" class="bk-trash" data-remove="' + i + '" aria-label="Remove ' + esc(r.name) + '">' +
                                '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>' +
                            '</button>' +
                        '</span>' +
                    '</div>' +
                    (extraPersons(it.room, guestsOf(it)) > 0
                        ? '<div class="bk-line-extra">Includes extra person fee: ' + extraPersons(it.room, guestsOf(it)) +
                          ' extra guest' + (extraPersons(it.room, guestsOf(it)) > 1 ? 's' : '') + ' &middot; ' + money(round2(extraFeeUnit(it) * it.qty)) + '</div>'
                        : '') +
                '</div>';
            }).join("");

            // Totals at the bottom of the summary
            var t = totals();
            $("#sumSub").textContent = money(t.sub);
            $("#sumTax").textContent = money(t.tax);
            $("#sumTotal").textContent = "PHP " + money(t.total);
            $("#sumDeposit").textContent = money(t.total);
        }

        // The Book Now button is enabled only when there are rooms, valid dates and at least 1 adult in each room
        var t2 = totals();
        var allHaveGuests = items.every(function (it) { return it.adults >= 1; });
        $("#bookNow").disabled = !(items.length && n > 0 && allHaveGuests);
        $("#bookNow").title = (items.length && !allHaveGuests) ? "Every room needs at least 1 adult. Press Edit on the room and add one." : "";

        // Mobile bar: number of rooms and total
        var bar = $("#mobileBar");
        bar.hidden = !items.length;
        $("#mbCount").textContent = t2.count + (t2.count === 1 ? " room" : " rooms") + " · " + nightsLabel(n || 0);
        $("#mbTotal").textContent = peso(t2.total);
    }

    // Updates every "Add" button and the "units left" label of each room card
    function renderButtons() {
        $$(".bk-add").forEach(function (b) {
            var id = +b.dataset.room;
            var it = findItem(id, b.dataset.rate);
            var soldOut = unitsLeft(id) < 1;
            b.textContent = soldOut ? "Not available" : "Add";      // CHANGED (guest number box): was "Edit" once added; Edit is on the summary line now
            b.classList.toggle("is-added", !!it && !soldOut);
            b.disabled = soldOut;
        });

        $$(".bk-room").forEach(function (card) {
            var id = +card.dataset.room;
            var n = unitsLeft(id);
            card.classList.toggle("is-soldout", n < 1);

            var tag = $('.bk-left[data-left-for="' + id + '"]', card);
            if (tag) {
                tag.hidden = false;
                tag.textContent = n < 1 ? "Not available" : n + (n === 1 ? " unit left" : " units left");
                tag.classList.toggle("is-out", n < 1);
                tag.classList.toggle("is-low", n === 1);
            }
        });
    }

    // Keeps the chosen rooms within what is still free for the new dates
    /* Keep the chosen rooms within what is still free for the new dates */
    function clampItems() {
        var changed = false;
        var used = {};
        items = items.filter(function (it) {
            var max = unitsLeft(it.room) - (used[it.room] || 0);
            if (max < 1) { changed = true; return false; }
            if (it.qty > max) { it.qty = max; changed = true; }
            used[it.room] = (used[it.room] || 0) + it.qty;
            return true;
        });
        return changed;
    }

    // LIVE AVAILABILITY: small status bar under the dates
    /* ---------- live availability bar ---------- */
    var liveBar = null;
    // Shows a message in the live bar (kind = busy, ok or warn)
    function setLive(text, kind) {
        if (!liveBar) {
            liveBar = document.createElement("div");
            liveBar.id = "bkLive";
            liveBar.className = "bk-live";
            liveBar.setAttribute("role", "status");
            var chip = $("#bkNightsChip");
            chip.parentNode.parentNode.insertBefore(liveBar, chip.parentNode.nextSibling);
        }
        liveBar.className = "bk-live" + (kind ? " is-" + kind : "");
        liveBar.innerHTML = '<span class="bk-live-dot"></span><span>' + text + '</span>';
    }
    function clock() {
        return new Date().toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit", second: "2-digit" });
    }

    // Asks the server (availability.php) which rooms are free for the chosen dates, then updates the page
    /* Asks the server which rooms / facilities (Standard, Family, Event Hall) are free for the chosen dates.
       callback(ok) runs when the answer is in. */
    function loadAvailability(callback, quiet) {
        var token = ++availToken;
        if (nights() < 1) { if (callback) { callback(false); } return; }
        if (!quiet) { setLive("Checking availability&hellip;", "busy"); }

        fetch("availability.php?check_in=" + encodeURIComponent(ci.value) +
              "&check_out=" + encodeURIComponent(co.value) + "&_=" + Date.now(), { cache: "no-store" })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (token !== availToken || !d || !d.ok) { if (callback) { callback(false); } return; }

                var before = JSON.stringify(left);
                left = {};
                Object.keys(d.left).forEach(function (k) { left[+k] = +d.left[k]; });

                var changedSelection = clampItems();
                if (changedSelection && pop) { closePop(); }
                refresh();

                if (changedSelection) {
                    setLive("Availability changed &mdash; your selection was updated to what is still free (" + clock() + ").", "warn");
                } else if (before !== "{}" && before !== JSON.stringify(left)) {
                    setLive("Availability just updated for these dates &middot; " + clock(), "ok");
                } else {
                    setLive("Live availability &middot; checked " + clock(), "ok");
                }
                if (callback) { callback(true, changedSelection); }
            })
            .catch(function () {
                setLive("Cannot check availability right now &mdash; retrying&hellip;", "warn");
                if (callback) { callback(false); }
            });
    }

    // Keeps it real-time: re-check every 10 seconds while the page is open, and when the tab is shown again
    /* keep it real-time: re-check every 10 s while the page is open, and when the tab is shown again */
    setInterval(function () { if (!document.hidden) { loadAvailability(null, true); } }, 10000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) { loadAvailability(null, true); } });
    window.addEventListener("focus", function () { loadAvailability(null, true); });

    // Redraws the summary, the buttons and the banner
    function refresh() {
        renderSummary();
        renderButtons();
        renderParty();   // CHANGED: was updateFilterBar(); the banner guests, cancellation reminder + room badges are redrawn instead
    }

    /* REMOVED: the old "rooms that fit the guests typed on the homepage" block (initGuestFilter / updateFilterBar)
       was here. The GUESTS dropdown in the banner replaces it, and rooms are no longer hidden. */

    // POPUP: edit a room line (quantity, adults, children, extra guests)
    /* ---------- popover ---------- */
    var popEl = $("#bkPop");
    var backdrop = $("#bkBackdrop");

    /* CHANGED (guest number box): the popup is only used to EDIT a line of the Reservation Summary (idx = its position).
       New rooms are added with "Add" (quickAdd), not with this popup. */
    // Opens the popup for the summary line number idx
    function openPop(idx, anchor) {
        var existing = items[idx];
        var roomId = existing.room, rate = existing.rate;
        var r = rooms[roomId];
        var base = baseCap(r);
        var maxExtra = extraCap(r);

        var xa = existing.xa, xc = existing.xc;
        if (xa === undefined || xc === undefined) {          // booking restored from the server: work out the extras
            var extra = Math.min(maxExtra, Math.max(0, existing.adults + existing.children - base));
            xc = Math.min(existing.children, extra);
            xa = extra - xc;
        }
        pop = { idx: idx, room: roomId, rate: rate, qty: existing.qty,
                adults: existing.adults - xa, children: existing.children - xc, xa: xa, xc: xc };
        popAnchor = anchor;
        addOpen = false;
        extraShown = (pop.xa + pop.xc) > 0;
        guestsHidden = false;
        $("#popTitle").textContent = r.name + " · " + cfg.rates[rate];
        updatePop();

        popEl.hidden = false;
        backdrop.hidden = false;
        document.body.classList.add("bk-lock");
        placePop();
        $("#popConfirm").focus();
    }

    // Closes the popup
    function closePop() {
        popEl.hidden = true;
        backdrop.hidden = true;
        document.body.classList.remove("bk-lock");
        pop = null;
        if (popAnchor) { popAnchor.focus(); }
    }

    // Places the popup next to the button that opened it (centred on small screens)
    function placePop() {
        popEl.style.top = popEl.style.left = "";
        if (window.matchMedia("(max-width: 700px)").matches || !popAnchor) { return; }
        var rect = popAnchor.getBoundingClientRect();
        var w = popEl.offsetWidth, h = popEl.offsetHeight;
        var left = Math.min(Math.max(12, rect.right - w), window.innerWidth - w - 12);
        var top = rect.bottom + 10;
        if (top + h > window.innerHeight - 12) { top = Math.max(12, rect.top - h - 10); }
        popEl.style.left = left + "px";
        popEl.style.top = top + "px";
    }

    // Guests the room price covers and how many extra guests may be added
    /* Guests the room price covers (Family = 5, Standard = 2, Event Hall = 30) and how many extra guests may be added */
    function baseCap(r)  { return r.extraFee > 0 ? r.extraAfter : r.capacity; }
    function extraCap(r) { return Math.max(0, r.capacity - baseCap(r)); }

    /* "Extra guests in this room" box: extra guests (above what the room offers) are added here as Adult or Child */
    // Draws the "Extra guests in this room" box inside the popup (the question, the extra guest list and the add / remove buttons)
    function renderGuestBox(r) {
        var box = $("#popGuestBox");
        var ask = $("#popExtraAsk");
        var maxExtra = extraCap(r);

        if (!(r.extraFee > 0) || maxExtra < 1) { box.hidden = true; ask.hidden = true; return; }

        var base = baseCap(r);
        var baseFull = (pop.adults + pop.children) >= base;
        var extras = pop.xa + pop.xc;

        if (!baseFull && extras === 0) { extraShown = false; }

        /* the box stays hidden until the guest says they want to add another person */
        box.hidden = !(extraShown || extras > 0);
        ask.hidden = !(baseFull && !extraShown && extras === 0);
        $("#popExtraAskSub").textContent = "This room offers " + base + " guests and is full. Each extra guest pays " +
            peso(r.extraFee) + (cfg.extraPerNight ? " per night" : "") + " (up to " + maxExtra + " extra allowed).";
        if (box.hidden) { return; }
        var maxed = extras >= maxExtra;
        var fee = peso(r.extraFee) + (cfg.extraPerNight ? "/night" : "");
        var html = "", i;

        // One list item for one extra guest, with a remove button
        function chip(type, idx) {
            var label = "Extra " + (type === "adult" ? "Adult " : "Child ") + idx;
            return '<li class="bk-xg is-extra">' +
                '<span class="bk-xg-ico">' + (type === "adult" ? "A" : "C") + '</span>' +
                '<span class="bk-xg-name">' + label + '</span>' +
                '<em>+' + fee + '</em>' +
                '<button type="button" data-rmguest="' + type + '" aria-label="Remove ' + label + '">&times;</button>' +
                '</li>';
        }
        for (i = 1; i <= pop.xa; i++) { html += chip("adult", i); }
        for (i = 1; i <= pop.xc; i++) { html += chip("child", i); }
        $("#popGuestList").innerHTML = html || '<li class="bk-xg-empty">No extra guests.</li>';

        $("#popGuestCount").textContent = (guestsHidden && extras > 0)
            ? "(" + extras + " extra)"
            : (extras ? "(" + extras + " of " + maxExtra + ")" : "");

        /* hide / show the whole box */
        var hideBtn = $("#popGuestHide");
        hideBtn.innerHTML = (extras > 0 && guestsHidden) ? "Show &#9660;" : "Hide &#9650;";
        hideBtn.setAttribute("aria-expanded", String(!guestsHidden));
        $("#popGuestBody").hidden = guestsHidden && extras > 0;

        var canAdd = baseFull && !maxed;
        var toggle = $("#popAddToggle");
        toggle.textContent = addOpen && canAdd ? "Close" : "+ Add extra guest";
        toggle.setAttribute("aria-expanded", String(addOpen && canAdd));
        toggle.disabled = !canAdd;

        $("#popAddMenu").hidden = !(addOpen && canAdd);
        $$("[data-addguest]").forEach(function (b) { b.disabled = !canAdd; });

        var note = $("#popAddFull");
        note.hidden = false;
        if (!baseFull) {
            note.textContent = "Fill the room's " + base + " guests above first. Extra guests can be added here after that.";
        } else if (maxed) {
            note.textContent = "Maximum reached: " + maxExtra + " extra guest" + (maxExtra > 1 ? "s" : "") + " (" + r.capacity + " guests in the room).";
        } else {
            note.textContent = "Each extra guest pays " + fee + ". You can add up to " + (maxExtra - extras) + " more.";
        }
    }

    // Redraws the whole popup: counters, buttons, price per night, extra person fee message and warnings
    function updatePop() {
        var r = rooms[pop.room];
        var cap = r.capacity;
        var base = baseCap(r);
        var extras = pop.xa + pop.xc;
        var maxQty = Math.max(0, unitsLeft(pop.room) - roomsUsedExcept(pop.room, pop.idx));

        if (maxQty > 0 && pop.qty > maxQty) { pop.qty = maxQty; }

        /* FIX: do not overwrite the box the guest is typing in */
        if (document.activeElement !== $("#popQty")) { $("#popQty").value = pop.qty; }
        if (document.activeElement !== $("#popAdults")) { $("#popAdults").value = pop.adults; }
        if (document.activeElement !== $("#popChildren")) { $("#popChildren").value = pop.children; }
        $("#popQtyMax").textContent = unitsLeft(pop.room) + (unitsLeft(pop.room) === 1 ? " unit left" : " units left") + " · Max: " + maxQty;
        $("#popGuestMax").textContent = extraCap(r) > 0
            ? (extras > 0
                ? "Room offers " + base + " guests. Remove the extra guests below to change these."
                : "Room offers " + base + " guests. Need more? Add extra guests below (extra person fee).")
            : "Max: " + cap + " per room";

        // Enables or disables one + / - button
        function setBtn(field, dir, disabled) {
            $('[data-step="' + field + '"][data-dir="' + dir + '"]').disabled = disabled;
        }
        setBtn("qty", -1, pop.qty <= 1);
        setBtn("qty", 1, pop.qty >= maxQty);
        /* the plain counters stop at what the room offers; more people are added as EXTRA guests below */
        setBtn("adults", -1, pop.adults <= 0 || extras > 0);
        setBtn("adults", 1, pop.adults + pop.children >= base);
        setBtn("children", -1, pop.children <= 0 || extras > 0);
        setBtn("children", 1, pop.adults + pop.children >= base);

        var g = pop.adults + pop.children + extras;
        var perNight = r.price + ((cfg.meals && cfg.meals[pop.rate]) || 0) * g;
        var extraN = extraPersons(pop.room, g);
        if (cfg.extraPerNight) { perNight += extraN * (r.extraFee || 0); }
        $("#popPrice").textContent = peso(perNight) + " per night, per room";

        /* live extra-person-fee message */
        var ex = $("#popExtra");
        if (!ex) {
            ex = document.createElement("p");
            ex.id = "popExtra";
            ex.className = "bk-pop-extra";
            $("#popWarn").parentNode.insertBefore(ex, $("#popWarn"));
        }
        if (r.extraFee > 0) {
            ex.hidden = false;
            ex.classList.toggle("is-on", extraN > 0);
            ex.textContent = extraN > 0
                ? "Extra person fee: " + extraN + " extra guest" + (extraN > 1 ? "s" : "") + " \u00d7 " + peso(r.extraFee) +
                  " = " + peso(extraN * r.extraFee) + (cfg.extraPerNight ? " per night" : " per stay") + " (included in the price above)"
                : "The room price covers " + r.extraAfter + " guests. Each extra guest above " + r.extraAfter + " pays " + peso(r.extraFee) +
                  (cfg.extraPerNight ? " per night" : "") + " (up to " + (cap - r.extraAfter) + " extra allowed).";
        } else {
            ex.hidden = true;
        }

        renderGuestBox(r);

        var warn = $("#popWarn");
        if (maxQty < 1) {
            warn.textContent = unitsLeft(pop.room) < 1
                ? r.name + " is not available for these dates."
                : "You have already added all the available " + r.name + " rooms.";
            warn.hidden = false;
        } else if (pop.adults + pop.xa < 1) {
            warn.textContent = "Please add at least 1 adult.";
            warn.hidden = false;
        } else {
            warn.hidden = true;
        }
        $("#popConfirm").disabled = maxQty < 1 || pop.adults + pop.xa < 1;
    }

    // "Confirm" in the popup: saves the changes into the summary line
    function confirmPop() {
        if (!pop) { return; }
        /* CHANGED (guest number box): updates the line being edited (pop.idx) */
        var it = items[pop.idx];
        if (it) {
            it.qty = pop.qty; it.adults = pop.adults + pop.xa; it.children = pop.children + pop.xc;
            it.xa = pop.xa; it.xc = pop.xc;
        }
        closePop();
        refresh();
    }

    // EVENTS: one click listener handles all the buttons of the page (guests + / -, Add, Edit, remove, hide offers, view details, popup buttons)
    /* ---------- events ---------- */
    document.addEventListener("click", function (e) {
        var t = e.target.closest("button");
        if (!t) { return; }

        if (t.disabled) { return; }

        /* NEW (guest number box): + / - buttons of the GUESTS dropdown in the banner */
        if (t.hasAttribute("data-pstep")) {
            var pf = t.getAttribute("data-pstep");
            setParty(pf, party[pf] + +t.getAttribute("data-dir"));
            return;
        }

        if (t.classList.contains("bk-add")) {
            /* CHANGED (guest number box): "Add" always puts the room in the Reservation Summary using the guest number
               (a new line, so the same room can be added again with another number). No guest number yet: point to the box. */
            if (!partyTotal()) {
                remindGuestNumber("Enter your number of guests first, then press Add on a room.", true);
            } else {
                quickAdd(+t.dataset.room, t.dataset.rate, t);
            }
        } else if (t.hasAttribute("data-edit")) {
            var editIdx = +t.getAttribute("data-edit");
            var it = items[editIdx];
            var btn = $('.bk-add[data-room="' + it.room + '"][data-rate="' + it.rate + '"]');
            openPop(editIdx, btn);
        } else if (t.hasAttribute("data-remove")) {
            items.splice(+t.getAttribute("data-remove"), 1);
            refresh();
        } else if (t.hasAttribute("data-toggle-offers")) {
            var card = t.closest(".bk-room");
            var hidden = card.classList.toggle("offers-hidden");
            t.setAttribute("aria-expanded", String(!hidden));
            t.querySelector("span").textContent = hidden ? "Show offers" : "Hide offers";
        } else if (t.hasAttribute("data-toggle-terms")) {
            var more = t.closest(".bk-room-info").querySelector(".bk-terms-more");
            more.hidden = !more.hidden;
            t.setAttribute("aria-expanded", String(!more.hidden));
            t.textContent = more.hidden ? "View details" : "Hide details";
        } else if (t.id === "popExtraAskBtn" && pop) {
            extraShown = true;
            addOpen = true;
            updatePop();
        } else if (t.id === "popGuestHide" && pop) {
            if (pop.xa + pop.xc > 0) {
                guestsHidden = !guestsHidden;      // keep the extra guests, just fold the box
            } else {
                extraShown = false;                // nothing added: go back to the question
                addOpen = false;
            }
            updatePop();
        } else if (t.id === "popAddToggle" && pop) {
            addOpen = !addOpen;
            updatePop();
        } else if (t.hasAttribute("data-addguest") && pop) {
            var rr = rooms[pop.room];
            if (pop.adults + pop.children >= baseCap(rr) && pop.xa + pop.xc < extraCap(rr)) {
                if (t.getAttribute("data-addguest") === "adult") { pop.xa++; } else { pop.xc++; }
            }
            if (pop.xa + pop.xc >= extraCap(rr)) { addOpen = false; }
            updatePop();
        } else if (t.hasAttribute("data-rmguest") && pop) {
            var kind = t.getAttribute("data-rmguest") === "adult" ? "xa" : "xc";
            if (pop[kind] > 0) { pop[kind]--; }
            updatePop();
        } else if (t.hasAttribute("data-step") && pop) {
            var field = t.getAttribute("data-step");
            pop[field] += +t.getAttribute("data-dir");
            updatePop();
        }
    });

    // Typing in the Quantity / Adults / Children boxes of the popup (the + and - buttons still work)
    /* Typing in the Quantity / Adults / Children boxes (the + and - buttons still work) */
    [["qty", "#popQty"], ["adults", "#popAdults"], ["children", "#popChildren"]].forEach(function (pair) {
        var field = pair[0], el = $(pair[1]);

        el.addEventListener("focus", function () { el.select(); });
        el.addEventListener("keydown", function (e) {
            if (e.key === "Enter") { e.preventDefault(); el.blur(); }
        });
        el.addEventListener("blur", function () { if (pop) { updatePop(); } });   // an empty box goes back to its real value
        el.addEventListener("input", function () {
            if (!pop) { return; }
            var digits = el.value.replace(/\D/g, "").slice(0, 3);
            if (digits === "") { el.value = ""; return; }                          // let the guest clear the box and type again
            var n = parseInt(digits, 10);
            var r = rooms[pop.room];

            if (field === "qty") {
                var maxQty = Math.max(0, unitsLeft(pop.room) - roomsUsedExcept(pop.room, pop.idx));
                n = maxQty > 0 ? Math.min(Math.max(n, 1), maxQty) : pop.qty;
            } else if (pop.xa + pop.xc > 0) {
                n = pop[field];                                                    // extra guests were added: remove them first
            } else {
                var other = field === "adults" ? pop.children : pop.adults;
                n = Math.min(n, Math.max(0, baseCap(r) - other));                  // the plain boxes stop at what the room offers
            }
            pop[field] = n;
            updatePop();
            el.value = n;
        });
    });

    // Typing a number in the GUESTS dropdown (Adults, Children, Infants, Pets)
    /* NEW (guest number box): typing a number in the GUESTS dropdown (Adults, Children, Infants, Pets) */
    [["adults", "#partyAdults"], ["children", "#partyChildren"], ["infants", "#partyInfants"], ["pets", "#partyPets"]].forEach(function (pair) {
        var field = pair[0], el = $(pair[1]);
        el.addEventListener("focus", function () { el.select(); });
        el.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); el.blur(); } });
        el.addEventListener("blur", function () { renderParty(); });
        el.addEventListener("input", function () {
            var digits = el.value.replace(/\D/g, "").slice(0, 2);
            if (digits === "") { el.value = ""; party[field] = 0; refresh(); return; }   // FIX: empty = 0, box left empty while typing
            party[field] = Math.min(PARTY_MAX[field], parseInt(digits, 10));
            refresh();
            if (el.value !== String(party[field])) { el.value = party[field]; }
        });
    });

    // GUESTS dropdown: opens from the button, closes with Done, Esc or a click outside
    /* NEW (booking banner): GUESTS dropdown: opens from the button, closes with Done, Esc or a click outside */
    $("#guestsBtn").addEventListener("click", function () { toggleGuests(); });
    $("#guestsDone").addEventListener("click", function () { toggleGuests(false); $("#guestsBtn").focus(); });
    document.addEventListener("click", function (e) {
        if (!$("#guestsPanel").hidden && !e.target.closest("#guestNumberBox")) { toggleGuests(false); }
    });

    // Popup buttons, the dark background, the Yes / No question and the Esc key
    $("#popConfirm").addEventListener("click", confirmPop);
    $("#popCancel").addEventListener("click", closePop);
    backdrop.addEventListener("click", function () { if (askState) { closeAsk(); } else { closePop(); } });   // CHANGED (guest number box): also closes the Yes / No question
    $("#askYes").addEventListener("click", function () { answerAsk(true); });    // NEW (guest number box)
    $("#askNo").addEventListener("click", function () { answerAsk(false); });    // NEW (guest number box)
    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && !$("#guestsPanel").hidden) { toggleGuests(false); $("#guestsBtn").focus(); }
        else if (e.key === "Escape" && askState) { closeAsk(); } else if (e.key === "Escape" && pop) { closePop(); }
    });
    window.addEventListener("resize", function () { if (pop) { placePop(); } });

    // Mobile bar: "View summary" scrolls to the Reservation Summary
    $("#mbGo").addEventListener("click", function () {
        $("#summary").scrollIntoView({ behavior: "smooth", block: "start" });
    });

    // Book Now submits this form to guest_info.php, after a last availability check
    // Book Now submits this form to guest_info.php
    var formChecked = false;
    $("#bookingForm").addEventListener("submit", function (e) {
        if (!items.length || !nights() || !items.every(function (it) { return it.adults >= 1; })) {
            e.preventDefault();
            return;
        }
        if (formChecked) { return; }      // availability just confirmed: let the form go

        /* last real-time check right before leaving the page */
        e.preventDefault();
        var form = this;
        $("#bookNow").disabled = true;
        loadAvailability(function (ok, changed) {
            $("#bookNow").disabled = false;
            if (!ok) { return; }
            if (changed || !items.length) {
                var bar = $("#bkLive");
                if (bar) { bar.scrollIntoView({ behavior: "smooth", block: "center" }); }
                return;               // selection was reduced: let the guest review it first
            }
            $("#cartField").value = JSON.stringify(items.map(function (it) {
                return { room_id: it.room, rate: it.rate, qty: it.qty, adults: it.adults, children: it.children };
            }));
            $("#infantsField").value = party.infants;      // NEW (booking banner)
            $("#petsField").value = party.pets;
            formChecked = true;
            form.submit();
        });
    });

    // STICKY BANNER: measures the banner height so the Reservation Summary sticks just under it
    /* NEW (booking banner): the banner's height changes (live availability bar, messages, window size), so the
       Reservation Summary measures it and sticks just under it: it can never be buried by the banner. */
    function syncStickyTop() {
        var bar = $(".bk-datebar");
        if (!bar) { return; }
        var cs = getComputedStyle(bar);
        var top = parseFloat(cs.top) || 0;                                  // the banner's own sticky offset
        /* collapsed: only the small pill is visible, so the summary can sit higher */
        var h = bar.classList.contains("is-collapsed")
            ? (parseFloat(cs.paddingTop) || 0) + $("#bkMini").offsetHeight
            : bar.offsetHeight;
        document.documentElement.style.setProperty("--bk-sticky-top", Math.ceil(top + h + 14) + "px");
    }
    if (window.ResizeObserver) { new ResizeObserver(syncStickyTop).observe($(".bk-datebar")); }
    window.addEventListener("resize", syncStickyTop);
    syncStickyTop();

    // The banner turns into a small pill when you scroll down; click the pill to show it again
    /* NEW (banner hides on scroll): the banner turns into a small pill when you scroll down; click the pill to show it again.
       It shows again by itself near the top of the page. After you click the pill it stays open until you scroll down some more. */
    var bkBar = $(".bk-datebar");
    var lastScrollY = window.pageYOffset;
    var pinnedY = null;                       // where the banner was opened by hand
    var scrollTick = false;

    // Collapses or expands the banner
    function setCollapsed(on) {
        if (on === bkBar.classList.contains("is-collapsed")) { return; }
        if (on) {
            bkBar.style.height = bkBar.offsetHeight + "px";    // keep the height so the page below does not jump
            bkBar.classList.add("is-collapsed");
        } else {
            bkBar.classList.remove("is-collapsed");
            bkBar.style.height = "";
        }
        syncStickyTop();
    }
    // Opens the banner by hand
    function showBanner() { pinnedY = window.pageYOffset; setCollapsed(false); }

    $("#bkMini").addEventListener("click", showBanner);
    // On scroll: show the banner near the top, collapse it when scrolling down (unless it is being used)
    window.addEventListener("scroll", function () {
        if (scrollTick) { return; }
        scrollTick = true;
        window.requestAnimationFrame(function () {
            scrollTick = false;
            var y = window.pageYOffset;
            var down = y > lastScrollY;
            lastScrollY = y;
            if (y < 80) { pinnedY = null; setCollapsed(false); return; }          // near the top: always show
            if (!down || bkBar.classList.contains("is-collapsed")) { return; }
            /* in use: keep it open only while the guests dropdown is open or a date / number box in the banner is being edited.
               FIX: a focused button (the GUESTS button, + / -, Done) no longer blocks it, that was why it never collapsed after adding guests */
            var ae = document.activeElement;
            var editing = ae && ae.tagName === "INPUT" && bkBar.contains(ae) && ae.offsetParent !== null;
            if (!$("#guestsPanel").hidden || editing) { return; }
            if (pinnedY !== null && y < pinnedY + 120) { return; }                 // just opened by hand
            if (y > 160) { setCollapsed(true); }
        });
    }, { passive: true });

    // START: set up dates, room badges and the first draw of the page
    initDates();
    initFitBadges();   // CHANGED: was initGuestFilter();
    refresh();

    // Coming from "Book Now" on the Rooms page: go straight to the room that was picked
    /* Coming from "Book Now" on the Rooms page: go straight to the room that was picked */
    function focusChosenRoom() {
        var id = +cfg.focusRoom;
        if (!id || !rooms[id]) { return; }
        var card = $('.bk-room[data-room="' + id + '"]');
        if (!card) { return; }
        card.classList.remove("offers-hidden");
        card.scrollIntoView({ block: "center" });
        card.classList.add("bk-picked");
        var btn = card.querySelector('.bk-add[data-rate="room"]') || card.querySelector(".bk-add");
        /* CHANGED (guest number box): coming from "Book Now" on the Rooms page no longer opens the popup.
           With a guest number (homepage search) the room is added right away; without one the GUESTS button in the banner is highlighted. */
        if (btn && !btn.disabled && !items.length) {
            if (partyTotal()) { quickAdd(id, btn.dataset.rate, btn); } else { remindGuestNumber("Enter your number of guests first, then press Add on a room.", false); }
        }
    }

    // First availability check, then jump to the chosen room
    var firstLoad = true;
    loadAvailability(function () {
        if (firstLoad) { firstLoad = false; focusChosenRoom(); }
    });
})();