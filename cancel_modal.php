<?php
/* Yes/No cancel popup shown on the same page (invoice.php, user_page.php).
   Any button with class "js-cancel" and data-ids / data-refundable opens it. */
// Start the session if it is not started yet
if (session_status() === PHP_SESSION_NONE) { session_start(); }
// Create a security token (CSRF) so only this site can send a cancel request
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
?>
<!-- Styles for the popup (dark overlay, white box, buttons) -->
<style>
.cxm { position: fixed; inset: 0; background: rgba(0,0,0,.45); display: none; align-items: center; justify-content: center; z-index: 5000; padding: 16px; }
.cxm.open { display: flex; }
.cxm-box { background: #fff; color: #222; border-radius: 16px; max-width: 420px; width: 100%; padding: 24px; box-shadow: 0 10px 40px rgba(0,0,0,.3); }
.cxm-box h3 { margin: 0 0 10px; }
.cxm-box p { margin: 0 0 14px; line-height: 1.5; }
.cxm-warn { background: #f6dede; color: #8a2d2d; border-radius: 10px; padding: 10px 14px; }
.cxm-btns { display: flex; gap: 10px; justify-content: flex-end; margin-top: 8px; }
.cxm-btns .btn-danger { background-color: #8a2d2d; border-color: #8a2d2d; color: #fff; }
</style>

<!-- The popup itself: title, message and Yes/No buttons (hidden until opened) -->
<div class="cxm" id="cxm" role="dialog" aria-modal="true" aria-labelledby="cxmTitle">
    <div class="cxm-box">
        <h3 id="cxmTitle">Cancel reservation?</h3>
        <p id="cxmText"></p>
        <div class="cxm-btns">
            <button type="button" class="btn" id="cxmNo">No</button>
            <button type="button" class="btn btn-danger" id="cxmYes">Yes</button>
        </div>
    </div>
</div>

<!-- Popup behaviour -->
<script>
(function () {
    // Grab the popup elements
    var modal = document.getElementById('cxm');
    var text  = document.getElementById('cxmText');
    var yes   = document.getElementById('cxmYes');
    var no    = document.getElementById('cxmNo');
    // ids = reservation(s) to cancel; csrf = security token; days/refundText = refund rules from the settings
    var ids   = '';
    var csrf  = <?php echo json_encode($_SESSION['csrf']); ?>;
    var days  = <?php echo (int) CANCEL_MIN_DAYS; ?>;
    var refundText = <?php echo json_encode(REFUND_TEXT); ?>;

    // Closes the popup
    function close() { modal.classList.remove('open'); }

    // When any "Cancel" button (class js-cancel) is clicked, open the popup
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.js-cancel');
        if (!b) return;
        e.preventDefault();
        ids = b.getAttribute('data-ids');
        yes.disabled = false;
        // Show a refund message, or a "non-refundable" warning if check-in is too close
        if (b.getAttribute('data-refundable') === '1') {
            text.className = '';
            text.textContent = 'Do you want to cancel this reservation? Your payment will be refunded within ' + refundText + '.';
        } else {
            text.className = 'cxm-warn';
            text.textContent = 'Check-in is less than ' + days + ' days away, so this cancellation is non-refundable. Do you still want to cancel?';
        }
        modal.classList.add('open');
    });

    // "No" button or clicking outside the box closes the popup
    no.addEventListener('click', close);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });

    // "Yes" button: send the cancel request to cancel_reservation.php
    yes.addEventListener('click', function () {
        yes.disabled = true;
        var body = new URLSearchParams({ ids: ids, csrf: csrf, ajax: '1' });
        fetch('cancel_reservation.php', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                // Success: reload the page to show the new status; otherwise show the error message
                if (d.ok) { window.location.reload(); }
                else { text.className = 'cxm-warn'; text.textContent = d.message || 'Could not cancel.'; yes.disabled = false; }
            })
            .catch(function () { text.className = 'cxm-warn'; text.textContent = 'Something went wrong. Please try again.'; yes.disabled = false; });
    });
})();
</script>