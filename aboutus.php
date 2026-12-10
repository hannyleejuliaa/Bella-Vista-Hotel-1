<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us | Bella Vista</title>
    <link rel="stylesheet" href="Design.css">
    <!-- Background music script -->
    <script src="music.js"></script>
</head>
<body>

<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- This style block sits in <body> on purpose: music.js swaps only the body between pages,
     so styles placed in <head> would be lost when visitors arrive through the page-swap. -->
<!-- Styles used only on this page -->
<style>
/* ===== About Us page layout (uses the colors and fonts from Design.css) ===== */
.ab-page { --ab-max: 1200px; --ab-gutter: clamp(16px, 3vw, 48px); }

/* ---------- 1. VISIT: working time + location + map (top of the page) ---------- */
.ab-visit {
    display: grid;
    grid-template-columns: minmax(0, 5fr) minmax(0, 6fr);
    gap: 28px;
    max-width: var(--ab-max);
    margin: 0 auto;
    padding: 50px var(--ab-gutter) 10px;
    align-items: stretch;
}
.ab-visit-info {
    padding: 34px 34px 30px;
    background: var(--card);
    border: 1.5px solid var(--line);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow);
}
.ab-visit-info h2 { margin: 0 0 6px; font-size: clamp(1.7rem, 2.6vw, 2.2rem); }
.ab-visit-info .ab-sub { margin: 0 0 18px; color: var(--muted); }

