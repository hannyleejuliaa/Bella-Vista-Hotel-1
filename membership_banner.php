<?php
// Discount banner at the top of every page. Start the session if needed.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Member discount (0.10 = 10%); change this one number to change the banner text
// 0.10 = 10% off. Change this one number to change the banner text.
if (!defined('MEMBER_DISCOUNT_RATE')) { define('MEMBER_DISCOUNT_RATE', 0.10); }

// Only accounts of type "member" count as members
// Only accounts whose type is 'member' count as members (same rule as the booking price)
$isMember = ($_SESSION['user_type'] ?? '') === 'member';
// Discount shown as a whole percentage
$pct = (int) round(MEMBER_DISCOUNT_RATE * 100);

// Example shown in the popup: one night in the cheapest room
// Example shown in the popup: one night in the cheapest room
$exampleRate = 3500;
$exampleSave = $exampleRate * MEMBER_DISCOUNT_RATE;
?>
<!-- Banner and popup styles -->
<style>
/* ===== Membership banner: everything it needs is in this file ===== */
.member-banner {
    position: relative; z-index: 1000;
    background: var(--forest, #395442); color: var(--paper, #F2EBD8);
}
.member-banner[hidden] { display: none; }
.mb-inner {
    max-width: 1200px; margin: 0 auto; padding: 10px 56px 10px 24px;
    display: flex; align-items: center; justify-content: center; gap: 18px;
    position: relative; flex-wrap: wrap;
}
.mb-text { margin: 0; display: flex; align-items: baseline; gap: 12px; flex-wrap: wrap; font-size: .95rem; }
.mb-text strong { font-family: var(--font-display, Georgia, serif); font-weight: 400; font-size: 1.05rem; color: var(--wasabi, #C6D94C); }
.mb-perks { color: var(--pistachio, #C9D8A5); }
.mb-btn {
    font: inherit; font-weight: 700; font-size: .9rem; cursor: pointer;
    background: var(--wasabi, #C6D94C); color: var(--forest, #395442);
    border: 2px solid var(--wasabi, #C6D94C); border-radius: 999px; padding: 6px 18px;
}
.mb-btn:hover { background: #d4e56a; border-color: #d4e56a; }
.mb-close {
    position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
    background: none; border: 0; color: var(--pistachio, #C9D8A5); font-size: 1.6rem; line-height: 1; cursor: pointer;
}
.mb-close:hover { color: #fff; }

.member-dialog {
    border: 0; border-radius: 28px; padding: 32px 34px 28px;
    width: min(560px, calc(100% - 32px)); max-height: calc(100vh - 48px); overflow-y: auto;
    background: var(--card, #FCFAF2); color: var(--forest, #395442); box-shadow: 0 24px 60px rgba(0,0,0,.3);
}
.member-dialog::backdrop { background: rgba(31, 46, 36, .6); }
.member-dialog h2 { margin: 0 0 8px; font-size: 1.7rem; }
.member-dialog h3 { margin: 22px 0 8px; font-size: 1.1rem; }
.md-lead { margin: 0; color: var(--muted, #52675A); }
.md-close {
    position: absolute; right: 16px; top: 12px; background: none; border: 0;
    font-size: 1.8rem; line-height: 1; color: var(--muted, #52675A); cursor: pointer;
}
.md-example { margin: 14px 0 0; padding: 12px 16px; background: var(--mist, #E4EACB); border-left: 4px solid var(--wasabi, #C6D94C); border-radius: 12px; font-size: .95rem; }
.mb-list, .md-steps { margin: 0; padding-left: 20px; color: var(--muted, #52675A); }
.mb-list li, .md-steps li { margin-bottom: 8px; }
.mb-list strong { color: var(--forest, #395442); }
.md-note { margin: 16px 0 0; padding: 10px 14px; background: var(--mist, #E4EACB); border-radius: 12px; font-size: .92rem; }
.md-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 22px; }
.md-actions .btn { margin-top: 0; }
.btn-outline { background: transparent !important; color: var(--forest, #395442) !important; border-color: var(--forest, #395442) !important; }
.btn-outline:hover { background: var(--mist, #E4EACB) !important; }

@media (max-width: 680px) {
    .mb-inner { justify-content: space-between; flex-wrap: nowrap; gap: 10px; padding: 8px 40px 8px 14px; }
    .mb-text strong { font-size: .92rem; line-height: 1.25; }
    .mb-btn { white-space: nowrap; padding: 6px 12px; font-size: .8rem; }
    .mb-perks { display: none; }
    .member-dialog { padding: 28px 22px 22px; }
}
</style>

<!-- The banner bar (message depends on whether the user is a member) -->
<div class="member-banner" id="memberBanner">
    <div class="mb-inner">
        <p class="mb-text">
            <?php if ($isMember): ?>
                <strong>You're a member: <?php echo $pct; ?>% off every room</strong>
                <span class="mb-perks">Your discount is applied automatically when you book.</span>
            <?php else: ?>
                <strong>Members save <?php echo $pct; ?>% on every room</strong>
                <span class="mb-perks">Join free in a minute. The discount applies automatically.</span>
            <?php endif; ?>
        </p>

        <button type="button" class="mb-btn" id="memberOpen" aria-haspopup="dialog">
            <?php echo $isMember ? 'How it works' : 'See member benefits'; ?>
        </button>

        <button type="button" class="mb-close" id="memberClose" aria-label="Hide banner">&times;</button>
    </div>
</div>

<!-- Popup (dialog) explaining the member benefits -->
<dialog class="member-dialog" id="memberDialog" aria-labelledby="memberTitle">
    <button type="button" class="md-close" id="memberDialogClose" aria-label="Close">&times;</button>

    <h2 id="memberTitle">Save <?php echo $pct; ?>% on every stay</h2>
    <p class="md-lead">
        Bella Vista Membership is free. Log in when you book and the
        discount comes off your room price automatically.
    </p>

    <p class="md-example">
        Example: a Standard Room at &#8369;<?php echo number_format($exampleRate); ?> per night
        saves you &#8369;<?php echo number_format($exampleSave); ?> every night.
        A 4-night stay saves &#8369;<?php echo number_format($exampleSave * 4); ?> before taxes.
    </p>

    <h3>What you get</h3>
    <ul class="mb-list">
        <li><strong><?php echo $pct; ?>% off room bookings.</strong> Standard and Family rooms.</li>
        <li><strong>Booking history.</strong> See your past and upcoming reservations in My Account.</li>
        <li><strong>Status tracking.</strong> Check whether a reservation is Pending, Confirmed or Completed without contacting the hotel.</li>
    </ul>

    <h3>How to join</h3>
    <ol class="md-steps">
        <li>Create a free account with your name, email and a password.</li>
        <li>Log in before you book.</li>
        <li>Choose your room. You will see the member discount in your summary and on your receipt.</li>
    </ol>

    <p class="md-note">
        The discount applies to the room price before taxes and fees, and only when you are
        logged in as a member at the time of booking. You can still book as a guest at regular rates.
    </p>

    <!-- Popup buttons: member goes to booking/account, non-member to register/login -->
    <div class="md-actions">
        <?php if ($isMember): ?>
            <a href="booking.php" class="btn btn-dark">Book with my discount</a>
            <a href="user_page.php" class="btn btn-outline">Go to My Account</a>
        <?php else: ?>
            <a href="register.php" class="btn btn-dark">Join free and save <?php echo $pct; ?>%</a>
            <a href="login.php" class="btn btn-outline">I already have an account</a>
        <?php endif; ?>
    </div>
</dialog>

<!-- Script: opens/closes the popup and hides the banner -->
<script>
(function () {
    var banner = document.getElementById('memberBanner');
    var dialog = document.getElementById('memberDialog');

    // Open the popup
    document.getElementById('memberOpen').addEventListener('click', function () {
        if (typeof dialog.showModal === 'function') { dialog.showModal(); }
        else { dialog.setAttribute('open', ''); }
    });

    // Close the popup
    function closeDialog() {
        if (typeof dialog.close === 'function') { dialog.close(); }
        else { dialog.removeAttribute('open'); }
    }
    document.getElementById('memberDialogClose').addEventListener('click', closeDialog);
    dialog.addEventListener('click', function (e) { if (e.target === dialog) closeDialog(); });

    // The x hides the banner only until the page is refreshed
    // The x hides the banner only until the page is refreshed (nothing is saved)
    document.getElementById('memberClose').addEventListener('click', function () {
        banner.hidden = true;
    });
})();
</script>