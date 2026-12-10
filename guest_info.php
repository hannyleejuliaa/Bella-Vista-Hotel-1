<?php
// Step 2 of booking: guest information. Start the session and load the database and booking helpers.
session_start();

require __DIR__ . '/database.php';
require __DIR__ . '/booking_lib.php';

// Shows a number with 2 decimals
function money($n)
{
    return number_format($n, 2);
}

// Selection comes from the booking page (POST). It is kept in the session so the page still works after a refresh or when coming back from "Change rooms".
// Selection comes from the booking page (POST). It is kept in the session so
// the page still works after a refresh or when coming back from "Change rooms".
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart'])) {

    $cart = json_decode($_POST['cart'], true);

    // Save the chosen rooms, dates, infants and pets in the session
    $_SESSION['pending_booking'] = [
        'cart'      => $cart,
        'check_in'  => $_POST['check_in'] ?? '',
        'check_out' => $_POST['check_out'] ?? '',
        // NEW (booking banner): infants and pets chosen in the GUESTS dropdown (kept in the session only)
        'infants'   => max(0, min(9, (int) ($_POST['infants'] ?? 0))),
        'pets'      => max(0, min(9, (int) ($_POST['pets'] ?? 0))),
    ];

    // Post/Redirect/Get so refreshing does not re-submit the form
    // Post/Redirect/Get so refreshing does not re-submit the form
    header("Location: guest_info.php");
    exit;
}

// Read the saved selection; if there is none, go back to step 1
$pending = $_SESSION['pending_booking'] ?? null;

if (!$pending) {
    header("Location: booking.php");
    exit;
}

$checkIn  = (string) $pending['check_in'];
$checkOut = (string) $pending['check_out'];

// Check the dates and count the nights; invalid dates send the guest back to step 1
$nights = stay_nights($checkIn, $checkOut);

if ($nights < 1) {
    header("Location: booking.php?edit=1");
    exit;
}

// Re-check the chosen rooms and work out the price on the server
$rooms = load_rooms($conn);
$priced = price_cart($pending['cart'], $rooms, $nights);

if ($priced['error']) {
    header("Location: booking.php?edit=1");
    exit;
}

// Someone else may have taken the last unit since the rooms were chosen
// Someone else may have taken the last unit since the rooms were chosen
$leftNow = rooms_left($conn, $checkIn, $checkOut, $rooms);
$askedQty = [];
foreach ($priced['cart'] as $c) {
    $askedQty[$c['room_id']] = ($askedQty[$c['room_id']] ?? 0) + $c['qty'];
}
foreach ($askedQty as $rid => $q) {
    if ($q > ($leftNow[$rid] ?? 0)) {
        header("Location: booking.php?edit=1");
        exit;
    }
}

// Save the cleaned-up cart
$_SESSION['pending_booking']['cart'] = $priced['cart'];

// What will be paid by QR on the next step
// What will be paid by QR on the next step
$pay = due_now((float) $priced['subtotal'], (float) $priced['taxes'], $priced['cart']);

// Dates shown with the short day name, e.g. "Tue, Nov 24, 2026"
// CHANGED: 'D, ' adds the short day name, e.g. "Tue, Nov 24, 2026"
$prettyIn  = date('D, M j, Y', strtotime($checkIn));
$prettyOut = date('D, M j, Y', strtotime($checkOut));

// Logged-in guests: fill in their name and email from their account (first word = first name, last word = surname, the rest = middle name)
// Logged-in guests: fill in their name and email from their account.
// (The account stores one full name: first word = first name, last word =
// surname, anything in between = middle name.)
$prefillFirst = '';
$prefillMiddle = '';
$prefillSurname = '';
$prefillEmail = '';
if (!empty($_SESSION['user_id'])) {
    $uStmt = $conn->prepare("SELECT fullname, email FROM users WHERE user_id = ?");
    $uid = (int) $_SESSION['user_id'];
    $uStmt->bind_param("i", $uid);
    $uStmt->execute();
    $acct = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    if ($acct) {
        $parts = preg_split('/\s+/', trim((string) $acct['fullname']));
        if (count($parts) > 1) {
            $prefillSurname = array_pop($parts);
        }
        $prefillFirst = array_shift($parts) ?? '';
        $prefillMiddle = implode(' ', $parts);
        $prefillEmail = (string) $acct['email'];
    }
}
?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guest Information | Modern Kubo</title>
    <!-- Main stylesheet, background music script and booking stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <script src="music.js"></script>
    <link rel="stylesheet" href="booking.css?v=<?php echo filemtime(__DIR__ . '/booking.css'); ?>">
