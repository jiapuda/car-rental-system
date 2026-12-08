<?php

if (
    realpath($_SERVER['SCRIPT_FILENAME'] ?? '')
    === __FILE__
) {
    http_response_code(403);
    exit;
}

/* ========================================
   SIMULATED PAYMENT SYSTEM
   GCASH AND MAYA
   NO ACTUAL MONEY TRANSFER
======================================== */


/* ========================================
   PAYMENT REQUEST FUNCTIONS
======================================== */

function pendingPayment(int|string $bookingId): array|false
{
    return q(
        "SELECT * FROM payment_requests
         WHERE booking_id = ?
         AND status = 'Pending'
         ORDER BY id DESC LIMIT 1",
        [$bookingId]
    )->fetch();
}


function latestPaymentRequest(int|string $bookingId): array|false
{
    return q(
        "SELECT * FROM payment_requests
         WHERE booking_id = ?
         ORDER BY id DESC LIMIT 1",
        [$bookingId]
    )->fetch();
}


/* ========================================
   REQUIRED DOWN PAYMENT
======================================== */

function requiredDownPayment(float|int|string $total): float
{
    return ceil(round($total * 100) / 2) / 100;
}


/* ========================================
   CALCULATE PAYMENT AMOUNT
======================================== */

function calculatePaymentAmount(
    float|int|string $total,
    float|int|string $paid,
    string $type
): float
{
    $balance = max(
        0,
        round($total - $paid, 2)
    );

    $minimum = requiredDownPayment($total);

    /* FULL PAYMENT OR REMAINING BALANCE */

    if ($type === 'full') {
        return $balance;
    }

    /* REQUIRED 50% DOWN PAYMENT */

    if ($type === 'down' && $paid < $minimum) {

        return round(
            min($balance, $minimum - $paid),
            2
        );
    }

    fail('Invalid payment type.');
}


/* ========================================
   PAYMENT EVENT HANDLER
======================================== */