.ab-hours { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 0 0 30px; padding: 0; list-style: none; }
.ab-hours li {
    padding: 14px 14px 12px;
    background: var(--mist);
    border-radius: var(--radius-md);
    color: var(--muted);
    font-size: .92rem;
    line-height: 1.3;
}
.ab-hours svg { display: block; width: 22px; height: 22px; margin-bottom: 8px; fill: none; stroke: var(--forest); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.ab-hours strong { display: block; margin-top: 2px; font-family: var(--font-display); font-weight: 400; font-size: 1.12rem; color: var(--forest); }

.ab-address { margin: 0 0 16px; color: var(--muted); font-size: 1.05rem; }
.ab-visit-info .btn { margin-top: 0; }

.ab-map { margin: 0; overflow: hidden; min-height: 340px; border-radius: var(--radius-lg); border: 2px solid var(--line); box-shadow: var(--shadow); background: var(--mist); }
.ab-map iframe { display: block; width: 100%; height: 100%; min-height: 340px; border: 0; }

/* ---------- 2. ABOUT + HISTORY: bigger text, smaller photo ---------- */
.ab-split {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(260px, 420px);
    align-items: center;
    gap: clamp(32px, 6vw, 80px);
    max-width: var(--ab-max);
    margin: 0 auto;
    padding: 70px var(--ab-gutter) 10px;
}
.ab-split.reverse { grid-template-columns: minmax(260px, 420px) minmax(0, 1fr); }

.ab-text h1 { margin: 6px 0 16px; font-size: clamp(2.6rem, 5.2vw, 4rem); line-height: 1.1; }
.ab-text h2 { margin: 6px 0 16px; font-size: clamp(2.3rem, 4.6vw, 3.4rem); line-height: 1.1; }
.ab-text p  { max-width: 60ch; margin: 0 0 1em; color: var(--muted); font-size: clamp(1.02rem, 1.3vw, 1.14rem); line-height: 1.75; }
.ab-text p:last-child { margin-bottom: 0; }
.ab-text p.ab-quote {
    margin: 0 0 1.3em; padding-left: 18px;
    border-left: 4px solid var(--wasabi);
    font-family: var(--font-display); font-size: clamp(1.15rem, 1.7vw, 1.4rem); line-height: 1.5; color: var(--forest);
}
.ab-text p.ab-quote:last-child { margin: 1.3em 0 0; }

.ab-art { position: relative; margin: 0; align-self: start; }
@media (min-width: 901px) { .ab-art { position: sticky; top: 130px; } }
.ab-art .arch { aspect-ratio: 1 / 1; }
.ab-split.reverse .arch-note { left: auto; right: -18px; }

/* ---------- 3. CONTACT CARDS (same four cards, matched to the page width) ---------- */
.ab-page .contact-cards { max-width: var(--ab-max); margin-top: 60px; padding: 0 var(--ab-gutter); }

.ab-back { text-align: center; margin: 50px 0 10px; }

@media (max-width: 900px) {
    .ab-visit { grid-template-columns: 1fr; }
    .ab-map, .ab-map iframe { min-height: 300px; }
    .ab-split, .ab-split.reverse { grid-template-columns: 1fr; gap: 36px; padding-top: 50px; }
    .ab-art { max-width: 420px; }
    .ab-split.reverse .ab-art { order: 2; }
    .ab-split .arch-note { left: -8px; right: auto; }
    .ab-split.reverse .arch-note { left: auto; right: -8px; }
}
@media (max-width: 560px) {
    .ab-hours { grid-template-columns: 1fr; }
    .ab-visit-info { padding: 26px 22px; }
}
</style>

<div class="ab-page">

    <!-- WORKING TIME + LOCATION -->
    <section class="ab-visit" aria-label="Opening hours and location">
        <div class="ab-visit-info">
            <h2>Our Working Time</h2>
            <p class="ab-sub">We welcome guests every day of the week.</p>

            <ul class="ab-hours">
                <li>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    Open
                    <strong>Monday to Sunday</strong>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    Check-in
                    <strong>2:00 PM</strong>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    Check-out
                    <strong>12:00 NN</strong>
                </li>
            </ul>

            <h2>Location</h2>
            <p class="ab-address">3QJC+86V, Unnamed Road, Nasugbu, Batangas</p>
            <a class="btn btn-dark" target="_blank" rel="noopener"
               href="https://www.google.com/maps/search/?api=1&amp;query=3QJC%2B86V+Nasugbu%2C+Batangas">
                Open in Google Maps
            </a>
        </div>

        <div class="ab-map">
            <iframe
                title="Bella Vista location map"
                src="https://www.google.com/maps?q=3QJC%2B86V%20Nasugbu%2C%20Batangas&amp;output=embed"
                loading="lazy"
                allowfullscreen
                referrerpolicy="no-referrer-when-downgrade"></iframe>
        </div>
    </section>

    <!-- ABOUT: text left, image right -->
    <section class="ab-split">
        <div class="ab-text">
            <span class="contact-tag">Who We Are</span>
            <h1>About Bella Vista</h1>
            <p class="ab-quote">&ldquo;Halika, apo, let me tell you about a little paradise tucked away in the embrace of the mountains&hellip;&rdquo;</p>
            <p>
                Bella Vista is located at the heart of Nasugbu, Batangas, in between the mountain
                ranges of Mount Batulao and Mount Talamitam.
            </p>
            <p>
                There is a special kind of magic in a place where the breeze is gentle, the views are
                breathtaking, and time seems to slow down just a little. That is the beauty of Bella Vista
                Hotel &amp; Events Place &mdash; a charming tropical haven nestled at the scenic foothills of the mountains.
            </p>
            <p>
                Like a warm embrace from home, Bella Vista welcomes families, travelers, and friends seeking
                a peaceful escape from the busy city life. Here, mornings are greeted with fresh mountain air,
                afternoons are filled with beautiful moments, and every celebration becomes a treasured memory.
            </p>
            <p>
                More than just a place to stay, Bella Vista is a little sanctuary where nature meets elegance,
                where celebrations feel more meaningful, and where Filipino hospitality makes everyone feel
                right at home.
            </p>
            <p>
                So whether you&rsquo;re looking for a quiet weekend retreat, a memorable family gathering, or a
                special occasion worth celebrating, there&rsquo;s always a little corner of Bella Vista waiting
                to welcome you.
            </p>
        </div>

        <figure class="ab-art">
            <div class="arch" role="img" aria-label="Bella Vista Hotel"
                 style="background-image: url('Pictures/hero-bg.jpg');"></div>
            <figcaption class="arch-note">Nasugbu, Batangas</figcaption>
        </figure>
    </section>

    <!-- CONTACT CARDS -->
    <section class="contact-cards" aria-label="Contact details">

        <a class="contact-card" href="tel:+639807144321">
            <span class="cc-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.2a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
            </span>
            <span class="cc-label">Phone Number</span>
            <span class="cc-value">+639807144321</span>
        </a>

        <a class="contact-card is-dark" href="mailto:bellavistahotel@gmail.com">
            <span class="cc-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
            </span>
            <span class="cc-label">Email</span>
            <span class="cc-value">bellavistahotel@gmail.com</span>
        </a>

        <div class="contact-card">
            <span class="cc-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M14 9h3V5h-3a4 4 0 0 0-4 4v2H7v4h3v6h4v-6h3l1-4h-4V9z"/></svg>
            </span>
            <span class="cc-label">Facebook</span>
            <span class="cc-value">Bella Vista Hotel</span>
        </div>

        <div class="contact-card">
            <span class="cc-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6"/></svg>
            </span>
            <span class="cc-label">Instagram</span>
            <span class="cc-value">@bellavistahotel</span>
        </div>

    </section>

    <p class="ab-back"><a href="Homepage.php">Back to Homepage</a></p>

</div>

<!-- Footer -->
<footer>
    <p>&copy; 2026 Bella Vista Hotel.</p>
</footer>

<!-- Page scripts: gallery descriptions and chat assistant -->
<script src="JavaScriptt.js"></script>
<script src="chatbot.js"></script>
</body>
</html>