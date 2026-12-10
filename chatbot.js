/* =========================================================
   BELLA VISTA CUSTOMER ASSISTANT (automated Q&A)
   Edit HOTEL below to match your real details.
   ========================================================= */
// Everything is wrapped in a function so its variables stay private
(function () {
    "use strict";

    // ---------- EDIT THESE: hotel details used in the answers ----------
    const HOTEL = {
        address:   "Bella Vista Hotel & Events Place, [Street, Barangay, City, Province]",
        mapsQuery: "Bella Vista Hotel & Events Place",   // used for the Google Maps pin / directions
        phone:     "+63 900 000 0000",
        email:     "info@bellavistahotel.com",
        social:    "Facebook: facebook.com/bellavistahotel  |  Instagram: @bellavistahotel",
        checkIn:   "2:00 PM",
        checkOut:  "12:00 NN",
        frontDesk: "24 hours a day, 7 days a week",
        downPayment: "Yes. A 50% downpayment is required to confirm your reservation, and the balance is paid upon check-in. The exact amounts are shown during booking and on your invoice.",
        payments:  "Cash at the front desk and the payment options shown on the booking page."
    };

    // ---------- Page links ----------
    // Links used by the "action" buttons under answers
    const LINKS = {
        booking: "booking.php",
        rooms:   "rooms.php",
        amenities: "rooms.php",
        gallery: "hotel_gallery.php",
        account: "user_page.php",
        map: "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(HOTEL.mapsQuery)
    };

    // ---------- Question bank (category -> questions) ----------
    // action: { label, href, external? } shows a button under the answer.
    // The Book Now button used by several answers
    const BOOK = { label: "Book Now", href: LINKS.booking };
    // All topics (categories) and their ready-made questions and answers
    const CATEGORIES = [
        { id: "common", title: "Common Inquiry", questions: [
            { q: "Where is Bella Vista Hotel located?",
              a: "We are at: " + HOTEL.address + ". Open the map to see our pin and get directions with an estimated time of arrival from where you are.",
              action: { label: "Open Map / ETA", href: LINKS.map, external: true } },
            { q: "Where can I book my stay?",
              a: "You can book directly on our booking page. Choose your dates, number of guests and room type.",
              action: { label: "Go to Booking", href: LINKS.booking } },
            { q: "How much is your room?",
              a: "Our room rates vary depending on the room type, number of guests, and selected dates. You may check our available rooms and current rates through our booking page.",
              action: { label: "View Room Rates", href: LINKS.rooms } },
            { q: "What types of rooms are available?",
              a: "We offer three kinds of accommodation:\n\u2022 Standard Rooms (A, B, C): cozy rooms for 3 guests (4 maximum, \u20b11,000 extra for the 4th guest), \u20b13,500 per night\n\u2022 Family Rooms (A, B, C): spacious rooms for 4-5 guests, \u20b16,000 per night\n\u2022 Event Hall: open-air hall for 30 guests (40 maximum), \u20b115,000 per night",
              action: { label: "View Our Rooms", href: LINKS.rooms } },
            { q: "What amenities and facilities does the hotel offer?",
              a: "Guests can enjoy a swimming pool, gym, lounge area, buffet and restaurant, function area for events, a reception lobby and on-site parking.",
              action: { label: "Explore Amenities", href: LINKS.amenities } },
            { q: "What are your check-in and check-out times?",
              a: "Check-in is at " + HOTEL.checkIn + " and check-out is at " + HOTEL.checkOut + "." }
        ]},
        { id: "booking", title: "Booking Assistance", questions: [
            { q: "How do I make a reservation?",
              a: "1. Open the booking page.\n2. Pick your check-in and check-out dates, guests and room.\n3. Fill in your contact details and submit.\n4. Your invoice and booking summary will be shown right after.",
              action: BOOK },
            { q: "Can I book a room online?",
              a: "Yes! You can reserve a room online anytime through our booking page.",
              action: BOOK },
            { q: "How can I confirm my reservation?",
              a: "After you submit your booking, an invoice is generated. Log in to My Account to see the status of your reservation. You may also call us at " + HOTEL.phone + ".",
              action: { label: "My Account", href: LINKS.account } },
            { q: "Can I modify or cancel my booking?",
              a: "Please contact our front desk at " + HOTEL.phone + " or " + HOTEL.email + " with your booking details and we will assist you with changes. Note that cancellations made less than 3 days before check-in are strictly non-refundable." },
            { q: "What payment methods do you accept?",
              a: HOTEL.payments },
            { q: "Do I need to pay a down payment to reserve a room?",
              a: HOTEL.downPayment },
            { q: "Can I request an early check-in or late check-out?",
              a: "Requests are subject to room availability. Standard check-in is " + HOTEL.checkIn + " and check-out is " + HOTEL.checkOut + ". Please message or call the front desk ahead of your stay to arrange it." }
        ]},
        { id: "info", title: "Hotel Information", questions: [
            { q: "Is parking available for guests?",
              a: "Yes, we have an on-site parking area for hotel guests and event visitors.",
              action: { label: "See Parking Area", href: LINKS.gallery } },
            { q: "Is Wi-Fi available at the hotel?",
              a: "Please ask our front desk about Wi-Fi access during your stay. They will gladly give you the network details." },
            { q: "Do you have a swimming pool?",
              a: "Yes! Cool off in our swimming pool, surrounded by greenery and mountain views.",
              action: { label: "See the Pool", href: LINKS.gallery } },
            { q: "Is the food buffet included in the room rate?",
              a: "The Best Available Rate is room only. You can choose the \"Room with Food Buffet\" option when booking for \u20b1300 per guest, per night. For the Event Hall, the \"Event Hall with Food Buffet\" option is \u20b11,000 per head.",
              action: { label: "View Our Rooms", href: LINKS.rooms } },
            { q: "Are pets allowed in the hotel?",
              a: "Please contact our front desk at " + HOTEL.phone + " before your stay to confirm our pet policy." },
            { q: "Do you accommodate walk-in guests?",
              a: "Yes, walk-ins are welcome, subject to room availability. To guarantee a room, we recommend booking online first.",
              action: BOOK },
            { q: "Do you have facilities for events and special occasions?",
              a: "Yes! Our function area is a flexible space for celebrations, family gatherings and company events.",
              action: { label: "See Function Area", href: LINKS.gallery } }
        ]},
        { id: "guest", title: "Guest Assistance & Concerns", questions: [
            { q: "What should I do if I encounter a problem with my reservation?",
              a: "We are sorry for the trouble. Please contact the front desk at " + HOTEL.phone + " or " + HOTEL.email + " with your name and booking details so we can fix it quickly.",
              action: { label: "My Account", href: LINKS.account } },
            { q: "How can I request additional towels or room supplies?",
              a: "Call the front desk from your room phone or visit the reception lobby and tell us what you need. Our staff will bring it to your room." },
            { q: "What should I do if I need immediate assistance?",
              a: "Please go to the front desk or call us right away at " + HOTEL.phone + ". Our front desk is available " + HOTEL.frontDesk + ". For emergencies, call 911." }
        ]},
        { id: "contact", title: "Contact Information", questions: [
            { q: "What is your contact number?",
              a: "You can reach us at " + HOTEL.phone + "." },
            { q: "What is your official email address?",
              a: "Our official email is " + HOTEL.email + "." },
            { q: "Where can I find your social media accounts?",
              a: HOTEL.social },
            { q: "What time is your front desk available?",
              a: "Our front desk is available " + HOTEL.frontDesk + "." }
        ]}
    ];



    // FREE-TEXT MATCHING: lets the guest type a question and finds the closest ready-made answer
    // ---------- Free-text matching: guest types a question ----------
    // Extra words guests might use for each question (added to the question text itself).
    // Extra words guests might use for each question
    const KEYWORDS = {
        "Where is Bella Vista Hotel located?": "address location located where map direction directions find how to get route eta arrive far near",
        "Where can I book my stay?": "book booking reserve reservation stay where online page",
        "How much is your room?": "price prices rate rates cost how much fee pay per night cheap expensive",
        "What types of rooms are available?": "room rooms type types standard family hall suite available accommodation",
        "What amenities and facilities does the hotel offer?": "amenities facilities offer services gym restaurant lounge include features",
        "What are your check-in and check-out times?": "check in checkin check out checkout time times schedule arrive leave what time",
        "How do I make a reservation?": "make reservation reserve how book steps process",
        "Can I book a room online?": "online website internet book room",
        "How can I confirm my reservation?": "confirm confirmation confirmed status verify booking reservation",
        "Can I modify or cancel my booking?": "modify change cancel cancellation reschedule edit refund move date",
        "What payment methods do you accept?": "payment pay methods cash card gcash credit debit paymaya maya bank transfer",
        "Do I need to pay a down payment to reserve a room?": "down payment deposit downpayment advance reserve pay first",
        "Can I request an early check-in or late check-out?": "early late check in checkin check out checkout extend extension",
        "Is parking available for guests?": "parking park car vehicle garage",
        "Is Wi-Fi available at the hotel?": "wifi wi-fi internet wireless connection password",
        "Do you have a swimming pool?": "pool swimming swim",
        "Is the food buffet included in the room rate?": "breakfast food buffet meal meals included restaurant eat dining",
        "Are pets allowed in the hotel?": "pet pets dog dogs cat cats animal animals",
        "Do you accommodate walk-in guests?": "walk walkin walk-in without reservation no booking",
        "Do you have facilities for events and special occasions?": "event events wedding birthday party celebration function hall occasion venue meeting",
        "What should I do if I encounter a problem with my reservation?": "problem issue complaint wrong error reservation booking mistake trouble concern",
        "How can I request additional towels or room supplies?": "towel towels supplies pillow blanket soap toiletries extra request housekeeping",
        "What should I do if I need immediate assistance?": "emergency urgent immediate help assistance now asap",
        "What is your contact number?": "contact number phone call telephone mobile cellphone landline",
        "What is your official email address?": "email e-mail mail address gmail",
        "Where can I find your social media accounts?": "social media facebook instagram page tiktok twitter messenger",
        "What time is your front desk available?": "front desk reception available hours open open hours staff"
    };
    // Common words that are ignored when matching
    const STOP = new Set(("a an the is are do you your i me my we our can to of in on at for and or with it be there any have has " +
        "what when where how which who please hi hello hey po ba ang ng sa mga").split(" "));

    // Splits a sentence into lowercase words without the common words
    function tokens(str) {
        return str.toLowerCase().replace(/[^a-z0-9\- ]+/g, " ").split(/\s+/).filter(function (w) {
            return w && !STOP.has(w);
        });
    }

    // Build a searchable index once (every question with its extra words)
    // Build a searchable index once.
    const INDEX = [];
    CATEGORIES.forEach(function (cat) {
        cat.questions.forEach(function (item) {
            INDEX.push({ item: item, words: new Set(tokens(item.q + " " + (KEYWORDS[item.q] || ""))) });
        });
    });

    // Finds the best matching question for the typed text (null if nothing matches well)
    function findAnswer(text) {
        const words = tokens(text);
        if (!words.length) return null;
        let best = null, bestScore = 0;
        INDEX.forEach(function (entry) {
            let score = 0;
            words.forEach(function (w) {
                if (entry.words.has(w)) score += 2;
                else if (w.length > 3 && (entry.words.has(w.replace(/s$/, "")) || entry.words.has(w + "s"))) score += 2;
            });
            // bonus when the guest's wording is close to the preset question
            if (text.toLowerCase().trim().replace(/[?.!]+$/, "") === entry.item.q.toLowerCase().replace(/[?.!]+$/, "")) score += 10;
            if (score > bestScore) { bestScore = score; best = entry.item; }
        });
        return bestScore >= 2 ? best : null;
    }

    // Replies to thanks, greetings and goodbyes
    function smallTalk(text) {
        const t = text.toLowerCase();
        if (/\b(thanks|thank you|salamat|ty)\b/.test(t)) return "You're welcome! Is there anything else I can help you with?";
        if (/^\s*(hi|hello|hey|good (morning|afternoon|evening)|kumusta)\b/.test(t)) return "Hello! How can I help you today? Type your question or pick a topic below.";
        if (/\b(bye|goodbye)\b/.test(t)) return "Thank you for visiting Bella Vista. Have a lovely day!";
        return null;
    }

    // Make the finder available to other scripts
    window.BellaVistaChat = { findAnswer: findAnswer };

    // CSS for the chat button and window (added to the page by build() below)
    // ---------- Styles (injected) ----------
    const css = `
.chat-toggle{position:fixed;right:25px;bottom:96px;z-index:99998;display:flex;align-items:center;justify-content:center;width:58px;height:58px;padding:0;font-size:26px;line-height:1;color:var(--paper,#F2EBD8);background:var(--forest,#395442);border:2px solid rgba(255,255,255,.85);border-radius:50%;box-shadow:0 8px 22px rgba(31,48,38,.35);cursor:pointer;transition:background-color .2s,color .2s,transform .2s}
.chat-toggle:hover,.chat-toggle.open{background:var(--wasabi,#C6D94C);color:var(--forest,#395442);transform:scale(1.08)}
.chat-toggle:focus-visible,.chat-chip:focus-visible,.chat-close:focus-visible,.chat-action:focus-visible{outline:3px solid var(--gold,#EBBA4A);outline-offset:2px}
.chat-window{position:fixed;right:25px;bottom:166px;z-index:99998;display:flex;flex-direction:column;width:360px;max-width:calc(100vw - 30px);height:520px;max-height:calc(100vh - 190px);overflow:hidden;background:var(--card,#FCFAF2);border:1px solid var(--line,#DDD6BF);border-radius:20px;box-shadow:0 16px 40px rgba(31,48,38,.30);font-family:var(--font-body,"Nunito Sans","Segoe UI",Arial,sans-serif)}
.chat-window[hidden]{display:none}
.chat-header{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px;color:var(--paper,#F2EBD8);background:var(--forest,#395442)}
.chat-header strong{display:block;font-family:var(--font-display,Georgia,serif);font-size:1.05rem;font-weight:400}
.chat-header small{display:block;margin-top:2px;font-size:.78rem;opacity:.85}
.chat-close{width:32px;height:32px;padding:0;font-size:24px;line-height:1;color:var(--paper,#F2EBD8);background:transparent;border:0;border-radius:50%;cursor:pointer}
.chat-close:hover{background:var(--wasabi,#C6D94C);color:var(--forest,#395442)}
.chat-messages{flex:1;display:flex;flex-direction:column;gap:10px;padding:14px;overflow-y:auto;background:var(--paper,#F2EBD8)}
.chat-msg{max-width:88%;padding:10px 13px;font-size:.92rem;line-height:1.45;white-space:pre-line;border-radius:16px}
.chat-bot{align-self:flex-start;color:#263a2f;background:var(--card,#FCFAF2);border:1px solid var(--line,#DDD6BF);border-bottom-left-radius:4px}
.chat-user{align-self:flex-end;color:var(--paper,#F2EBD8);background:var(--forest,#395442);border-bottom-right-radius:4px}
.chat-typing{color:var(--muted,#52675A);letter-spacing:2px}
.chat-action{display:inline-block;margin-top:10px;padding:7px 14px;font-size:.85rem;font-weight:700;text-decoration:none;color:var(--forest,#395442);background:var(--wasabi,#C6D94C);border-radius:999px}
.chat-action:hover{background:var(--forest,#395442);color:var(--paper,#F2EBD8)}
.chat-form{display:flex;gap:8px;padding:10px 12px;background:var(--card,#FCFAF2);border-top:1px solid var(--line,#DDD6BF)}
.chat-input{flex:1;min-width:0;padding:9px 12px;font:inherit;font-size:.9rem;color:#263a2f;background:#fff;border:1.5px solid var(--line,#DDD6BF);border-radius:999px}
.chat-input:focus{outline:none;border-color:var(--forest,#395442)}
.chat-send{padding:0 16px;font:inherit;font-size:.88rem;font-weight:700;color:var(--forest,#395442);background:var(--wasabi,#C6D94C);border:0;border-radius:999px;cursor:pointer}
.chat-send:hover{background:var(--forest,#395442);color:var(--paper,#F2EBD8)}
.chat-send:focus-visible,.chat-input:focus-visible{outline:3px solid var(--gold,#EBBA4A);outline-offset:2px}
.chat-options{display:flex;flex-direction:column;gap:6px;max-height:30%;padding:10px 12px 12px;overflow-y:auto;background:var(--card,#FCFAF2);border-top:1px solid var(--line,#DDD6BF)}
.chat-chip{padding:8px 12px;font:inherit;font-size:.86rem;text-align:left;color:var(--forest,#395442);background:#fff;border:1.5px solid var(--forest,#395442);border-radius:12px;cursor:pointer;transition:background-color .15s,color .15s}
.chat-chip:hover{background:var(--forest,#395442);color:var(--paper,#F2EBD8)}
.chat-chip-back{color:var(--muted,#52675A);border-color:var(--line,#DDD6BF)}
@media (max-width:480px){.chat-toggle{right:16px;bottom:88px}.chat-window{right:15px;bottom:156px;width:calc(100vw - 30px);max-height:calc(100vh - 175px)}}
@media (prefers-reduced-motion:reduce){.chat-toggle{transition:none}}`;

    // Builds the chat button and window and adds their behaviour (runs once)
    function build() {
        if (document.getElementById("chatToggle")) return;

        // Add the styles to the page
        const style = document.createElement("style");
        style.textContent = css;
        document.head.appendChild(style);

        // Add the chat button and window to the page
        document.body.insertAdjacentHTML("beforeend", `
<button id="chatToggle" class="chat-toggle" type="button" aria-label="Open customer assistant" aria-expanded="false" aria-controls="chatWindow" title="Need help? Chat with us"><span aria-hidden="true">&#128172;</span></button>
<section id="chatWindow" class="chat-window" role="dialog" aria-label="Bella Vista customer assistant" hidden>
  <header class="chat-header">
    <div><strong>Bella Vista Assistant</strong><small>Automated answers, available 24/7</small></div>
    <button id="chatClose" class="chat-close" type="button" aria-label="Close chat">&times;</button>
  </header>
  <div id="chatMessages" class="chat-messages" aria-live="polite"></div>
  <form id="chatForm" class="chat-form" autocomplete="off">
    <input id="chatInput" class="chat-input" type="text" maxlength="200" placeholder="Type your question..." aria-label="Type your question">
    <button class="chat-send" type="submit">Send</button>
  </form>
  <div id="chatOptions" class="chat-options"></div>
</section>`);

        // Find the chat elements
        const toggle = document.getElementById("chatToggle");
        const win = document.getElementById("chatWindow");
        const closeBtn = document.getElementById("chatClose");
        const messages = document.getElementById("chatMessages");
        const options = document.getElementById("chatOptions");
        const form = document.getElementById("chatForm");
        const input = document.getElementById("chatInput");
        let started = false;

        // Scrolls the messages to the newest one
        function scrollDown() { messages.scrollTop = messages.scrollHeight; }

        // Adds a message to the chat (who = "bot" or "user"); an optional action adds a button under it
        function addMessage(text, who, action) {
            const row = document.createElement("div");
            row.className = "chat-msg chat-" + who;
            row.textContent = text;
            if (action) {
                const a = document.createElement("a");
                a.className = "chat-action";
                a.href = action.href;
                a.textContent = action.label;
                if (action.external) { a.target = "_blank"; a.rel = "noopener"; }
                row.appendChild(a);
            }
            messages.appendChild(row);
            scrollDown();
            return row;
        }

        // Shows "..." for a moment, then the bot's real answer
        function botReply(text, action, then) {
            const typing = addMessage("\u2026", "bot typing");
            setTimeout(function () {
                typing.remove();
                addMessage(text, "bot", action);
                if (then) then();
            }, 450);
        }

        // Shows the clickable choices under the messages
        function setOptions(items, onPick, backLabel, onBack) {
            options.innerHTML = "";
            items.forEach(function (item) {
                const b = document.createElement("button");
                b.type = "button";
                b.className = "chat-chip";
                b.textContent = item.label;
                b.addEventListener("click", function () { onPick(item); });
                options.appendChild(b);
            });
            if (backLabel) {
                const back = document.createElement("button");
                back.type = "button";
                back.className = "chat-chip chat-chip-back";
                back.textContent = backLabel;
                back.addEventListener("click", onBack);
                options.appendChild(back);
            }
            options.scrollTop = 0;
        }

        // First level: the list of topics
        function showCategories() {
            setOptions(
                CATEGORIES.map(function (c) { return { label: c.title, cat: c }; }),
                function (item) {
                    addMessage(item.cat.title, "user");
                    botReply("Sure! Which question can I help you with?", null, function () { showQuestions(item.cat); });
                }
            );
        }

        // Second level: the list of questions of one topic
        function showQuestions(cat) {
            setOptions(
                cat.questions.map(function (q) { return { label: q.q, item: q }; }),
                function (pick) {
                    addMessage(pick.item.q, "user");
                    botReply(pick.item.a, pick.item.action, function () {
                        botReply("Is there anything else I can help you with?", null, function () { showQuestions(cat); });
                    });
                },
                "\u2190 Back to topics",
                function () {
                    addMessage("Back to topics", "user");
                    botReply("Of course. Choose a topic:", null, showCategories);
                }
            );
        }

        // Opens the chat window (greets the guest the first time)
        function open() {
            win.hidden = false;
            toggle.setAttribute("aria-expanded", "true");
            toggle.classList.add("open");
            if (!started) {
                started = true;
                addMessage("Hello! Welcome to Bella Vista Hotel & Events Place. I'm your automated assistant. Type your question below or pick a topic.", "bot");
                showCategories();
            }
            scrollDown();
            setTimeout(function () { input.focus(); }, 0);
        }

        // Closes the chat window
        function close() {
            win.hidden = true;
            toggle.setAttribute("aria-expanded", "false");
            toggle.classList.remove("open");
            toggle.focus();
        }

        // When the guest sends a typed question: small talk, a matching answer, or a "not found" message
        form.addEventListener("submit", function (e) {
            e.preventDefault();
            const text = input.value.trim();
            if (!text) return;
            input.value = "";
            addMessage(text, "user");

            const chat = smallTalk(text);
            if (chat) { botReply(chat); return; }

            const found = findAnswer(text);
            if (found) {
                botReply(found.a, found.action, function () {
                    botReply("Is there anything else I can help you with?");
                });
            } else {
                botReply("Sorry, I couldn't find an answer to that. You can pick a topic below, or contact our front desk at " +
                    HOTEL.phone + " or " + HOTEL.email + " and our staff will gladly help.", null, showCategories);
            }
        });

        // Button, close button and Esc key open / close the chat
        toggle.addEventListener("click", function () { win.hidden ? open() : close(); });
        closeBtn.addEventListener("click", close);
        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape" && !win.hidden) close();
        });
    }

    // Build the chat when the page is ready
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", build);
    } else {
        build();
    }
})();