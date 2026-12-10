<?php
// Step 1 of booking: choose dates, guests and rooms. Start the session and load the database, settings and helpers.
session_start();

require __DIR__ . '/database.php';
require __DIR__ . '/booking_config.php';
require __DIR__ . '/booking_lib.php';

// Load rooms from the database (one row per room type)
// Load rooms from the database
$rooms = [];
$result = $conn->query("SELECT room_id, room_name, room_type, description, price, max_capacity AS capacity FROM rooms ORDER BY room_id");

if ($result === false) {
    die("Could not load rooms: " . htmlspecialchars($conn->error) .
        "<br>Your database is out of date. Drop it and re-import modern_kubo_db.sql.");
}

while ($row = $result->fetch_assoc()) {
    $rooms[] = $row;
}

// Units the admin put under maintenance
// Units the admin put under maintenance
$maintNow = maintenance_units($conn);

// "Book Now" on the Rooms page sends ?room_id=N: jump to that room and open its booking popup
// "Book Now" on the Rooms page sends ?room_id=N: jump to that room and open its booking popup
$focusRoom = 0;
$wantRoom  = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT);
if ($wantRoom) {
    foreach ($rooms as $r) {
        if ((int) $r['room_id'] === $wantRoom) {
            $focusRoom = $wantRoom;
            break;
        }
    }
}

// Data handed to booking.js (prices are re-calculated on the server when booking)
// Data handed to booking.js (prices are re-calculated on the server when booking)
$jsConfig = [
    'currency'  => '₱',
    'taxRate'   => TAX_RATE,
    'breakfast' => BREAKFAST_PER_GUEST,
    'meals'     => MEAL_PER_GUEST,
    'extraPerNight' => EXTRA_FEE_PER_NIGHT,
    /* NEW (booking banner): cancellation policy shown as a reminder in the banner */
    'cancelDays' => CANCEL_MIN_DAYS,
    'refundText' => REFUND_TEXT,
    'initialInfants' => (isset($_GET['edit']) && !empty($_SESSION['pending_booking']['infants'])) ? (int) $_SESSION['pending_booking']['infants'] : 0,
    'initialPets'    => (isset($_GET['edit']) && !empty($_SESSION['pending_booking']['pets'])) ? (int) $_SESSION['pending_booking']['pets'] : 0,
    'rates'     => RATE_PLANS,
    'initial'   => (isset($_GET['edit']) && !empty($_SESSION['pending_booking'])) ? $_SESSION['pending_booking'] : null,
    'focusRoom' => $focusRoom,
    // One entry per room: name, price, guest limits, units left and the extra guest fee rule
    'rooms'     => array_map(function ($r) use ($maintNow) {
        return [
            'id'       => (int) $r['room_id'],
            'name'     => $r['room_name'],
            'price'    => (float) $r['price'],
            'capacity' => max_guests($r),            // most guests allowed, extra guests included
            'offer'    => (int) $r['capacity'],     // what the room offers (Family = 5)
            'units'    => bookable_units((int) $r['room_id'], $maintNow),   // minus units under maintenance
            'extraAfter' => extra_rule($r)['after'] ?? 0,
            'extraFee'   => extra_rule($r)['fee'] ?? 0,
        ];
    }, $rooms),
];

// Shows an amount with the peso sign and 2 decimals
function money($n) {
    return '₱' . number_format($n, 2);
}
?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hotel Booking | Modern Kubo</title>
    <!-- Main stylesheet, background music script and booking stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <script src="music.js"></script>
    <link rel="stylesheet" href="booking.css?v=<?php echo filemtime(__DIR__ . '/booking.css'); ?>">
</head>
<body>

<!-- Navigation bar -->
<?php include __DIR__ . '/navbar.php'; ?>

<!-- ============ DATE BAR ============ -->
<!-- CHANGED (booking banner): the date bar is now a banner that stays at the top while you scroll.
     It holds the dates, the GUESTS dropdown (Adults, Children, Infants, Pets; it replaces the old GUEST NUMBER box)
     and the cancellation reminder. Styles: .bk-datebar / .bk-banner in booking.css. -->
