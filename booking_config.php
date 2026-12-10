<?php
/* =========================================================
   BOOKING SETTINGS (shared by booking.php + booking_process.php)
   Change the values here and both the page and the server
   calculation will stay in sync.
   ========================================================= */

// Taxes and fees added on top of the room subtotal (0.10 = 10%)
// CHANGED: was 0.25 (25%). The percentage shown next to "Taxes and fees" follows this number.
const TAX_RATE = 0.10;

// "10%" text for the screens (follows TAX_RATE)
function tax_rate_label(): string
{
    return rtrim(rtrim(number_format(TAX_RATE * 100, 2), '0'), '.') . '%';
}

// How many physical rooms the hotel has of each room type (key = room_id in the `rooms` table).
// Standard A/B/C and Family A/B/C have 5 rooms each; the Event Hall has 1.
// A room_id that is not listed here counts as 1 room.
const ROOM_UNITS = [
    1 => 5,   // Standard Room(A)
    2 => 5,   // Standard Room(B)
    3 => 5,   // Standard Room(C)
    4 => 5,   // Family Room(A)
    5 => 5,   // Family Room(B)
    6 => 5,   // Family Room(C)
    7 => 1,   // Event Hall
];

// Number of rooms of a given type (1 if not listed)
function room_units(int $roomId): int
{
    return ROOM_UNITS[$roomId] ?? 1;
}

// A guest can cancel a reservation only when check-in is at least this many days away.
// Closer than that, the Cancel button is hidden and the server refuses the request.
const CANCEL_MIN_DAYS = 3;

// Refund processing time shown to the guest after a valid cancellation
const REFUND_TEXT = '3 to 5 business days';

// Downpayment required to confirm a reservation (0.50 = 50% of the room subtotal, before taxes);
// the rest of the room charges is paid on check-in
const DOWNPAYMENT_RATE = 0.50;

// Security deposit per room booked (paid by QR together with the downpayment and taxes).
// It is refunded after check-out when there is no damage or loss to hotel property.
// CHANGED: the security deposit is now 1,000 pesos per room for every room (was 2,000, and 5,000 for the Event Hall).
// To give one room type a different deposit again, add it below, for example:  7 => 5000,   // Event Hall
const SECURITY_DEPOSIT_DEFAULT = 1000;
const SECURITY_DEPOSIT_BY_ROOM = [
];

// Security deposit for one room of this type
function security_deposit_for(int $roomId): float
{
    return (float) (SECURITY_DEPOSIT_BY_ROOM[$roomId] ?? SECURITY_DEPOSIT_DEFAULT);
}

// Payment methods shown on the payment page (step 3).
// 'image' = your QR picture inside the Pictures folder. To change a QR, replace the file
// (same name) or point 'image' to another file. Add or remove methods freely.
const PAYMENT_METHODS = [
    // 'name'           = text on the button and cards
    // 'image'          = the QR picture
    // 'account_name' / 'account_number' are shown to the guest in the Proof of payment step.
    // CHANGE the account numbers below to the hotel's real numbers (the masked ones are only placeholders).
    'gcash'    => ['name' => 'GCash',    'image' => 'Pictures/gcash.jpg',    'account_name' => 'HANNYLEE JULIA TALAN', 'account_number' => '09XX XXX XXXX'],
    'maya'     => ['name' => 'Maya',     'image' => 'Pictures/maya.jpg',     'account_name' => 'HANNYLEE JULIA TALAN', 'account_number' => '+63 9XX XXX 8071'],
    'maribank' => ['name' => 'MariBank', 'image' => 'Pictures/maribank.jpg', 'account_name' => 'HANNYLEE JULIA TALAN', 'account_number' => 'XXXX XXXX 1181'],
];

// Proof of payment: the transaction ID (UTR / Reference No.) must be exactly this many digits.
// To accept another length, add it to the list, for example [6, 12, 13].
const PROOF_ID_LENGTHS = [6, 13];
// Largest screenshot accepted (bytes) - 5 MB
const PROOF_MAX_BYTES = 5 * 1024 * 1024;

// Extra person fees, by room_type in the `rooms` table.
// 'after' = guests already included in the room price; every guest above that number pays 'fee'.
//   Standard Rooms : 3 guests included; the 4th guest pays P1,000 (up to 4 guests)
//   Family Rooms   : 5 guests included; extra guests above 5 pay the fee, up to 7 guests
//   Event Hall     : P500 per extra person above 30 guests, up to 40 guests (the hall's maximum)
// 'max' = the most guests allowed in ONE room, extra guests included.
const EXTRA_PERSON_RULES = [
    'Standard'   => ['after' => 3,  'fee' => 1000, 'max' => 4],
    'Family'     => ['after' => 5,  'fee' => 500,  'max' => 7],   // <- change the Family fee here
    'Event Hall' => ['after' => 30, 'fee' => 500,  'max' => 40],
];

// true  = the extra person fee is charged for every night of the stay
// false = it is charged once per stay
const EXTRA_FEE_PER_NIGHT = true;

