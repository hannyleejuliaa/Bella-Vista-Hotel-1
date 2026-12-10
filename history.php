<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Bella Vista | History</title>

    <!-- Main stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <!-- Background music script -->
    <script src="music.js"></script>
</head>
<body>

<!-- Top banner and navigation bar shared by all pages -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- CHAPTER 1: big image left, title and first paragraph right -->
<section class="hs-wrap hs-intro">
    <figure class="hs-intro-art">
        <img src="Pictures/nature.jpg" alt="Bella Vista Hotel">
    </figure>

    <div class="hs-intro-text">
        <span class="hs-eyebrow">Our History</span>
        <h1>The Story of Bella Vista</h1>

        <div class="hs-intro-row">
            <p>
                Bella Vista was established with the goal of
                providing guests with a peaceful, comfortable,
                and memorable place to stay.
            </p>
            <img class="hs-inset" src="Pictures/lounge.jpg" alt="Lounge area at Bella Vista">
        </div>
    </div>
</section>

<!-- WIDE IMAGE -->
<section class="hs-wrap">
    <img class="hs-panorama" src="Pictures/download.jpg" alt="Bella Vista Hotel exterior">
</section>

<!-- CHAPTER 2 | tall image | CHAPTER 3 -->
<section class="hs-wrap hs-story">

    <div class="hs-block">
        <span class="hs-label">Chapter 2</span>
        <h2>Our Roots</h2>
        <p>
            Inspired by the beauty of Filipino culture and
            hospitality, Bella Vista combines traditional
            values with modern hotel facilities.
        </p>
    </div>

    <img class="hs-tall" src="Pictures/reception%20lobby.jpg" alt="Reception area at Bella Vista">

    <div class="hs-block">
        <span class="hs-label">Chapter 3</span>
        <h2>Our Promise</h2>
        <p>
            Through our commitment to quality service,
            comfort, and customer satisfaction, we aim to
            create a welcoming environment where every
            guest feels at home.
        </p>
        <img class="hs-small" src="Pictures/buffet.jpg" alt="Buffet area at Bella Vista">
    </div>

</section>

<!-- BAND: three image cards -->
<section class="hs-band">
    <h2>Peaceful. Comfortable. Memorable.</h2>

    <div class="hs-cards">
        <figure class="hs-card">
            <img src="Pictures/pool.jpg" alt="Swimming pool area">
            <figcaption>Peaceful</figcaption>
        </figure>
        <figure class="hs-card">
            <img src="Pictures/standard.jpg" alt="Bella Vista room">
            <figcaption>Comfortable</figcaption>
        </figure>
        <figure class="hs-card">
            <img src="Pictures/function_area.jpg" alt="Function area">
            <figcaption>Memorable</figcaption>
        </figure>
    </div>

    <p class="hs-back"><a href="Homepage.php">Back to Homepage</a></p>
</section>

<footer>
    <p>&copy; 2026 Bella Vista Hotel. All Rights Reserved.</p>
</footer>

<script src="chatbot.js"></script>
</body>
</html>