</head>
<body>

<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- Booking steps indicator (step 2 is active) -->
<!-- ============ STEPS ============ -->
<ol class="bk-steps" aria-label="Booking steps">
    <li class="is-done" id="stepRoom"><b>1</b> Choose your room</li>
    <li class="is-active" id="stepGuest"><b>2</b> Guest information</li>
    <li id="stepPay"><b>3</b> Payment</li>
</ol>

<main class="bk-wrap bk-wrap-guest">

    <!-- LEFT: guest information form (sends to booking_process.php) -->
    <!-- ============ LEFT: GUEST INFORMATION ============ -->
    <div class="bk-main">
        <form action="booking_process.php" method="POST" id="bookingForm" novalidate>
            <!-- Hidden fields carry the chosen rooms and dates to the next step -->
            <input type="hidden" name="cart" value="<?php echo htmlspecialchars(json_encode($priced['cart']), ENT_QUOTES); ?>">
            <input type="hidden" name="check_in" value="<?php echo htmlspecialchars($checkIn); ?>">
            <input type="hidden" name="check_out" value="<?php echo htmlspecialchars($checkOut); ?>">

            <section class="bk-guest" aria-labelledby="guestTitle">
                <div class="bk-guest-head">
                    <h2 id="guestTitle">Guest Information</h2>
                    <p class="bk-lead">Complete the information below to reserve your stay.</p>
                </div>

                <!-- Name boxes: first, middle (optional) and surname -->
                <div class="bk-namerow">
                    <div>
                        <label for="first_name">First Name</label>
                        <input type="text" name="first_name" id="first_name" value="<?php echo htmlspecialchars($prefillFirst); ?>" placeholder="Juan" autocomplete="given-name" autofocus>
                        <small class="bk-err" id="first_nameErr" role="alert" hidden></small>
                    </div>
                    <div>
                        <label for="middle_name">Middle Name <span class="bk-optional">(optional)</span></label>
                        <input type="text" name="middle_name" id="middle_name" value="<?php echo htmlspecialchars($prefillMiddle); ?>" placeholder="Santos" autocomplete="additional-name">
                        <small class="bk-err" id="middle_nameErr" role="alert" hidden></small>
                    </div>
                    <div>
                        <label for="surname">Surname</label>
                        <input type="text" name="surname" id="surname" value="<?php echo htmlspecialchars($prefillSurname); ?>" placeholder="Dela Cruz" autocomplete="family-name">
                        <small class="bk-err" id="surnameErr" role="alert" hidden></small>
                    </div>
                </div>
                <small class="bk-hint">Example: Juan (first name) Santos (middle name, optional) Dela Cruz (surname)</small>

                <!-- Email and contact number -->
                <label for="email">Email Address</label>
                <input type="email" name="email" id="email" value="<?php echo htmlspecialchars($prefillEmail); ?>" placeholder="juan@example.com" autocomplete="email">
                <small class="bk-err" id="emailErr" role="alert" hidden></small>

                <label for="contact">Contact Number</label>
                <input type="tel" name="contact" id="contact" value="+63" maxlength="13" inputmode="numeric" placeholder="+639123456789" autocomplete="tel">
                <small class="bk-err" id="contactErr" role="alert" hidden></small>

                <!-- Policies and rules checkbox -->
                <h3>Policies and Rules</h3>
                <label class="bk-check">
                    <input type="checkbox" name="agree" value="1" required>
                    <!-- CHANGED (policies popup): "policies and rules" is now a link; clicking it opens the list of rules so the guest can read them before agreeing -->
                    <span>I agree to the hotel's <button type="button" class="bk-link bk-link-inline" id="openPolicies">policies and rules</button>.</span>
                </label>

                <button type="submit" class="btn">Continue to Payment</button>
            </section>
        </form>
    </div>

    <!-- RIGHT: reservation summary (rooms, prices, totals and what to pay now) -->
    <!-- ============ RIGHT: RESERVATION SUMMARY ============ -->
    <aside class="bk-summary">
        <div class="bk-sum-head">
            <h2>Reservation Summary</h2>
            <div class="bk-sum-dates"><?php echo htmlspecialchars($prettyIn); ?> &rarr; <?php echo htmlspecialchars($prettyOut); ?></div>
            <span class="bk-chip"><?php echo $nights; ?> <?php echo $nights === 1 ? 'Night' : 'Nights'; ?></span>
        </div>

        <div class="bk-sum-body">
            <?php foreach ($priced['lines'] as $line): ?>
                <div class="bk-line">
                    <div class="bk-line-main">
                        <div>
                            <strong>
                                <?php echo htmlspecialchars($line['room_name']); ?>
                                <?php if ($line['qty'] > 1): ?>
                                    <span class="bk-x">&times; <?php echo (int) $line['qty']; ?></span>
                                <?php endif; ?>
                            </strong>
                            <span class="bk-line-rate"><?php echo htmlspecialchars($line['rate_name']); ?></span>
                        </div>
                        <span class="bk-line-price"><?php echo money($line['line_subtotal']); ?></span>
                    </div>
                    <div class="bk-line-foot">
                        <span class="bk-guestchip" title="Guests per room">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.2"/><path d="M5 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/></svg>
                            <?php echo (int) $line['guests']; ?>
                            <?php if ($line['children'] > 0): ?>
                                <small>(<?php echo (int) $line['adults']; ?> adult<?php echo $line['adults'] > 1 ? 's' : ''; ?>, <?php echo (int) $line['children']; ?> child<?php echo $line['children'] > 1 ? 'ren' : ''; ?>)</small>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if (!empty($line['extra_persons'])): ?>
                        <div class="bk-line-extra">
                            Includes extra person fee: <?php echo (int) $line['extra_persons']; ?> extra guest<?php echo $line['extra_persons'] > 1 ? 's' : ''; ?>
                            &middot; <?php echo money($line['extra_total']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <!-- Totals: subtotal, taxes, total, downpayment, deposit, pay now and balance at check-in -->
            <dl class="bk-totals">
                <div><dt>Subtotal</dt><dd><?php echo money($priced['subtotal']); ?></dd></div>
                <div><dt>Taxes and fees (<?php echo tax_rate_label(); ?>)</dt><dd><?php echo money($priced['taxes']); ?></dd></div>
                <div class="bk-grand"><dt>Total</dt><dd>PHP <?php echo money($priced['total']); ?></dd></div>
                <div class="bk-deposit"><dt>Downpayment (<?php echo (int) round(DOWNPAYMENT_RATE * 100); ?>% of subtotal)</dt><dd><?php echo money($pay['downpayment']); ?></dd></div>
                <div class="bk-deposit"><dt>Taxes and fees (<?php echo tax_rate_label(); ?>)</dt><dd><?php echo money($pay['taxes']); ?></dd></div>
                <div class="bk-deposit"><dt>Security deposit (refundable)</dt><dd><?php echo money($pay['security_deposit']); ?></dd></div>
                <div class="bk-grand"><dt>Pay now by QR</dt><dd>PHP <?php echo money($pay['total_now']); ?></dd></div>
                <div class="bk-deposit"><dt>Balance upon check-in</dt><dd><?php echo money($pay['balance']); ?></dd></div>
            </dl>

            <a href="booking.php?edit=1" class="btn btn-outline bk-change">Change rooms</a>
        </div>
    </aside>
</main>

<!-- Footer -->
<footer>
    <p>&copy; 2026 Modern Kubo Hotel.</p>
</footer>

<!-- Script that checks the form in the browser before sending -->
<script>
(function () {
    var form    = document.getElementById('bookingForm');
    var first   = document.getElementById('first_name');
    var mid     = document.getElementById('middle_name');
    var sur     = document.getElementById('surname');
    var email   = document.getElementById('email');
    var contact = document.getElementById('contact');
    var agree   = form.querySelector('input[name="agree"]');

    // Allowed formats for names, email and Philippine phone number
    var NAME_RE    = /^[\p{L}][\p{L} .'\-]*$/u;
    var EMAIL_RE   = /^[^\s@]+@[^\s@]+\.com$/i;
    var CONTACT_RE = /^\+639\d{9}$/;

    // Shows or hides the error message under a field; returns true if the field is valid
    function show(input, msg) {
        var err = document.getElementById(input.id + 'Err');
        err.textContent = msg;
        err.hidden = !msg;
        input.classList.toggle('is-invalid', !!msg);
        return !msg;
    }

    // One check function per field
    function checkFirst() {
        var v = first.value.trim();
        if (v === '') return show(first, 'Please add your first name. Example: Juan');
        if (v.length < 2 || !NAME_RE.test(v)) return show(first, 'Please enter a valid first name. Example: Juan');
        return show(first, '');
    }
    function checkMid() {
        var v = mid.value.trim();
        if (v === '') return show(mid, '');
        if (v.length < 2 || !NAME_RE.test(v)) return show(mid, 'Please enter a valid middle name, or leave it blank. Example: Santos');
        return show(mid, '');
    }
    function checkSur() {
        var v = sur.value.trim();
        if (v === '') return show(sur, 'Please add your surname. Example: Dela Cruz');
        if (v.length < 2 || !NAME_RE.test(v)) return show(sur, 'Please enter a valid surname. Example: Dela Cruz');
        return show(sur, '');
    }
    function checkEmail() {
        if (!EMAIL_RE.test(email.value.trim())) {
            return show(email, 'Please enter a valid email address ending in .com. Example: juan@gmail.com');
        }
        return show(email, '');
    }
    function checkContact() {
        if (!CONTACT_RE.test(contact.value)) {
            return show(contact, 'Please enter a valid PH contact number. Example: +639123456789');
        }
        return show(contact, '');
    }

    // The contact box always starts with +63; only the 10 digits after it can be typed
    // The contact box always starts with +63; only the 10 digits after it can be typed
    function normalizeContact() {
        var digits = contact.value.replace(/\D/g, '');
        if (digits.indexOf('63') === 0) digits = digits.slice(2);
        else if (digits.indexOf('0') === 0) digits = digits.slice(1);
        contact.value = '+63' + digits.slice(0, 10);
    }
    contact.addEventListener('input', normalizeContact);
    contact.addEventListener('focus', function () {
        if (contact.value === '') contact.value = '+63';
    });
    contact.addEventListener('keydown', function (e) {
        var atPrefix = contact.selectionStart <= 3 && contact.selectionEnd <= 3;
        if (atPrefix && (e.key === 'Backspace' || e.key === 'Delete')) e.preventDefault();
    });

    /* CHANGED (policies popup): no error messages while the policies window is being opened.
       (Opening it moves the focus away from the box the guest was in, which used to trigger the red "Please add your first name" message.)
       Pressing Continue to Payment still checks everything, so the info is still required. */
    // Check each field when the user leaves it
    function onBlurCheck(fn) {
        return function () { if (!window.bkSkipBlurCheck) { fn(); } };
    }
    first.addEventListener('blur', onBlurCheck(checkFirst));
    mid.addEventListener('blur', onBlurCheck(checkMid));
    sur.addEventListener('blur', onBlurCheck(checkSur));
    email.addEventListener('blur', onBlurCheck(checkEmail));
    contact.addEventListener('blur', onBlurCheck(checkContact));

    // On submit: check everything, and the agree checkbox, and stop sending if something is wrong
    form.addEventListener('submit', function (e) {
        first.value = first.value.trim();
        mid.value   = mid.value.trim();
        sur.value   = sur.value.trim();
        email.value = email.value.trim();

        var results = [checkFirst(), checkMid(), checkSur(), checkEmail(), checkContact()];
        var ok = results.every(Boolean);

        if (ok && !agree.checked) {
            agree.focus();
            agree.reportValidity();
            e.preventDefault();
            return;
        }
        if (!ok) {
            e.preventDefault();
            [first, mid, sur, email, contact].some(function (el) {
                if (el.classList.contains('is-invalid')) { el.focus(); return true; }
            });
        }
    });
})();
</script>
<!-- Policies and rules popup (text comes from BOOKING_TERMS in booking_config.php) -->
<!-- NEW (policies popup): the hotel's policies and rules. The text comes from BOOKING_TERMS in booking_config.php
     (one rule per sentence), so changing it there changes it here and on the room cards. -->
<?php $policyItems = array_filter(array_map('trim', preg_split('/(?<=\.)\s+/', BOOKING_TERMS))); ?>
<dialog class="bk-policy" id="policyDialog" aria-labelledby="policyTitle">
    <div class="bk-policy-head">
        <h3 id="policyTitle">Policies and Rules</h3>
        <button type="button" class="bk-policy-x" id="policyX" aria-label="Close">&times;</button>
    </div>
    <p class="bk-policy-intro">Please read the hotel's policies and rules before you agree.</p>
    <p class="bk-policy-hint" id="policyHint">Scroll to the bottom to enable the "I agree" button.</p>
    <ul class="bk-policy-list">
        <?php foreach ($policyItems as $item): ?>
            <li><?php echo htmlspecialchars($item); ?></li>
        <?php endforeach; ?>
    </ul>
    <div class="bk-policy-actions">
        <button type="button" class="btn btn-outline" id="policyClose">Close</button>
        <button type="button" class="btn" id="policyAgree" disabled>I agree</button>
    </div>
</dialog>
<!-- Script: the guest must scroll through the policies before they can agree -->
<script>
/* CHANGED (must read first): the checkbox cannot be ticked until the guest has opened the policies and scrolled to the
   bottom. "I agree" inside the window stays disabled until the whole list has been read. */
(function () {
    var dlg   = document.getElementById('policyDialog');
    var agree = document.querySelector('input[name="agree"]');
    var link  = document.getElementById('openPolicies');
    var list  = dlg.querySelector('.bk-policy-list');
    var okBtn = document.getElementById('policyAgree');
    var hint  = document.getElementById('policyHint');
    var MSG   = 'Please read the policies and rules first. Click "policies and rules" to open them.';
    var hasRead = false;

    agree.setCustomValidity(MSG);

    function reachedBottom() {
        return list.scrollTop + list.clientHeight >= list.scrollHeight - 4;
    }
    function updateRead() {
        if (hasRead || !reachedBottom()) return;
        hasRead = true;
        okBtn.disabled = false;
        hint.hidden = true;
        agree.setCustomValidity('');
    }
    function openPolicies() {
        window.bkSkipBlurCheck = true;
        dlg.showModal();
        list.scrollTop = 0;
        updateRead(); /* short lists that need no scrolling count as read straight away */
    }

    list.addEventListener('scroll', updateRead);

    link.addEventListener('pointerdown', function () { window.bkSkipBlurCheck = true; });
    link.addEventListener('click', openPolicies);

    /* ticking the box before reading opens the policies instead of ticking it */
    agree.addEventListener('click', function (e) {
        if (!hasRead) { e.preventDefault(); openPolicies(); }
    });

    dlg.addEventListener('close', function () { window.bkSkipBlurCheck = false; });
    /* if the guest pressed on the link but never opened the window (moved away), switch the checks back on */
    document.addEventListener('pointerup', function () {
        setTimeout(function () { if (!dlg.open) { window.bkSkipBlurCheck = false; } }, 0);
    });
    document.getElementById('policyClose').addEventListener('click', function () { dlg.close(); });
    document.getElementById('policyX').addEventListener('click', function () { dlg.close(); });
    okBtn.addEventListener('click', function () {
        if (!hasRead) return;
        agree.checked = true;
        agree.dispatchEvent(new Event('change', { bubbles: true }));
        dlg.close();
    });
    /* click on the dark area outside the box closes it too */
    dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } });
})();
</script>
<script src="JavaScriptt.js"></script>
<script src="chatbot.js"></script>
</body>
</html>