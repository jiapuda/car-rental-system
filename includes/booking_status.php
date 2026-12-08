<?php

function handle_booking_status(string $a): void {
    global $db, $me, $role, $page, $emailSent;

    /* CANCEL OR COMPLETE BOOKING */

    if (
        $a === 'cancel' ||
        $a === 'complete' ||
        $a === 'pickup' ||
        $a === 'return'
    ) {

        need(['admin', 'user', 'cashier']);

        /* ADMIN-ONLY RENTAL OPERATIONS */

        if ($a === 'pickup' || $a === 'return') {
            need('admin');
        }

        $bookingId = postId('id');

        $db->beginTransaction();

        // Serialize vehicle release with reservations
        // and other vehicle releases.

        $carId = q(
            'SELECT car_id FROM bookings WHERE id=?',
            [$bookingId]
        )->fetchColumn();

        if (!$carId) {
            fail('Reservation not found.');
        }

        q(
            'SELECT id FROM cars WHERE id=? FOR UPDATE',
            [$carId]
        )->fetch();

        $booking = q(
            'SELECT * FROM bookings
             WHERE id=? FOR UPDATE',
            [$bookingId]
        )->fetch();

        if (
            !$booking ||
            (
                $role === 'user' &&
                $booking['user_id'] != $me['id']
            )
        ) {
            fail('Access denied.');
        }

        $paid = currentVerifiedPaymentTotal($booking['id']);

        /* VEHICLE PICKUP AND RETURN */

        if ($a === 'pickup' || $a === 'return') {

            need('admin');

            if (
                $booking['status'] !== 'Confirmed'
            ) {
                fail('A confirmed reservation is required.');
            }

            /* CONFIRM VEHICLE PICKUP */

            if ($a === 'pickup') {

                if ($paid < requiredDownPayment($booking['total'])) {
                    fail('Verified 50% down payment is required.');
                }

                if (
                    $booking['picked_up_at'] ||
                    $booking['returned_at'] ||
                    date('Y-m-d') < $booking['start_date'] ||
                    date('Y-m-d') >= $booking['end_date']
                ) {
                    fail(
                        'Pickup is not allowed for this reservation today.'
                    );
                }

                /* CHECK PREVIOUS VEHICLE RELEASE */

                if (
                    q(
                        "SELECT id FROM bookings
                         WHERE car_id=?
                         AND id<>?
                         AND status='Confirmed'
                         AND picked_up_at IS NOT NULL
                         AND returned_at IS NULL
                         LIMIT 1 FOR UPDATE",
                        [$carId, $booking['id']]
                    )->fetchColumn()
                ) {
                    fail(
                        'This vehicle has not yet been returned by another customer.'
                    );
                }

                q(
                    'UPDATE bookings
                     SET picked_up_at=?, picked_up_by=?
                     WHERE id=?',
                    [
                        date('Y-m-d H:i:s'),
                        $me['id'],
                        $booking['id']
                    ]
                );

            } else {

                /* CONFIRM VEHICLE RETURN */

                if (
                    !$booking['picked_up_at'] ||
                    $booking['returned_at']
                ) {
                    fail(
                        'Record pickup before returning the vehicle.'
                    );
                }

                q(
                    "UPDATE bookings
                     SET returned_at=?,
                         returned_by=?,
                         status='Completed'
                     WHERE id=?",
                    [
                        date('Y-m-d H:i:s'),
                        $me['id'],
                        $booking['id']
                    ]
                );

            }

            $db->commit();

            $emailSent = emitBookingEvent(
                $booking['id'],
                $a === 'pickup'
                    ? 'Vehicle picked up'
                    : 'Vehicle returned - Rental completed'
            );

            /* OUTSTANDING BALANCE REMINDER */

            if ($a === 'return' && $paid < $booking['total']) {

                $customer = q(
                    'SELECT name, email FROM users WHERE id=?',
                    [$booking['user_id']]
                )->fetch();

                if ($customer) {

                    emitEmailEvent(
                        $customer['email'],
                        'Outstanding Rental Balance',
                        '<p>Your vehicle has been returned. 
                        Please settle your remaining balance of ' .
                        h(money($booking['total'] - $paid)) .
                        ' through My Bookings.</p>'
                    );

                }

            }

            $page = 'bookings';

            return;
        }

        /* CANCEL RESERVATION */

        if (
            $a === 'cancel' &&
            $booking['status'] === 'Pending' &&
            $paid == 0
        ) {

            q(
                "UPDATE bookings
                 SET status='Cancelled'
                 WHERE id=?",
                [$booking['id']]
            );

        } elseif (
            $a === 'complete' &&
            $role === 'admin' &&
            $booking['status'] === 'Confirmed' &&
            $paid >= $booking['total'] &&
            $booking['end_date'] <= date('Y-m-d') &&
            !$booking['picked_up_at']
        ) {

            /* EXISTING ADMIN COMPLETION FUNCTION */

            q(
                "UPDATE bookings
                 SET status='Completed'
                 WHERE id=?",
                [$booking['id']]
            );

        } else {

            fail(
                'Action is not allowed for this booking.'
            );

        }

        /* REJECT PENDING PAYMENT IF CANCELLED */

        if ($a === 'cancel') {

            q(
                "UPDATE payment_requests
                 SET status='Rejected',
                     rejection_reason='Reservation cancelled',
                     reviewed_at=NOW()
                 WHERE booking_id=?
                 AND status='Pending'",
                [$booking['id']]
            );

        }

        $db->commit();

        /* SEND EMAIL NOTIFICATION */

        $emailSent = emitBookingEvent(
            $booking['id'],
            $a === 'cancel'
                ? 'Reservation cancelled'
                : 'Rental completed'
        );

    }
}