<section class="bk-datebar">
    <div class="bk-banner" id="bkBanner">
        <div class="bk-banner-row">
            <div class="bk-dates">
                <svg class="bk-ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                <label class="bk-date">
                    <!-- NEW: <em id="ciDay"> shows the day name -->
                    <span>Check-in <em class="bk-dow" id="ciDay"></em></span>
                    <input type="date" name="check_in" id="check_in" form="bookingForm" required>
                </label>
                <span class="bk-arrow" aria-hidden="true">&rarr;</span>
                <label class="bk-date">
                    <!-- NEW: <em id="coDay"> shows the day name -->
                    <span>Check-out <em class="bk-dow" id="coDay"></em></span>
                    <input type="date" name="check_out" id="check_out" form="bookingForm" required>
                </label>
            </div>
            <span class="bk-chip" id="bkNightsChip">1 Night</span>

            <!-- NEW (booking banner): GUESTS button + dropdown. ids used by booking.js: guestsBtn, guestsLabel, guestsPanel,
                 partyAdults, partyChildren, partyInfants, partyPets (buttons use data-pstep) -->
            <div class="bk-guests" id="guestNumberBox">
                <button type="button" class="bk-guests-btn" id="guestsBtn" aria-haspopup="true" aria-expanded="false" aria-controls="guestsPanel">
                    <svg class="bk-ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.4"/><path d="M16 14.2c3 .1 5 2.2 5 5.3"/></svg>
                    <span class="bk-guests-text"><small>Guests</small><strong id="guestsLabel">Add guests</strong></span>
                    <svg class="bk-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </button>
                <div class="bk-guests-panel" id="guestsPanel" hidden>
                    <div class="bk-gp-row">
                        <div><strong>Adults</strong><small>Ages 13 or above</small></div>
                        <div class="bk-stepper">
                            <button type="button" data-pstep="adults" data-dir="-1" aria-label="Fewer adults">&minus;</button>
                            <input type="text" id="partyAdults" value="0" inputmode="numeric" pattern="[0-9]*" maxlength="2" autocomplete="off" aria-label="Number of adults">
                            <button type="button" data-pstep="adults" data-dir="1" aria-label="More adults">+</button>
                        </div>
                    </div>
                    <div class="bk-gp-row">
                        <div><strong>Children</strong><small>Ages 2 &ndash; 12</small></div>
                        <div class="bk-stepper">
                            <button type="button" data-pstep="children" data-dir="-1" aria-label="Fewer children">&minus;</button>
                            <input type="text" id="partyChildren" value="0" inputmode="numeric" pattern="[0-9]*" maxlength="2" autocomplete="off" aria-label="Number of children">
                            <button type="button" data-pstep="children" data-dir="1" aria-label="More children">+</button>
                        </div>
                    </div>
                    <div class="bk-gp-row">
                        <div><strong>Infants</strong><small>Under 2</small></div>
                        <div class="bk-stepper">
                            <button type="button" data-pstep="infants" data-dir="-1" aria-label="Fewer infants">&minus;</button>
                            <input type="text" id="partyInfants" value="0" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="off" aria-label="Number of infants">
                            <button type="button" data-pstep="infants" data-dir="1" aria-label="More infants">+</button>
                        </div>
                    </div>
                    <div class="bk-gp-row">
                        <div><strong>Pets</strong><small>Tell us if you are bringing a pet</small></div>
                        <div class="bk-stepper">
                            <button type="button" data-pstep="pets" data-dir="-1" aria-label="Fewer pets">&minus;</button>
                            <input type="text" id="partyPets" value="0" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="off" aria-label="Number of pets">
                            <button type="button" data-pstep="pets" data-dir="1" aria-label="More pets">+</button>
                        </div>
                    </div>
                    <p class="bk-gp-note">Infants and pets do not count toward the room's guest limit or the extra guest fee.</p>
                    <button type="button" class="btn bk-gp-done" id="guestsDone">Done</button>
                </div>
            </div>
        </div>

        <!-- NEW (booking banner): message when something is wrong with the guests (replaces the reminder for a moment) -->
        <p class="bk-banner-msg" id="partyNote" role="status" hidden></p>
        <!-- NEW (booking banner): cancellation reminder with the last day the guest can cancel -->
        <p class="bk-banner-note" id="cancelNote"></p>
    </div>

    <!-- NEW (banner hides on scroll): the small pill that replaces the banner after you scroll down. Click it to show the banner again. -->
    <button type="button" class="bk-mini" id="bkMini" aria-label="Show dates and guests">
        <svg class="bk-ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
        <span id="bkMiniText">Dates and guests</span>
        <svg class="bk-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </button>