function processSimulatedPayment(string $action): void
{
    global $db, $me, $page, $emailSent;

    if (!in_array($action, [
        'simulate_payment',
        'approve_payment',
        'reject_payment'
    ], true)) {
        return;
    }


    /* ========================================
       CUSTOMER CONFIRMS PAYMENT
    ======================================== */

    if ($action === 'simulate_payment') {

        need('user');

        $method = post('method');

        $type = post('payment_type');


        /* VALIDATE PAYMENT METHOD */

        if (!in_array($method, [
            'GCash',
            'Maya'
        ], true)) {
            fail('Invalid payment method.');
        }


        /* VALIDATE PAYMENT TYPE */

        if (!in_array($type, [
            'down',
            'full'
        ], true)) {
            fail('Please select a payment type.');
        }


        /* REQUIRE PAYMENT REVIEW */

        if (post('confirmed') !== '1') {
            fail('Please review and confirm your payment.');
        }


        /* START DATABASE TRANSACTION */

        $db->beginTransaction();


        /* VERIFY BOOKING OWNERSHIP */

        $booking = q(
            "SELECT * FROM bookings
             WHERE id = ?
             AND user_id = ?
             FOR UPDATE",
            [
                postId('id'),
                $me['id']
            ]
        )->fetch();


        /* VALIDATE BOOKING STATUS */

        if (!$booking || !in_array(
            $booking['status'],
            ['Pending', 'Confirmed', 'Completed'],
            true
        )) {
            fail('Invalid reservation.');
        }


        /* PREVENT DUPLICATE PAYMENT REQUESTS */

        if (pendingPayment($booking['id'])) {

            fail(
                'You already have a payment
                 awaiting verification.'
            );
        }


        /* GET VERIFIED PAYMENTS */

        $paid = currentVerifiedPaymentTotal(
            $booking['id']
        );


        /* CALCULATE PAYMENT AMOUNT */

        $amount = calculatePaymentAmount(
            (float) $booking['total'],
            $paid,
            $type
        );

        if ($amount <= 0) {
            fail('This reservation is fully paid.');
        }


        /* CHECK REVIEWED PAYMENT AMOUNT */

        if (
            !is_numeric(post('reviewed_amount')) ||
            abs(
                (float) post('reviewed_amount') - $amount
            ) > 0.001
        ) {

            fail(
                'The payment amount has changed.
                 Please refresh and review it again.'
            );
        }


        /* GENERATE UNIQUE PAYMENT REFERENCE */

        $reference = 'SIM-' .
            date('Ymd') . '-' .
            strtoupper(
                bin2hex(random_bytes(8))
            );


        /* SAVE PAYMENT REQUEST */

        q(
            "INSERT INTO payment_requests
             (
                 booking_id,
                 reference_no,
                 method,
                 amount,
                 status
             )
             VALUES (?, ?, ?, ?, 'Pending')",
            [
                $booking['id'],
                $reference,
                $method,
                $amount
            ]
        );


        /* SAVE DATABASE CHANGES */

        $db->commit();


        /* PAYMENT SUBMITTED EMAIL EVENT */

        $emailSent = emitBookingEvent(
            $booking['id'],
            'Payment Submitted for Verification'
        );


        /* REDIRECT TO MY BOOKINGS */

        $page = 'bookings';

        return;
    }


    /* ========================================
       CASHIER PAYMENT REVIEW
    ======================================== */

    need('cashier');

    $db->beginTransaction();


    /* RETRIEVE PAYMENT REQUEST */

    $request = q(
        "SELECT * FROM payment_requests
         WHERE id = ?",
        [postId('id')]
    )->fetch();

    if (!$request) {
        fail('Payment request not found.');
    }


    /* LOCK BOOKING RECORD */

    $booking = q(
        "SELECT * FROM bookings
         WHERE id = ?
         FOR UPDATE",
        [$request['booking_id']]
    )->fetch();

    if (!$booking) {
        fail('Reservation not found.');
    }


    /* LOCK PAYMENT REQUEST */

    $request = q(
        "SELECT * FROM payment_requests
         WHERE id = ?
         FOR UPDATE",
        [$request['id']]
    )->fetch();


    /* PREVENT DUPLICATE APPROVAL OR REJECTION */

    if (
        !$request ||
        $request['status'] !== 'Pending'
    ) {
        fail('This payment was already reviewed.');
    }


    /* ========================================
       REJECT PAYMENT
    ======================================== */

    if ($action === 'reject_payment') {

        $reason = trim(post('reason'));


        /* VALIDATE REJECTION REASON */

        if ($reason === '') {
            fail('Please enter a rejection reason.');
        }

        if (strlen($reason) > 255) {
            fail('Rejection reason is too long.');
        }


        /* UPDATE PAYMENT REQUEST */

        q(
            "UPDATE payment_requests
             SET status = 'Rejected',
                 cashier_id = ?,
                 rejection_reason = ?,
                 reviewed_at = NOW()
             WHERE id = ?",
            [
                $me['id'],
                $reason,
                $request['id']
            ]
        );


        /* SAVE DATABASE CHANGES */

        $db->commit();


        /* EXISTING PAYMENT REJECTION EVENT */

        global $events;

        $events->emit(
            'payment.rejected',
            $booking['id'],
            $reason
        );


        /* RETRIEVE CUSTOMER INFORMATION */

        $customer = q(
            "SELECT name, email
             FROM users
             WHERE id = ?",
            [$booking['user_id']]
        )->fetch();


        /* PAYMENT REJECTION EMAIL EVENT */

        $emailSent = emitEmailEvent(

            $customer['email'],

            'Payment Request Rejected',

            '<h2>Payment Rejected</h2>

             <p>Hello ' .
                h($customer['name']) .
             '!</p>

             <p>Reference: ' .
                h($request['reference_no']) .
             '</p>

             <p>Reason: ' .
                h($reason) .
             '</p>

             <p>You may submit another payment request.</p>

             <p>Simulated transaction.</p>'

        );


        /* REDIRECT TO PROCESS PAYMENTS */

        $page = 'process';

        return;
    }


    /* ========================================
       APPROVE PAYMENT
    ======================================== */


    /* VALIDATE BOOKING STATUS */

    if (!in_array(
        $booking['status'],
        ['Pending', 'Confirmed', 'Completed'],
        true
    )) {
        fail('This reservation cannot be paid.');
    }


    /* VALIDATE PAYMENT METHOD

       MariBank is retained here only to support
       previous payment requests.

       New customer payments use GCash and Maya.
    */

    if (!in_array(
        $request['method'],
        ['GCash', 'Maya', 'MariBank'],
        true
    )) {

        fail(
            'Unsupported payment method.
             Please reject this request.'
        );
    }


    /* GET TOTAL VERIFIED PAYMENTS */

    $paid = currentVerifiedPaymentTotal(
        $booking['id']
    );


    /* CALCULATE RENTAL PAYMENT DETAILS */

    $total = (float) $booking['total'];

    $balance = round(
        $total - $paid,
        2
    );

    $amount = round(
        (float) $request['amount'],
        2
    );

    $minimum = requiredDownPayment($total);

    $required = max(
        0,
        round($minimum - $paid, 2)
    );


    /* PREVENT INVALID PAYMENT AMOUNTS */

    if (
        $amount <= 0 ||
        $amount > $balance
    ) {
        fail('Invalid payment amount.');
    }


    /* ACCEPT REQUIRED DOWN PAYMENT */

    $validDownPayment =
        $required > 0 &&
        abs($amount - $required) < 0.001;


    /* ACCEPT FULL PAYMENT OR REMAINING BALANCE */

    $validFullPayment =
        abs($amount - $balance) < 0.001;


    /* VALIDATE PAYMENT RULES */

    if (
        !$validDownPayment &&
        !$validFullPayment
    ) {

        fail(
            'Payment must cover the required
             down payment or full balance.'
        );
    }


    /* CALCULATE NEW VERIFIED TOTAL */

    $newPaid = round(
        $paid + $amount,
        2
    );


    /* ENFORCE MINIMUM 50% PAYMENT */

    if ($newPaid < $minimum) {
        fail('The required 50% payment is not met.');
    }


    /* ========================================
       RECORD VERIFIED PAYMENT
    ======================================== */

    q(
        "INSERT INTO payments
         (
             booking_id,
             cashier_id,
             amount,
             method,
             is_simulated
         )
         VALUES (?, ?, ?, ?, 1)",
        [
            $booking['id'],
            $me['id'],
            $amount,
            $request['method']
        ]
    );


    /* GET PAYMENT RECEIPT ID */

    $receiptId = (int) $db->lastInsertId();


    /* UPDATE PAYMENT REQUEST STATUS */

    q(
        "UPDATE payment_requests
         SET status = 'Approved',
             cashier_id = ?,
             reviewed_at = NOW()
         WHERE id = ?",
        [
            $me['id'],
            $request['id']
        ]
    );


    /* CONFIRM RESERVATION

       Only Pending reservations become Confirmed.

       Completed rentals remain Completed even
       when their remaining balance is paid.
    */

    q(
        "UPDATE bookings
         SET status = 'Confirmed'
         WHERE id = ? AND status = 'Pending'",
        [$booking['id']]
    );


    /* SAVE ALL DATABASE CHANGES */

    $db->commit();


    /* ========================================
       PAYMENT NOTIFICATION EVENT
    ======================================== */

    if ($newPaid >= $total) {

        $subject = $paid < $minimum

            ? 'Full Payment Approved - Booking Confirmed'

            : 'Remaining Balance Paid';

    } else {

        $subject =
            'Down Payment Approved - Booking Confirmed';
    }


    /* SEND PAYMENT CONFIRMATION AND RECEIPT */

    $emailSent = emitBookingEvent(
        $booking['id'],
        $subject,
        $receiptId,
        $amount,
        $request['method'] . ' (Simulation)'
    );


    /* REDIRECT TO CASHIER PAYMENT PAGE */

    $page = 'process';
}


