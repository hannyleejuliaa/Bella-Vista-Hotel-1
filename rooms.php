<?php
// Rooms page. Details shared by every Standard room (capacity, picture, price, text, features, amenities)
// Shared details for each room type
$standard = [
    'capacity'    => 'Up to 3 pax (4 max)',
    'image'       => 'Pictures/standard.jpg',
    'price'       => 3500,
    'description' => 'Your cozy tropical escape. Perfect for couples, friends, or small groups, the Standard Room offers a comfortable and intimate retreat surrounded by a relaxing atmosphere. Enjoy a restful stay with convenient amenities, a private balcony, and a kitchen area for a home-away-from-home experience.',
    'features'    => ['2 Double Beds', 'Private Toilet and Bath', 'Closet', 'Kitchen Area', 'Private Balcony'],
    'amenities'   => ['Smart TV', 'Wi-Fi Internet Access', 'Refrigerator', 'Laundry Facilities', 'Iron', 'Safety Deposit Box', 'Microwave', 'Kitchen Sink'],
];
// Details shared by every Family room
$family = [
    'capacity'    => '4-5 pax',
    'image'       => 'Pictures/family.jpg',
    'price'       => 6000,
    'description' => 'Make tropical memories together. Designed for families and larger groups, the Family Room provides a spacious and welcoming environment for bonding, relaxation, and quality time. With comfortable sleeping arrangements, a private balcony, and convenient kitchen facilities, it is the perfect place to unwind and enjoy your getaway together.',
    'features'    => ['2 Queen Beds', 'Private Toilet and Bath', 'Closet Area', 'Kitchen Area', 'Private Balcony'],
    'amenities'   => ['Smart TV', 'Wi-Fi Internet Access', 'Refrigerator', 'Laundry Facilities', 'Iron', 'Safety Deposit Box', 'Microwave', 'Kitchen Sink'],
];
// Details for the Event Hall
$hall = [
    'capacity'    => 'Up to 30 pax (40 max)',
    'image'       => 'Pictures/hall.jpg',
    'price'       => 15000,
    'note'        => 'Includes an additional &#8369;500 fee per extra person for guests exceeding 30 pax, up to a maximum limit of 40 pax.',
    'description' => 'Celebrate, connect, and create unforgettable moments. Our open-air Event Hall offers a refreshing tropical setting for family gatherings, intimate celebrations, recreational activities, and special occasions. Designed with natural ventilation and spacious surroundings, it provides a relaxing atmosphere where guests can enjoy meaningful moments together. Accommodating up to 30 guests comfortably, with a maximum capacity of 40, it is an ideal venue for memorable gatherings.',
    'features'    => ['Powder Room', 'Kitchen Room', 'Al Fresco Dining Area', 'Elevated Platform / Stage'],
    'amenities'   => ['Large Projector Screen', 'Wi-Fi Internet Access', 'Refrigerator', 'Kitchen Sink', 'Kitchen Burner', 'Microwave'],
];

// List of all rooms (each id matches room_id in the database)
// 'id' matches room_id in the database
$rooms = [
    ['id' => 1, 'name' => 'Standard Room(A)'] + $standard,
    ['id' => 2, 'name' => 'Standard Room(B)'] + $standard,
    ['id' => 3, 'name' => 'Standard Room(C)'] + $standard,
    ['id' => 4, 'name' => 'Family Room(A)']   + $family,
    ['id' => 5, 'name' => 'Family Room(B)']   + $family,
    ['id' => 6, 'name' => 'Family Room(C)']   + $family,
    ['id' => 7, 'name' => 'Event Hall']       + $hall,
];
?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rooms | Bella Vista</title>
    <!-- Main stylesheet and rooms stylesheet (version number forces the browser to reload it when changed) -->
    <link rel="stylesheet" href="Design.css">
    <link rel="stylesheet" href="room.css?v=<?= @filemtime(__DIR__ . '/room.css') ?>">
    <script src="music.js"></script>
</head>
<body>

<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<section class="section">
    <h1>Our Rooms</h1>
    <p>Choose the perfect room for your stay.</p>

    <!-- Container for all room cards -->
    <div class="gallery-container">
        <!-- Loop: one card for every room in the list -->
        <?php foreach ($rooms as $room): ?>
        <div class="gallery-item room-card">

            <!-- LEFT side: name, capacity, price, description, features, amenities -->
            <!-- LEFT: details, features and amenities -->
            <div class="room-body">
                <h1><?= htmlspecialchars($room['name']) ?></h1>
                <span class="room-capacity"><?= htmlspecialchars($room['capacity']) ?></span>
                <p class="room-price">&#8369;<?= number_format($room['price']) ?> / night</p>
                <!-- Extra note (only for rooms that have one, e.g. Event Hall fee) -->
                <?php if (!empty($room['note'])): ?>
                    <p class="room-note"><?= $room['note'] ?></p>
                <?php endif; ?>

                <p class="room-desc"><?= htmlspecialchars($room['description']) ?></p>

                <!-- Features and amenities lists -->
                <div class="room-lists">
                    <div>
                        <h4>Features</h4>
                        <ul>
                            <?php foreach ($room['features'] as $feature): ?>
                                <li><?= htmlspecialchars($feature) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div>
                        <h4>Amenities</h4>
                        <ul>
                            <?php foreach ($room['amenities'] as $amenity): ?>
                                <li><?= htmlspecialchars($amenity) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <!-- Button that opens the booking page for this room -->
                <a href="booking.php?room_id=<?= (int)$room['id'] ?>" class="btn">Book Now</a>
            </div>

            <!-- RIGHT side: room photo -->
            <!-- RIGHT: photo -->
            <img src="<?= htmlspecialchars($room['image']) ?>" alt="<?= htmlspecialchars($room['name']) ?>">

        </div>
        <?php endforeach; ?>
    </div>
</section>

<footer>
    <p>&copy; 2026 Modern Kubo Hotel.</p>
</footer>

<!-- Page scripts and chat assistant -->
<script src="JavaScriptt.js"></script>
<script src="chatbot.js"></script>
</body>
</html>