</section>

<!-- ============ STEPS ============ -->
<!-- Booking steps indicator (step 1 is active) -->
<ol class="bk-steps" aria-label="Booking steps">
    <li class="is-active" id="stepRoom"><b>1</b> Choose your room</li>
    <li id="stepGuest"><b>2</b> Guest information</li>
</ol>

<!-- Main area: rooms on the left, reservation summary on the right -->
<main class="bk-wrap">

    <!-- ============ LEFT: ROOMS ============ -->
    <div class="bk-main">

        <!-- Loop: one card for every room -->
        <?php foreach ($rooms as $room):
            $type  = strtolower($room['room_type'] ?? '');
            // Find the room's picture from its type (standard / family / hall)
            $image = 'Pictures/' . ($type === 'event hall' ? 'hall' : $type) . '.jpg';
            $hasImage = file_exists(__DIR__ . '/' . $image);
            $rid = (int) $room['room_id'];
            // Guests included in the room price (Standard = 3); more guests are allowed but pay the extra person fee
            // guests included in the room price (Standard = 3); more guests are allowed but pay the extra person fee
            $rule = extra_rule($room);
            $cap  = $rule ? (int) $rule['after'] : (int) $room['capacity'];
        ?>
        <!-- Room card: picture, name, icons, description and terms -->
        <article class="bk-room" data-room="<?php echo $rid; ?>">
            <div class="bk-room-top">
                <div class="bk-room-img">
                    <?php if ($hasImage): ?>
                        <img src="<?php echo htmlspecialchars($image); ?>" alt="<?php echo htmlspecialchars($room['room_name']); ?>">
                    <?php else: ?>
                        <svg class="bk-bed" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 18V7M3 14h18v4M21 14v-2a3 3 0 0 0-3-3h-7v5M7 11.5a1.5 1.5 0 1 0 0-.01"/></svg>
                    <?php endif; ?>
                </div>

                <div class="bk-room-info">
                    <h2><?php echo htmlspecialchars($room['room_name']); ?></h2>
                    <span class="bk-left" data-left-for="<?php echo $rid; ?>" hidden></span>

                    <div class="bk-icons">
                        <span class="bk-icon" title="<?php echo $cap; ?> guests included">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.3"/><path d="M17 14c2.4 0 4 1.8 4 4.5"/></svg>
                            <?php echo $cap; ?>
                        </span>
                        <span class="bk-icon" title="Free Wi-Fi">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 9a14 14 0 0 1 19 0M6 12.5a9 9 0 0 1 12 0M9.3 16a4.4 4.4 0 0 1 5.4 0"/><circle cx="12" cy="19" r=".8"/></svg>
                        </span>
                    </div>

                    <p class="bk-desc"><?php echo htmlspecialchars($room['description'] ?? ''); ?></p>

                    <div class="bk-terms">
                        <strong>Booking Terms and Conditions:</strong>
                        <div class="bk-terms-more" hidden><?php echo htmlspecialchars(BOOKING_TERMS); ?></div>
                    </div>
                    <button type="button" class="bk-link" data-toggle-terms aria-expanded="false">View details</button>
                </div>
            </div>

            <!-- Rate plans (Room only / with food) with an "Add" button for each -->
            <div class="bk-offers">
                <?php foreach (plans_for_room($rid) as $rateKey => $rateName):
                    $meal = meal_per_guest($rateKey);
                    $from = $room['price'] + $meal;
                ?>
                <div class="bk-offer">
                    <div class="bk-offer-name">
                        <?php echo htmlspecialchars($rateName); ?>
                        <?php if ($meal > 0): ?>
                            <small><?php echo money($meal); ?> per <?php echo $rateKey === 'buffet' ? 'head' : 'guest, per night'; ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="bk-offer-price">
                        <small>Price from</small>
                        <strong><?php echo number_format($from, 2); ?></strong>
                        <small>per night</small>
                    </div>
                    <button type="button" class="bk-add" data-room="<?php echo $rid; ?>" data-rate="<?php echo $rateKey; ?>">Add</button>
                </div>
                <?php endforeach; ?>
            </div>

            <button type="button" class="bk-hide-offers" data-toggle-offers aria-expanded="true">
                <span>Hide offers</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg>
            </button>
        </article>
        <?php endforeach; ?>

        <?php if (!$rooms): ?>
            <p class="error">No rooms are available right now. Please check back later.</p>
        <?php endif; ?>

        <!-- Hidden form: sends the chosen rooms to guest_info.php when "Book Now" is pressed -->
        <!-- Book Now sends the chosen rooms + dates to the guest information page -->
        <form action="guest_info.php" method="POST" id="bookingForm">
            <input type="hidden" name="cart" id="cartField" value="">
            <!-- NEW (booking banner): infants and pets from the GUESTS dropdown -->
            <input type="hidden" name="infants" id="infantsField" value="0">
            <input type="hidden" name="pets" id="petsField" value="0">
        </form>
    </div>

    <!-- RIGHT: reservation summary (filled in by booking.js) -->
    <!-- ============ RIGHT: RESERVATION SUMMARY ============ -->
    <!-- CHANGED (guest number box): the right column is now .bk-side = the Reservation Summary (sticky, under the banner) -->
    <div class="bk-side">
        <!-- REMOVED (booking banner): the GUEST NUMBER box was here. Guests are now chosen in the banner at the top. -->

    <aside class="bk-summary" id="summary" aria-live="polite">
        <div class="bk-sum-head">
            <h2>Reservation Summary</h2>
            <div class="bk-sum-dates"><span id="sumIn">-</span> <span aria-hidden="true">&rarr;</span> <span id="sumOut">-</span></div>
            <span class="bk-chip" id="sumNights">1 Night</span>
        </div>

        <!-- Summary body: empty message, chosen rooms, totals and the Book Now button -->
        <div class="bk-sum-body">
            <div class="bk-empty" id="sumEmpty">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 18V7M3 14h18v4M21 14v-2a3 3 0 0 0-3-3h-7v5M7 11.5a1.5 1.5 0 1 0 0-.01"/></svg>
                <p>No Accommodations Added</p>
            </div>

            <div id="sumLines"></div>

            <dl class="bk-totals" id="sumTotals" hidden>
                <div><dt>Subtotal</dt><dd id="sumSub">0.00</dd></div>
                <div><dt>Taxes and fees (<?php echo tax_rate_label(); ?>)</dt><dd id="sumTax">0.00</dd></div>
                <div class="bk-grand"><dt>Total</dt><dd id="sumTotal">0.00</dd></div>
                <div class="bk-deposit"><dt>Deposit</dt><dd id="sumDeposit">0.00</dd></div>
            </dl>

            <button type="submit" form="bookingForm" class="btn bk-book" id="bookNow" disabled>Book Now</button>
            <p class="bk-secure">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
                Your details are only used for this reservation.
            </p>
        </div>
    </aside>
    </div>
    <!-- END CHANGED (guest number box) -->