/* ========================================
   CUSTOMER PAYMENT INTERFACE
======================================== */

function customerPaymentPanel(array $booking): void
{
    /* CHECK BOOKING STATUS */

    if (!in_array(
        $booking['status'],
        ['Pending', 'Confirmed', 'Completed'],
        true
    )) {
        return;
    }


    /* GET BOOKING PAYMENT DETAILS */

    $id = (int) $booking['id'];

    $total = (float) $booking['total'];

    $paid = (float) $booking['paid'];

    $balance = max(
        0,
        round($total - $paid, 2)
    );

    $minimum = requiredDownPayment($total);

    $required = max(
        0,
        round($minimum - $paid, 2)
    );


    echo '<div class="demo-payment">';


    /* ========================================
       OUTSTANDING BALANCE REMINDER
    ======================================== */

    if (
        $booking['status'] === 'Completed' &&
        $balance > 0
    ) {

        echo '<p>Vehicle returned. Please settle your outstanding rental balance.</p>';
    }


    /* ========================================
       FULLY PAID STATUS
    ======================================== */

    if ($balance <= 0) {

        echo '

            <h3>Fully Paid</h3>

            <p>
                Your rental payment is complete.
            </p>

            </div>

        ';

        return;
    }


    /* RETRIEVE LATEST PAYMENT REQUEST */

    $request = latestPaymentRequest($id);


    /* ========================================
       PENDING PAYMENT VERIFICATION
    ======================================== */

    if (
        $request &&
        $request['status'] === 'Pending'
    ) {

        echo '<h3>Pending Payment Verification</h3>';

        echo '<p>Reference Number: ' .
            h($request['reference_no']) .
            '</p>';

        echo '<p>Payment Method: ' .
            h($request['method']) .
            '</p>';

        echo '<p>Payment Submitted:</p>';

        echo '<div class="demo-amount">' .
            money($request['amount']) .
            '</div>';

        echo '

            <p>
                Your payment request has been submitted.
                Please wait for cashier verification.
            </p>

            </div>

        ';

        return;
    }


    /* ========================================
       PREVIOUS REJECTED REQUEST
    ======================================== */

    if (
        $request &&
        $request['status'] === 'Rejected'
    ) {

        echo '

            <p class="demo-rejected">
                Previous payment request rejected.
            </p>

        ';

        echo '<p>Reason: ' .
            h($request['rejection_reason']) .
            '</p>';
    }


    /* DEFAULT PAYMENT TYPE */

    $defaultType = $required > 0
        ? 'down'
        : 'full';


    /* DEFAULT PAYMENT AMOUNT */

    $defaultAmount = $required > 0
        ? $required
        : $balance;

    ?>

    <!-- =====================================
         CUSTOMER PAYMENT CHECKOUT
    ====================================== -->

    <h3>Rental Payment</h3>

    <div
        class="payment-checkout"
        data-payment-checkout
        data-total="<?= h($total) ?>"
        data-balance="<?= h($balance) ?>"
        data-down="<?= h($required) ?>"
    >

        <div class="checkout-summary">

            <span>Outstanding Balance</span>

            <strong>
                <?= money($balance) ?>
            </strong>

        </div>

        <?php form('simulate_payment'); ?>

        <input
            type="hidden"
            name="id"
            value="<?= $id ?>"
        >

        <input
            type="hidden"
            name="confirmed"
            value="0"
            data-payment-confirmed
        >

        <input
            type="hidden"
            name="reviewed_amount"
            value="<?= h($defaultAmount) ?>"
            data-reviewed-amount
        >


        <!-- =====================================
             PAYMENT SELECTION
        ====================================== -->

        <div data-payment-selection>

            <h4 class="payment-heading">
                Select Payment Type
            </h4>

            <div class="payment-type-grid">


                <!-- REQUIRED DOWN PAYMENT -->

                <?php if ($required > 0): ?>

                    <label class="payment-choice">

                        <input
                            type="radio"
                            name="payment_type"
                            value="down"
                            checked
                        >

                        <span>

                            <strong>
                                Down Payment (50%)
                            </strong>

                            <small>
                                Pay the remaining balance later.
                            </small>

                            <b>
                                <?= money($required) ?>
                            </b>

                        </span>

                    </label>

                <?php endif; ?>


                <!-- FULL PAYMENT OR REMAINING BALANCE -->

                <label class="payment-choice">

                    <input
                        type="radio"
                        name="payment_type"
                        value="full"
                        <?= $defaultType === 'full'
                            ? 'checked'
                            : '' ?>
                    >

                    <span>

                        <strong>

                            <?= $paid > 0
                                ? 'Remaining Balance'
                                : 'Full Payment (100%)' ?>

                        </strong>

                        <small>
                            Settle your outstanding balance.
                        </small>

                        <b>
                            <?= money($balance) ?>
                        </b>

                    </span>

                </label>

            </div>


            <!-- =====================================
                 PAYMENT METHOD SELECTION
            ====================================== -->

            <h4 class="payment-heading">
                Select Payment Method
            </h4>

            <div class="payment-method-grid">

                <?php foreach (
                    ['GCash', 'Maya'] as $method
                ): ?>

                    <label class="payment-choice method-choice">

                        <input
                            type="radio"
                            name="method"
                            value="<?= h($method) ?>"
                            required
                        >

                        <span>

                            <strong class="payment-brand">
                                <?= h($method) ?>
                            </strong>

                            <small>
                                Digital Payment
                            </small>

                        </span>

                    </label>

                <?php endforeach; ?>

            </div>


            <!-- PAYMENT AMOUNT -->

            <div class="checkout-summary">

                <span>Amount to Pay</span>

                <strong data-payment-amount>
                    <?= money($defaultAmount) ?>
                </strong>

            </div>


            <!-- CONTINUE TO REVIEW -->

            <button
                type="button"
                data-review-payment
                disabled
            >
                Continue to Payment
            </button>

        </div>


        <!-- =====================================
             REVIEW PAYMENT WINDOW
        ====================================== -->

        <div data-payment-review hidden>

            <h3>Review Payment</h3>

            <div class="checkout-summary">

                <span>Payment Type</span>

                <strong data-review-type></strong>

            </div>

            <div class="checkout-summary">

                <span>Payment Method</span>

                <strong data-review-method></strong>

            </div>

            <div class="checkout-summary">

                <span>Payment Amount</span>

                <strong data-review-amount></strong>

            </div>

            <div class="checkout-summary">

                <span>Balance After Approval</span>

                <strong data-review-balance></strong>

            </div>

            <p>
                Confirm your payment details before
                submitting them for cashier verification.
            </p>


            <!-- CONFIRM PAYMENT -->

            <button
                type="submit"
                data-confirm-payment
            >
                Confirm Payment
            </button>


            <!-- RETURN TO PAYMENT SELECTION -->

            <button
                type="button"
                class="payment-back-button"
                data-back-payment
            >
                Go Back
            </button>

        </div>

        </form>


        <!-- SIMULATION DISCLOSURE -->

        <p class="payment-footnote">
            Simulated payment · No actual money transfer
        </p>

    </div>

    </div>

    <?php
}


