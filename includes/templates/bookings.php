<?php

global $role, $me, $page, $menus;

if ($role === 'user') {

    $rows = bookings(
        'b.user_id=?',
        [$me['id']]
    );

} elseif ($page === 'process') {

    $rows = bookings(
        "b.status IN ('Pending', 'Confirmed', 'Completed')
         AND b.total > COALESCE(
             (
                 SELECT SUM(amount)
                 FROM payments
                 WHERE booking_id=b.id
             ), 0
         )"
    );

} else {

    $rows = bookings();
}

?>

<h1>
    <?= h($menus[$role][$page]) ?>
</h1>

<?php if (!$rows): ?>

    <article>
        No bookings found.
    </article>

<?php endif; ?>

<?php foreach ($rows as $booking): ?>

    <?php

    $total = (float) $booking['total'];

    $paid = (float) $booking['paid'];

    $minimum = requiredDownPayment($total);

    $balance = max(
        0,
        round($total - $paid, 2)
    );

    $request = pendingPayment(
        $booking['id']
    );

    $pendingAmount = $request
        ? (float) $request['amount']
        : 0;

    ?>

    <article class="booking">

        <?php photos($booking['car_id']); ?>

        <div>

            <h2><?= h($booking['car']) ?></h2>

            <p>
                Plate Number:
                <?= h($booking['plate']) ?>
            </p>

            <p>
                Car Color:
                <?= h($booking['color']) ?>
            </p>

            <?php if ($role !== 'user'): ?>

                <p>
                    Customer:
                    <?= h($booking['customer']) ?>
                </p>

                <p>
                    Customer Email:
                    <?= h($booking['email']) ?>
                </p>

            <?php endif; ?>

            <p>
                Pickup Date:
                <?= h($booking['start_date']) ?>
            </p>

            <p>
                Return Date:
                <?= h($booking['end_date']) ?>
            </p>

            <!-- RENTAL STATUS -->

            <p class="status">

                <?= h(
                    $booking['status'] === 'Confirmed' &&
                    $booking['picked_up_at'] &&
                    !$booking['returned_at']

                    ? (
                        date('Y-m-d') > $booking['end_date']
                            ? 'Overdue'
                            : 'Ongoing'
                    )

                    : (
                        $booking['status'] === 'Confirmed' &&
                        $paid >= $minimum

                            ? 'Ready for Pickup'

                            : $booking['status']
                    )
                ) ?>

            </p>

            <!-- ACTUAL PICKUP AND RETURN -->

            <?php if ($booking['picked_up_at']): ?>

                <p>
                    Actual Pickup:
                    <?= h($booking['picked_up_at']) ?>
                </p>

            <?php endif; ?>

            <?php if ($booking['returned_at']): ?>

                <p>
                    Actual Return:
                    <?= h($booking['returned_at']) ?>
                </p>

            <?php endif; ?>

            <!-- ADMIN-ONLY RENTAL ACTIONS -->

            <?php if (
                $role === 'admin' &&
                $booking['status'] === 'Confirmed'
            ): ?>

                <?php if (
                    $booking['picked_up_at'] &&
                    !$booking['returned_at']
                ): ?>

                    <?php action(
                        'return',
                        $booking['id'],
                        'Confirm Vehicle Return'
                    ); ?>

                <?php elseif (
                    !$booking['picked_up_at'] &&
                    $paid >= $minimum &&
                    date('Y-m-d') >= $booking['start_date'] &&
                    date('Y-m-d') < $booking['end_date']
                ): ?>

                    <?php action(
                        'pickup',
                        $booking['id'],
                        'Confirm Vehicle Pickup'
                    ); ?>

                <?php endif; ?>

            <?php endif; ?>

            <!-- PAYMENT SUMMARY -->

            <div class="booking-payment-summary">

                <div class="checkout-summary">

                    <span>Total Rental Amount</span>

                    <strong>
                        <?= money($total) ?>
                    </strong>

                </div>

                <div class="checkout-summary">

                    <span>
                        Required Down Payment (50%)
                    </span>

                    <strong>
                        <?= money($minimum) ?>
                    </strong>

                </div>

                <div class="checkout-summary">

                    <span>Verified Amount Paid</span>

                    <strong>
                        <?= money($paid) ?>
                    </strong>

                </div>

                <?php if ($pendingAmount > 0): ?>

                    <div class="checkout-summary">

                        <span>
                            Payment Awaiting Verification
                        </span>

                        <strong>
                            <?= money($pendingAmount) ?>
                        </strong>

                    </div>

                <?php endif; ?>

                <div class="checkout-summary">

                    <span>Outstanding Balance</span>

                    <strong>
                        <?= money($balance) ?>
                    </strong>

                </div>

                <?php if ($pendingAmount > 0): ?>

                    <div class="checkout-summary">

                        <span>
                            Balance After Approval
                        </span>

                        <strong>
                            <?= money(
                                max(
                                    0,
                                    $balance - $pendingAmount
                                )
                            ) ?>
                        </strong>

                    </div>

                <?php endif; ?>

            </div>

            <!-- CUSTOMER PAYMENT -->

            <?php if ($role === 'user'): ?>

                <?php customerPaymentPanel($booking); ?>

            <?php endif; ?>

            <!-- CASHIER PAYMENT VERIFICATION -->

            <?php if (
                $role === 'cashier' &&
                $page === 'process'
            ): ?>

                <?php if (!cashierPaymentPanel($booking)): ?>

                    <div class="demo-payment">

                        <?php if ($paid < $minimum): ?>

                            <h3>Awaiting Payment</h3>

                            <p>
                                The customer must submit
                                a 50% down payment or
                                full payment.
                            </p>

                        <?php elseif ($balance > 0): ?>

                            <h3>
                                Awaiting Remaining Balance
                            </h3>

                            <p>
                                The reservation is confirmed.
                                Waiting for the remaining payment.
                            </p>

                        <?php else: ?>

                            <h3>Fully Paid</h3>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

                <?php if (
                    $booking['status'] === 'Pending'
                ): ?>

                    <?php action(
                        'cancel',
                        $booking['id'],
                        'Cancel Reservation'
                    ); ?>

                <?php endif; ?>

            <?php elseif (
                $booking['status'] === 'Pending'
            ): ?>

                <?php action(
                    'cancel',
                    $booking['id'],
                    'Cancel Reservation'
                ); ?>

            <?php elseif (
                $role === 'admin' &&
                $booking['status'] === 'Confirmed' &&
                !$booking['picked_up_at']
            ): ?>

                <?php if ($balance <= 0): ?>

                    <?php action(
                        'complete',
                        $booking['id'],
                        'Mark Completed'
                    ); ?>

                <?php else: ?>

                    <p>
                        Outstanding balance remains payable
                        after vehicle return.
                    </p>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    </article>

<?php endforeach; ?>