</main>

<!-- Mobile bar: jump to summary -->
<!-- Mobile bar: jump to summary -->
<div class="bk-mobilebar" id="mobileBar" hidden>
    <div><small id="mbCount">0 rooms</small><strong id="mbTotal">₱0.00</strong></div>
    <button type="button" class="btn btn-primary" id="mbGo">View summary</button>
</div>

<!-- Popup for adding or editing a room (quantity, adults, children, extra guests) -->
<!-- ============ ADD / EDIT POPOVER ============ -->
<div class="bk-backdrop" id="bkBackdrop" hidden></div>
<div class="bk-pop" id="bkPop" role="dialog" aria-modal="true" aria-labelledby="popTitle" hidden>
    <h3 id="popTitle" class="bk-pop-title">Room options</h3>

    <div class="bk-pop-box">
        <div class="bk-pop-row">
            <span>Room Quantity</span>
            <div class="bk-stepper">
                <button type="button" data-step="qty" data-dir="-1" aria-label="Decrease room quantity">&minus;</button>
                <input type="text" id="popQty" value="1" inputmode="numeric" pattern="[0-9]*" maxlength="3" autocomplete="off" aria-label="Room quantity">
                <button type="button" data-step="qty" data-dir="1" aria-label="Increase room quantity">+</button>
            </div>
        </div>
        <p class="bk-pop-max" id="popQtyMax">Max: 2</p>
    </div>

    <div class="bk-pop-box">
        <div class="bk-pop-row">
            <span>Adults</span>
            <div class="bk-stepper">
                <button type="button" data-step="adults" data-dir="-1" aria-label="Fewer adults">&minus;</button>
                <input type="text" id="popAdults" value="0" inputmode="numeric" pattern="[0-9]*" maxlength="3" autocomplete="off" aria-label="Number of adults">
                <button type="button" data-step="adults" data-dir="1" aria-label="More adults">+</button>
            </div>
        </div>
        <div class="bk-pop-row">
            <span>Children</span>
            <div class="bk-stepper">
                <button type="button" data-step="children" data-dir="-1" aria-label="Fewer children">&minus;</button>
                <input type="text" id="popChildren" value="0" inputmode="numeric" pattern="[0-9]*" maxlength="3" autocomplete="off" aria-label="Number of children">
                <button type="button" data-step="children" data-dir="1" aria-label="More children">+</button>
            </div>
        </div>
        <p class="bk-pop-max" id="popGuestMax">Max: 3 per room</p>
    </div>

    <!-- Extra guests: shown after the room's own guests are full; tap to add an extra Adult or Child -->
    <!-- Asked when the room is full: tap to reveal the extra guest box -->
    <div class="bk-pop-box bk-extra-ask" id="popExtraAsk" hidden>
        <p class="bk-extra-ask-q">Need to add another person?</p>
        <p class="bk-extra-ask-sub" id="popExtraAskSub"></p>
        <button type="button" class="bk-addguest bk-addguest-wide" id="popExtraAskBtn">Yes, add an extra guest</button>
    </div>

    <div class="bk-pop-box bk-guestbox" id="popGuestBox" hidden>
        <div class="bk-pop-row">
            <span>Extra guests in this room <small id="popGuestCount" class="bk-xg-count"></small></span>
            <button type="button" class="bk-guesthide" id="popGuestHide" aria-expanded="true" aria-controls="popGuestBody">Hide &#9650;</button>
        </div>

        <div id="popGuestBody">
            <button type="button" class="bk-addguest bk-addguest-wide" id="popAddToggle" aria-expanded="false" aria-controls="popAddMenu">+ Add extra guest</button>
            <div class="bk-addmenu" id="popAddMenu" hidden>
                <span class="bk-addmenu-q">Who is the extra guest?</span>
                <button type="button" data-addguest="adult">+ Adult</button>
                <button type="button" data-addguest="child">+ Child</button>
            </div>
            <p class="bk-addmenu-full" id="popAddFull" hidden></p>
            <ul class="bk-guestlist" id="popGuestList" aria-live="polite"></ul>
        </div>
    </div>

    <p class="bk-pop-price" id="popPrice"></p>
    <p class="bk-pop-warn" id="popWarn" hidden></p>

    <div class="bk-pop-actions">
        <button type="button" class="btn btn-outline" id="popCancel">Cancel</button>
        <button type="button" class="btn" id="popConfirm">Confirm</button>
    </div>
</div>

<!-- Popup asking about the extra guest fee -->
<!-- NEW (guest number box): Yes / No question shown when the guest number is more than the room's price covers (extra person fee) -->
<div class="bk-pop bk-ask" id="bkAsk" role="alertdialog" aria-modal="true" aria-labelledby="askTitle" hidden>
    <h3 id="askTitle" class="bk-pop-title">Extra guest fee</h3>
    <p class="bk-ask-text" id="askText"></p>
    <p class="bk-pop-extra is-on" id="askFee"></p>
    <p class="bk-ask-q" id="askQ"></p>
    <div class="bk-pop-actions">
        <button type="button" class="btn btn-outline" id="askNo">No</button>
        <button type="button" class="btn" id="askYes">Yes</button>
    </div>
</div>
<!-- END NEW (guest number box) -->

<!-- Footer -->
<footer>
    <p>&copy; 2026 Modern Kubo Hotel.</p>
</footer>

<!-- Pass the settings to booking.js, then load the page scripts -->
<script>window.BOOKING_CFG = <?php echo json_encode($jsConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="JavaScriptt.js"></script>
<script src="booking.js?v=<?php echo filemtime(__DIR__ . '/booking.js'); ?>"></script>
<script src="chatbot.js"></script>
</body>
</html>