/* ========================================
   CASHIER PAYMENT INTERFACE
======================================== */

function cashierPaymentPanel(array $booking): bool
{
    /* GET PENDING PAYMENT REQUEST */

    $request = pendingPayment($booking['id']);

    if (!$request) {
        return false;
    }


    /* GET PAYMENT DETAILS */

    $total = (float) $booking['total'];

    $paid = (float) $booking['paid'];

    $amount = (float) $request['amount'];

    $balance = max(
        0,
        round($total - $paid, 2)
    );

    $afterApproval = max(
        0,
        round($balance - $amount, 2)
    );

    $minimum = requiredDownPayment($total);


    /* DETERMINE PAYMENT TYPE */

    if ($paid >= $minimum) {

        $type = 'Remaining Balance';

    } elseif ($afterApproval <= 0) {

        $type = 'Full Payment (100%)';

    } else {

        $type = 'Down Payment (50%)';
    }

    ?>

    <!-- =====================================
         CASHIER PAYMENT VERIFICATION PANEL
    ====================================== -->

    <div class="demo-payment">

        <h3>Payment Verification</h3>

        <p>
            Reference Number:
            <?= h($request['reference_no']) ?>
        </p>


        <!-- PAYMENT TYPE -->

        <div class="checkout-summary">

            <span>Payment Type</span>

            <strong>
                <?= h($type) ?>
            </strong>

        </div>


        <!-- PAYMENT METHOD -->

        <div class="checkout-summary">

            <span>Payment Method</span>

            <strong>
                <?= h($request['method']) ?>
            </strong>

        </div>


        <!-- TOTAL RENTAL AMOUNT -->

        <div class="checkout-summary">

            <span>Total Rental Amount</span>

            <strong>
                <?= money($total) ?>
            </strong>

        </div>


        <!-- VERIFIED PAYMENTS -->

        <div class="checkout-summary">

            <span>Verified Amount Paid</span>

            <strong>
                <?= money($paid) ?>
            </strong>

        </div>


        <!-- PENDING PAYMENT -->

        <div class="checkout-summary">

            <span>Payment Awaiting Verification</span>

            <strong>
                <?= money($amount) ?>
            </strong>

        </div>


        <!-- REMAINING BALANCE -->

        <div class="checkout-summary">

            <span>Balance After Approval</span>

            <strong>
                <?= money($afterApproval) ?>
            </strong>

        </div>


        <!-- PAYMENT STATUS -->

        <p class="status">
            Pending Verification
        </p>


        <!-- =====================================
             CASHIER PAYMENT ACTIONS
        ====================================== -->

        <div class="cashier-payment-actions">


            <!-- APPROVE PAYMENT -->

            <?php if (in_array(
                $request['method'],
                ['GCash', 'Maya', 'MariBank'],
                true
            )): ?>

                <?php form('approve_payment'); ?>

                <input
                    type="hidden"
                    name="id"
                    value="<?= h($request['id']) ?>"
                >

                <button type="submit">
                    Approve Payment
                </button>

                </form>

            <?php endif; ?>


            <!-- REJECT PAYMENT -->

            <button
                type="button"
                class="demo-reject-button"
                data-show-rejection
            >
                Reject Payment
            </button>

        </div>


        <!-- =====================================
             PAYMENT REJECTION PANEL
        ====================================== -->

        <div data-rejection-panel hidden>

            <?php form('reject_payment'); ?>

            <input
                type="hidden"
                name="id"
                value="<?= h($request['id']) ?>"
            >


            <!-- REJECTION REASON -->

            <label>

                Rejection Reason

                <input
                    type="text"
                    name="reason"
                    maxlength="255"
                    placeholder="Enter rejection reason"
                    required
                >

            </label>


            <!-- CONFIRM REJECTION -->

            <button
                type="submit"
                class="demo-reject-button"
            >
                Confirm Rejection
            </button>


            <!-- CANCEL REJECTION -->

            <button
                type="button"
                class="payment-back-button"
                data-hide-rejection
            >
                Cancel
            </button>

            </form>

        </div>


        <!-- SIMULATION DISCLOSURE -->

        <p class="payment-footnote">
            Simulated transaction
        </p>

    </div>

    <?php

    return true;
}