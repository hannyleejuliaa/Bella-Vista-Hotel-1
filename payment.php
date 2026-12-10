<?php
/* =========================================================
   Step 3 - Payment.
   Shown right after the guest information.
   The guest sees what has to be paid now (downpayment, taxes and fees,
   refundable security deposit) and pays by scanning the hotel's
   GCash, Maya or MariBank QR code.
   ========================================================= */
// Start the session and load settings, database and booking helpers
session_start();

require_once __DIR__ . '/booking_config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/booking_lib.php';

// The booking saved in the session by booking_process.php; without it, go back to step 1
$booking = $_SESSION['booking'] ?? null;

if (!$booking) {
    header('Location: booking.php');
    exit;
}

// hp(): safely show text in HTML; pesos(): show an amount with the peso sign
function hp($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function pesos($n) { return '&#8369;' . number_format((float) $n, 2); }

// Reservation numbers and the random invoice number of this booking
$ids       = array_map('intval', $booking['reservation_ids'] ?? [$booking['reservation_id']]);
$invoiceNo = invoice_number($conn, $booking['reservation_ids'] ?? [$booking['reservation_id']]);

// Already accepted / cancelled by the hotel? Then there is nothing left to pay here.
// Already accepted / cancelled by the hotel? Then there is nothing left to pay here.
$status = booking_status($conn, $ids);
if ($status !== 'Pending') {
    header('Location: invoice.php');
    exit;
}

// Amounts to pay now: downpayment + taxes + refundable security deposit
$down    = (float) $booking['downpayment'];
$taxes   = (float) $booking['taxes'];
$deposit = (float) ($booking['security_deposit'] ?? 0);
$now     = $down + $taxes + $deposit;

// ----- Proof of payment -----
// Make sure the payment_proofs table exists
ensure_proof_table($conn);
// One-time security token for the proof form (checked again in payment_proof.php)
if (empty($_SESSION['proof_csrf'])) {
    $_SESSION['proof_csrf'] = bin2hex(random_bytes(16));
}
// Has this reservation already sent a proof? If yes, the page shows "Proof received" instead of the form
$sentProof = null;
$stmt = $conn->prepare("SELECT method, transaction_id, submitted_at FROM payment_proofs WHERE reservation_id = ? ORDER BY proof_id DESC LIMIT 1");
$rid0 = (int) $booking['reservation_id'];
$stmt->bind_param("i", $rid0);
$stmt->execute();
$sentProof = $stmt->get_result()->fetch_assoc() ?: null;
?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment | Bella Vista</title>
    <!-- Main stylesheet, background music script and booking stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <script src="music.js"></script>
    <link rel="stylesheet" href="booking.css?v=<?php echo filemtime(__DIR__ . '/booking.css'); ?>">
</head>
<body>

<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- Booking steps indicator (step 3 is active) -->
<ol class="bk-steps" aria-label="Booking steps">
    <li class="is-done"><b>1</b> Choose your room</li>
    <li class="is-done"><b>2</b> Guest information</li>
    <li class="is-active"><b>3</b> Payment</li>
</ol>

<!-- Payment page content -->
<main class="pay-wrap">


    <!-- Heading with the invoice number -->
    <section class="pay-head">
        <h1>Pay with QR</h1>
        <p class="bk-lead">
            Reservation <strong><?php echo hp($invoiceNo); ?></strong> is saved. Choose GCash, Maya or MariBank,
            scan the QR code and send the total below.
        </p>
    </section>

    <!-- What the guest pays now -->
    <section class="pay-break" aria-label="Amount to pay now">
        <table>
            <tr>
                <td>Downpayment <small>(<?php echo (int) round(DOWNPAYMENT_RATE * 100); ?>% of room charges)</small></td>
                <td class="amt"><?php echo pesos($down); ?></td>
            </tr>
            <tr>
                <td>Taxes and fees <span class="pay-badge"><?php echo tax_rate_label(); ?></span></td>
                <td class="amt"><?php echo pesos($taxes); ?></td>
            </tr>
            <tr>
                <td>Security deposit <span class="pay-badge">Refundable</span></td>
                <td class="amt"><?php echo pesos($deposit); ?></td>
            </tr>
            <tr class="total">
                <td>Total to pay now</td>
                <td class="amt"><?php echo pesos($now); ?></td>
            </tr>
        </table>
    </section>

    <!-- GCash / Maya / MariBank QR codes -->
    <h2 class="pay-choose">Choose how to pay</h2>
    <section class="pay-grid" aria-label="Payment QR codes">
        <!-- One card for every payment method (GCash, Maya, MariBank) -->
        <?php foreach (PAYMENT_METHODS as $key => $m):
            $file = (string) $m['image'];
            // Accept the QR picture in any common format (png, jpg, jpeg, webp) with the same name
            // Accept the QR picture in any common format (png, jpg, jpeg, webp) with the same name
            if (!is_file(__DIR__ . '/' . $file)) {
                $base = preg_replace('/\.[^.\/]+$/', '', $file);
                foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
                    if (is_file(__DIR__ . '/' . $base . '.' . $ext)) { $file = $base . '.' . $ext; break; }
                }
            }
            $has  = is_file(__DIR__ . '/' . $file);
        ?>
        <!-- Card with the QR picture, the amount to send and a "Save QR image" link -->
        <article class="pay-card">
            <header><h2><?php echo hp($m['name']); ?></h2></header>

            <div class="pay-qr">
                <?php if ($has): ?>
                    <img src="<?php echo hp($file); ?>?v=<?php echo (int) filemtime(__DIR__ . '/' . $file); ?>"
                         alt="<?php echo hp($m['name']); ?> QR code">
                <?php else: ?>
                    <p class="pay-missing">QR image not found:<br><code><?php echo hp($file); ?></code></p>
                <?php endif; ?>
            </div>

            <p class="pay-send">Send <strong><?php echo pesos($now); ?></strong></p>
            <p class="pay-ref">Reference / note: <code><?php echo hp($invoiceNo); ?></code></p>
            <?php if ($has): ?>
                <a href="<?php echo hp($file); ?>" download="<?php echo hp($key . '-qr.' . pathinfo($file, PATHINFO_EXTENSION)); ?>" class="pay-save">Save QR image</a>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </section>

    <!-- Notes: balance at check-in, what to type in the payment message, deposit information -->
    <section class="pay-notes">
        <p><strong>Balance upon check-in:</strong> <?php echo pesos($booking['balance']); ?> (the remaining room charges).</p>
        <p>
            Please type <strong><?php echo hp($invoiceNo); ?></strong> in the note or message of your payment and keep your receipt.
            Your reservation stays <strong>Pending</strong> until the hotel receives your payment and accepts it.
        </p>
        <p>
            <strong>Security deposit:</strong> it is not a charge. It is returned within <?php echo hp(REFUND_TEXT); ?>
            after check-out when there is no damage or loss to hotel property. If something is damaged, the hotel may keep the
            deposit.
        </p>
    </section>


    <!-- =====================  PROOF OF PAYMENT  =====================
             1) the guest clicks GCash / Maya / MariBank
             2) the form opens with the account number, a screenshot upload and the transaction ID
             3) the form is sent to payment_proof.php by the script at the bottom of this page -->
    <h2 class="pay-choose">Proof of payment</h2>
    <section class="proof" id="proof" aria-label="Proof of payment">
            <p class="proof-lead">After you pay, choose the e-bank you used and send us your proof.</p>

            <!-- Shown when a proof was already sent (or right after sending) -->
            <div class="proof-done" id="proofDone" <?php echo $sentProof ? '' : 'hidden'; ?>>
                <strong>&#10003; Proof received.</strong>
                <span id="proofDoneText"><?php if ($sentProof): ?>
                    <?php echo hp(PAYMENT_METHODS[$sentProof['method']]['name'] ?? $sentProof['method']); ?>,
                    transaction ID <code><?php echo hp($sentProof['transaction_id']); ?></code>.
                <?php endif; ?></span>
                The hotel will check it and accept your reservation.
            </div>

            <div id="proofFlow" <?php echo $sentProof ? 'hidden' : ''; ?>>
                <!-- Step 1: the e-bank buttons. The account details are stored in data-* attributes
                     (taken from PAYMENT_METHODS in booking_config.php) and read by the script below -->
                <div class="proof-pick" role="radiogroup" aria-label="E-bank used">
                    <?php foreach (PAYMENT_METHODS as $key => $m): ?>
                        <button type="button" class="proof-opt" role="radio" aria-checked="false"
                                data-method="<?php echo hp($key); ?>"
                                data-name="<?php echo hp($m['name']); ?>"
                                data-acc-name="<?php echo hp($m['account_name'] ?? ''); ?>"
                                data-acc-no="<?php echo hp($m['account_number'] ?? ''); ?>">
                            <?php echo hp($m['name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- Step 2: hidden until an e-bank is chosen -->
                <form class="proof-form" id="proofForm" hidden novalidate enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?php echo hp($_SESSION['proof_csrf']); ?>">
                    <input type="hidden" name="method" id="proofMethod">

                    <!-- Account of the chosen e-bank (filled in by the script) -->
                    <div class="proof-acc">
                        <small>Paid through <b id="proofBank"></b> to</small>
                        <div class="proof-acc-row">
                            <div>
                                <span class="proof-acc-name" id="proofAccName"></span>
                                <strong class="proof-acc-no" id="proofAccNo"></strong>
                            </div>
                        </div>
                    </div>

                    <!-- Screenshot upload (JPG / PNG / WEBP) with a small preview -->
                    <label class="proof-field">
                        <span>Payment screenshot</span>
                        <input type="file" name="screenshot" id="proofFile" accept="image/jpeg,image/png,image/webp">
                        <small>JPG, PNG or WEBP, up to 5 MB.</small>
                        <img id="proofPreview" alt="Screenshot preview" hidden>
                    </label>

                    <!-- Transaction ID: digits only, maxlength 13; the script checks for 6 or 13 digits -->
                    <label class="proof-field">
                        <span>Transaction ID (UTR / Reference No.)</span>
                        <input type="text" name="transaction_id" id="proofTxn" inputmode="numeric" autocomplete="off"
                               maxlength="13" placeholder="6 or 13 digits">
                        <small id="proofTxnHint">Type the 6-digit or 13-digit number shown on your receipt.</small>
                    </label>

                    <!-- Error messages appear here -->
                    <p class="proof-error" id="proofError" role="alert" hidden></p>
                    <button type="submit" class="btn" id="proofSubmit">Submit proof of payment</button>
                </form>
            </div>
    </section>

    <!-- "Continue to invoice" button (locked until the proof is sent) and Back button -->
    <div class="pay-actions">
        <!-- Locked until the guest has sent a proof of payment (the script unlocks it after a successful send) -->
        <a href="<?php echo $sentProof ? 'invoice.php' : '#proof'; ?>" class="btn<?php echo $sentProof ? '' : ' is-locked'; ?>" id="continueBtn"
           <?php echo $sentProof ? '' : 'aria-disabled="true"'; ?>>Continue to invoice</a>
        <p class="proof-lock-note" id="proofLockNote" <?php echo $sentProof ? 'hidden' : ''; ?>>Send your proof of payment above to continue.</p>
        <a href="guest_info.php" class="btn btn-outline">Back</a>
    </div>

</main>

<!-- Footer -->
<footer>
    <p>&copy; 2026 Bella Vista Hotel.</p>
</footer>

<!-- Proof of payment script -->
<script>
/* Proof of payment script:
   pick the e-bank -> show its account -> check screenshot + transaction ID -> send to payment_proof.php */
(function () {
    // The form elements used by the script
    var opts   = document.querySelectorAll('.proof-opt');
    var form   = document.getElementById('proofForm');
    if (!form) return;
    var file   = document.getElementById('proofFile');
    var txn    = document.getElementById('proofTxn');
    var hint   = document.getElementById('proofTxnHint');
    var err    = document.getElementById('proofError');
    var prev   = document.getElementById('proofPreview');
    var submit = document.getElementById('proofSubmit');
    // Largest screenshot allowed (same value as PROOF_MAX_BYTES in booking_config.php)
    var MAX    = <?php echo (int) PROOF_MAX_BYTES; ?>;

    // "Continue to invoice" stays locked until the proof is sent
    // "Continue to invoice" stays locked until the proof is sent
    var cont = document.getElementById('continueBtn');
    cont.addEventListener('click', function (e) {
        if (cont.classList.contains('is-locked')) {
            e.preventDefault();
            showError('Please send your proof of payment first.');
            document.getElementById('proof').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    // Show (or clear) the red error message
    // Show (or clear) the red error message
    function showError(msg) { err.textContent = msg; err.hidden = !msg; }

    // Clicking an e-bank: highlight it, fill in its account details and open the form
    // Clicking an e-bank: highlight it, fill in its account details and open the form
    opts.forEach(function (b) {
        b.addEventListener('click', function () {
            opts.forEach(function (o) { o.classList.remove('is-on'); o.setAttribute('aria-checked', 'false'); });
            b.classList.add('is-on'); b.setAttribute('aria-checked', 'true');

            document.getElementById('proofMethod').value = b.dataset.method;
            document.getElementById('proofBank').textContent = b.dataset.name;
            document.getElementById('proofAccName').textContent = b.dataset.accName;
            document.getElementById('proofAccNo').textContent = b.dataset.accNo;
            form.hidden = false;
            showError('');
        });
    });

    // Transaction ID: only digits, at most 13; green when 6 or 13 digits, red otherwise
    // Transaction ID: remove anything that is not a digit, keep at most 13,
    // then show green (6 or 13 digits) or red (any other length) with a hint
    txn.addEventListener('input', function () {
        txn.value = txn.value.replace(/\D/g, '').slice(0, 13);
        var n = txn.value.length;
        var ok = (n === 6 || n === 13);
        txn.classList.toggle('is-ok', ok);
        txn.classList.toggle('is-bad', n > 0 && !ok);
        hint.textContent = n === 0 ? 'Type the 6-digit or 13-digit number shown on your receipt.'
                         : ok ? n + ' digits - looks good.'
                         : n + ' digit' + (n === 1 ? '' : 's') + ' - it must be exactly 6 or 13.';
    });

    // Screenshot picked: check type and size, then show a preview
    // Screenshot picked: check type and size, then show a preview
    file.addEventListener('change', function () {
        prev.hidden = true;
        var f = file.files[0];
        if (!f) return;
        if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { showError('The screenshot must be a JPG, PNG or WEBP image.'); file.value = ''; return; }
        if (f.size > MAX) { showError('The screenshot is too large (maximum 5 MB).'); file.value = ''; return; }
        showError('');
        prev.src = URL.createObjectURL(f);
        prev.hidden = false;
    });

    // Clicking the preview shows the picture big on the screen
    // Click the preview picture -> show it BIG on the screen.
    // (The picture sits inside the file field's <label>, so we stop the label from opening the file chooser again.)
    prev.style.cursor = 'zoom-in';
    prev.title = 'Click to view bigger';
    prev.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var ov  = document.createElement('div');
        ov.style.cssText = 'position:fixed;top:0;right:0;bottom:0;left:0;z-index:100000;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;padding:20px;';
        var big = document.createElement('img');
        big.src = prev.src;
        big.alt = 'Payment screenshot';
        big.style.cssText = 'max-width:100%;max-height:100%;object-fit:contain;border-radius:8px;background:#fff;';
        ov.appendChild(big);

        // X button (top right) to close the big picture
        var x = document.createElement('button');
        x.type = 'button';
        x.innerHTML = '&times;';
        x.setAttribute('aria-label', 'Close preview');
        x.style.cssText = 'position:absolute;top:16px;right:20px;width:44px;height:44px;padding:0;font-size:32px;line-height:40px;text-align:center;color:#fff;background:rgba(0,0,0,.55);border:2px solid #fff;border-radius:50%;cursor:pointer;';
        ov.appendChild(x);
        function onKey(ev) { if (ev.key === 'Escape') close(); }
        function close() { ov.remove(); document.removeEventListener('keydown', onKey); }
        x.addEventListener('click', close);           // only the X button (or the Esc key) closes the picture
        document.addEventListener('keydown', onKey);
        document.body.appendChild(ov);
    });

    // Submit: check everything again, then send it to payment_proof.php
    // Submit: check everything again in the browser, then send it to the server
    // (the server checks once more, so this is only for a faster message)
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!document.getElementById('proofMethod').value) return showError('Please choose the e-bank you used.');
        if (!file.files[0]) return showError('Please upload your payment screenshot.');
        if (!/^(\d{6}|\d{13})$/.test(txn.value)) return showError('The transaction ID must be exactly 6 or 13 digits.');
        showError('');

        submit.disabled = true; submit.textContent = 'Sending...';
        fetch('payment_proof.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected server answer.' }; }); })
            .then(function (d) {
                if (!d.ok) throw new Error(d.error || 'Could not send your proof.');
                document.getElementById('proofDoneText').innerHTML = '';
                document.getElementById('proofDoneText').appendChild(document.createTextNode(d.method + ', transaction ID ' + d.txn + '. '
                    + (d.emailed ? 'Your invoice was sent to ' + d.email + '. '
                                 : 'We could not email your invoice yet - you can still view and print it on the next page. ')));
                document.getElementById('proofFlow').hidden = true;
                document.getElementById('proofDone').hidden = false;
                // Proof saved: unlock "Continue to invoice"
                cont.classList.remove('is-locked');
                cont.removeAttribute('aria-disabled');
                cont.setAttribute('href', 'invoice.php');
                document.getElementById('proofLockNote').hidden = true;
            })
            .catch(function (x) { showError(x.message); })
            .then(function () { submit.disabled = false; submit.textContent = 'Submit proof of payment'; });
    });
})();
</script>
<!-- Page scripts: general script and chat assistant -->
<script src="JavaScriptt.js"></script>
<script src="chatbot.js"></script>
</body>
</html>