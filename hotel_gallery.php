<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Bella Vista | Hotel Gallery</title>

    <!-- Main stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <!-- Background music script -->
    <script src="music.js"></script>
</head>
<body>

<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- INTRO: big image left, title and welcome text right -->
<section class="hs-wrap hs-intro">
    <figure class="hs-intro-art">
        <img src="Pictures/hero-bg.jpg" alt="Bella Vista Hotel">
    </figure>

    <div class="hs-intro-text">
        <span class="hs-eyebrow">Hotel Gallery</span>
        <h1 class="hg-title">A Little Taste of Filipino Culture, A Whole Lot of Comfort!</h1>

        <div class="hs-intro-row hg-noinset">
            <p>
                Welcome to Bella Vista Hotel, where Filipino hospitality meets
                tropical charm! From cozy corners to scenic views, every spot has
                a story to tell. Tara, pasyal tayo! Discover the beauty, warmth,
                and relaxing atmosphere that will make you feel right at home.
            </p>
        </div>
    </div>
</section>

<!-- 01 HOTEL EXTERIOR: wide image with text underneath -->
<section class="hs-wrap">
    <img class="hs-panorama" src="Pictures/download.jpg" alt="Bella Vista Hotel exterior">

    <div class="hg-cap">
        <div>
            <span class="hs-label">01</span>
            <h2>Hotel Exterior</h2>
            <h3 class="hg-tag">First impressions? Panalo agad!</h3>
        </div>
        <p>
            Before you even check in, the tropical charm will greet you! Surrounded by
            swaying palm trees, colorful flower bushes, coral-inspired windows, and a
            beautiful stone facade, our hotel gives you that nostalgic ancestral-home
            feeling. Parang umuwi ka sa probinsya, pero with hotel comfort! And trust us,
            marami pang magandang spots inside.
        </p>
    </div>
</section>

<!-- 02 RECEPTION AREA: image left -->
<section class="hs-wrap hg-row">
    <figure class="hg-art">
        <img src="Pictures/reception%20lobby.jpg" alt="Reception area at Bella Vista">
    </figure>
    <div class="hg-text">
        <span class="hs-label">02</span>
        <h2>Reception Area</h2>
        <h3 class="hg-tag">Smile muna bago check-in!</h3>
        <p>
            Our friendly Front Desk team is always ready to welcome you with a smile and
            help with whatever you need. Featuring rustic wooden details, natural stone
            textures, and an open-air design filled with refreshing natural light, our
            reception area gives you the perfect warm welcome. Mainit ang pagtanggap,
            pero presko ang paligid!
        </p>
    </div>
</section>

<!-- 03 LOUNGE AREA: image right -->
<section class="hs-wrap hg-row reverse">
    <figure class="hg-art">
        <img src="Pictures/lounge.jpg" alt="Lounge area at Bella Vista">
    </figure>
    <div class="hg-text">
        <span class="hs-label">03</span>
        <h2>Lounge Area</h2>
        <h3 class="hg-tag">Pagod sa biyahe? Pahinga ka muna, bes!</h3>
        <p>
            Whether you've had a long trip or simply need somewhere to relax while
            waiting, our Lounge Area is the perfect place to unwind. Inspired by the
            original design of the owner's former home, every detail carries a touch of
            history and Filipino charm. Dito, hindi mo kailangang magmadali. Relax lang,
            you're home!
        </p>
    </div>
</section>

<!-- 04 BUFFET AREA: image left -->
<section class="hs-wrap hg-row">
    <figure class="hg-art">
        <img src="Pictures/buffet.jpg" alt="Buffet area at Bella Vista">
    </figure>
    <div class="hg-text">
        <span class="hs-label">04</span>
        <h2>Buffet Area</h2>
        <h3 class="hg-tag">Kain lang nang kain, diet bukas na!</h3>
        <p>
            No one leaves with an empty stomach here! Enjoy a delicious selection of
            Filipino favorites served daily from 7 AM to 9 PM. From comforting local
            flavors to satisfying meals, our buffet brings the taste of home to your
            tropical getaway. Busog ka na, happy ka pa! Calories? Vacation mode muna!
        </p>
    </div>
</section>

<!-- 05 FUNCTION AREA: image right -->
<section class="hs-wrap hg-row reverse">
    <figure class="hg-art">
        <img src="Pictures/function_area.jpg" alt="Function area at Bella Vista">
    </figure>
    <div class="hg-text">
        <span class="hs-label">05</span>
        <h2>Function Area</h2>
        <h3 class="hg-tag">Small gathering, big memories!</h3>
        <p>
            Planning a family reunion, intimate celebration, or simple get-together?
            We've got the perfect spot for you! Our open-air, kubo-inspired Function Area
            offers a cozy and exclusive space for meaningful gatherings. Perfect for
            kwentuhan, tawanan, and catching up. Basta may pagkain at pamilya, complete
            na ang celebration!
        </p>
    </div>
</section>

<!-- 06 - 08: three more areas shown as image cards -->
<!-- 06 - 08: three image cards -->
<section class="hs-band">
    <h2>And There's More to Enjoy</h2>

    <div class="hs-cards">

        <figure class="hs-card hg-card">
            <img src="Pictures/pool.jpg" alt="Swimming pool area at Bella Vista">
            <figcaption>06 &middot; Swimming Pool</figcaption>
            <h3 class="hg-tag">Lublob responsibly, relax endlessly!</h3>
            <p>
                Ready for the best part of your stay? Take a refreshing dip in our swimming
                pool while enjoying the breathtaking views of the surrounding mountain hills.
                Whether you're swimming, floating, or simply soaking up the scenery, this is
                your moment to relax. Picture-perfect ang view, kaya huwag kalimutang
                mag-picture bago magtampisaw!
            </p>
        </figure>

        <figure class="hs-card hg-card">
            <img src="Pictures/gym.jpg" alt="Gym at Bella Vista">
            <figcaption>07 &middot; Gym</figcaption>
            <h3 class="hg-tag">Workout muna bago buffet ulit!</h3>
            <p>
                Who says vacation means skipping your fitness routine? Keep moving with our
                gym equipment, designed to help you stay on track with your exercise goals.
                Enjoy a comfortable and refreshing environment while working on your fitness.
                No excuses, may buffet naman pagkatapos!
            </p>
        </figure>

        <figure class="hs-card hg-card">
            <img src="Pictures/parking_area.jpg" alt="Parking area at Bella Vista">
            <figcaption>08 &middot; Parking Area</figcaption>
            <h3 class="hg-tag">May sasakyan? Don't worry, may puwesto 'yan!</h3>
            <p>
                Travel with peace of mind knowing that our hotel provides a designated
                parking area surrounded by lush trees and greenery. Designed with your
                convenience and security in mind, you can park your vehicle and focus on
                enjoying your stay. Safe ang sasakyan, kaya enjoy ka na lang!
            </p>
        </figure>

    </div>

    <p class="hs-back"><a href="Homepage.php">Back to Homepage</a></p>
</section>

<!-- Footer -->
<footer>
    <p>&copy; 2026 Bella Vista Hotel. All Rights Reserved.</p>
</footer>

<!-- Page scripts: gallery descriptions and chat assistant -->
<script src="JavaScriptt.js"></script>
<script src="chatbot.js"></script>
</body>
</html>