// Extra-person rule that applies to this room's type (or null if none)
function extra_rule(array $room): ?array
{
    return EXTRA_PERSON_RULES[$room['room_type'] ?? ''] ?? null;
}

// The most guests allowed in one room: the rule's 'max' (extra guests included) or the room's own capacity
function max_guests(array $room): int
{
    $own  = (int) ($room['max_capacity'] ?? $room['capacity'] ?? 0);
    $rule = extra_rule($room);
    return $rule ? max($own, (int) $rule['max']) : $own;
}

// How many guests are above the number included in the room price
// Number of guests above the included amount (0 if none)
function extra_persons(array $room, int $guests): int
{
    $rule = extra_rule($room);
    return $rule ? max(0, $guests - $rule['after']) : 0;
}

// Extra person fee for ONE room for the whole stay
function extra_fee_for_stay(array $room, int $guests, int $nights): float
{
    $rule = extra_rule($room);
    if (!$rule) {
        return 0.0;
    }
    return (float) (extra_persons($room, $guests) * $rule['fee'] * (EXTRA_FEE_PER_NIGHT ? $nights : 1));
}

// Meal prices per guest ("per head")
const BREAKFAST_PER_GUEST = 300;    // "Room with Food Buffet": per guest, per night
const BUFFET_PER_GUEST    = 1000;   // "Event Hall with Food Buffet": per head, per day

// Rate plans (key => name shown to the guest)
const RATE_PLANS = [
    'room'      => 'Best Available Rate Room only',
    'breakfast' => 'Room with Food Buffet',
    'buffet'    => 'Event Hall with Food Buffet',
];

// Extra charge per guest for each rate plan (multiplied by the number of guests and nights)
const MEAL_PER_GUEST = [
    'room'      => 0,
    'breakfast' => BREAKFAST_PER_GUEST,
    'buffet'    => BUFFET_PER_GUEST,
];

// room_id of the Event Hall. It is offered the food buffet INSTEAD of breakfast.
const EVENT_HALL_IDS = [7];

// Is this room the Event Hall?
function is_event_hall(int $roomId): bool
{
    return in_array($roomId, EVENT_HALL_IDS, true);
}

// The offers shown (and accepted) for a room: always the room-only rate, plus
// the buffet for the Event Hall or breakfast for every other room.
function plans_for_room(int $roomId): array
{
    $second = is_event_hall($roomId) ? 'buffet' : 'breakfast';
    return ['room' => RATE_PLANS['room'], $second => RATE_PLANS[$second]];
}

// Is this rate plan offered for this room?
function rate_allowed(int $roomId, $rate): bool
{
    return is_string($rate) && isset(plans_for_room($roomId)[$rate]);
}

// Extra meal charge per guest for a rate plan (0 if none)
function meal_per_guest($rate): int
{
    return is_string($rate) ? (MEAL_PER_GUEST[$rate] ?? 0) : 0;
}

// Text shown under "View details" on each room card
// Booking terms and conditions text shown to guests (shown under "View details")
const BOOKING_TERMS = "Check-in is 2:00 PM and check-out is 12:00 NN, Monday to Sunday. A 50% downpayment is required to confirm your reservation and the balance is paid upon check-in. Cancellations made at least 3 days before check-in are refunded within 3 to 5 business days; cancellations made less than 3 days before check-in are strictly non-refundable. A refundable security deposit is paid with the reservation and returned within 3 to 5 business days after check-out when there is no damage or loss to hotel property. An extra person fee applies to Standard Rooms with more than 3 guests (₱1,000 per extra person, maximum 4 guests) and to the Event Hall above 30 guests (₱500 per extra person, maximum 40 guests). Guests are liable for any damage or loss to hotel property. Smoking inside guest rooms is prohibited (₱2,000 fine). Please keep noise to a minimum after 10:00 PM.";
// Email settings: the invoice is emailed automatically to the guest
// ---------- Email (the invoice is sent to the guest automatically) ----------
// The hotel's own email account sends the messages through SMTP.
// For Gmail: turn on 2-Step Verification, then create an "App password"
// (Google Account > Security > App passwords) and paste the 16 letters in SMTP_PASS.
// Do NOT use your normal Gmail password here, and do not share this file publicly.
const MAIL_ENABLED   = true;                          // false = never send emails
const SMTP_HOST      = 'smtp.gmail.com';
const SMTP_PORT      = 465;                           // 465 with 'ssl'  |  587 with 'tls'
const SMTP_SECURE    = 'ssl';                         // 'ssl' or 'tls'
const SMTP_USER      = 'russhirang@gmail.com';         // the hotel's email address (the sender)
const SMTP_PASS      = 'yadq qnea nvfa wmeg';                            // <-- paste the Gmail App password here
const MAIL_FROM_NAME = 'Bella Vista Hotel';
// true = while you are setting up the email, the invoice page shows WHY an email could not be sent.
// Set it to false when everything works, so guests never see technical messages.
const MAIL_SHOW_ERRORS = true;