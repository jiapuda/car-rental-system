<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit;
}

function addRentalNotice(
    mixed $userId,
    mixed $bookingId,
    mixed $type,
    mixed $title,
    mixed $message,
    mixed $page
): void {
    q(
        'INSERT INTO notifications (
            user_id,
            booking_id,
            event_type,
            title,
            message,
            target_page
        ) VALUES (?, ?, ?, ?, ?, ?)',
        [
            $userId,
            $bookingId,
            $type,
            $title,
            $message,
            $page
        ]
    );
}

function notifyRentalStaff(
    mixed $role,
    mixed $bookingId,
    mixed $type,
    mixed $title,
    mixed $message,
    mixed $page
): void {
    foreach (
        q(
            'SELECT id FROM users WHERE role=? AND active=1',
            [$role]
        )->fetchAll() as $user
    ) {
        addRentalNotice(
            $user['id'],
            $bookingId,
            $type,
            $title,
            $message,
            $page
        );
    }
}

function bookingBellNotice(
    mixed $id,
    mixed $subject,
    mixed $receipt = null,
    mixed $amount = null,
    mixed $method = null
): bool {
    try {
        $b = bookings('b.id=?', [$id])[0] ?? null;

        if (!$b) {
            return false;
        }

        $car = $b['car'];
        $title = $subject;
        $message = $car . ' · ' . $b['start_date'] . ' to ' . $b['end_date'];
        $type = 'booking';

        if (strpos($subject, 'Payment Submitted for Verification') !== false) {
            $type = 'payment_pending';
            $title = 'Payment awaiting verification';
            $request = pendingPayment($id);

            if ($request) {
                notifyRentalStaff(
                    'cashier',
                    $id,
                    $type,
                    $title,
                    $car . ' · ' . money($request['amount']) . ' · ' . $request['method'],
                    'process'
                );
            }

            if (strpos($subject, 'Reservation received') === 0) {
                notifyRentalStaff(
                    'admin',
                    $id,
                    'reservation',
                    'New reservation',
                    $message,
                    'bookings'
                );
            }

        } elseif ($receipt !== null) {
            $type = 'payment_approved';
            $title = 'Payment approved';
            $message = $car . ' · ' . money($amount) . ' verified. Receipt #' . $receipt;

            if ((float) $b['paid'] >= (float) $b['total']) {
                $title = 'Ready for Pickup';
                $message .= ' · Fully paid.';

                notifyRentalStaff(
                    'admin',
                    $id,
                    'pickup_ready',
                    $title,
                    $car . ' · Pickup ' . $b['start_date'],
                    'bookings'
                );
            }

        } elseif ($subject === 'Reservation cancelled') {
            notifyRentalStaff(
                'admin',
                $id,
                'cancelled',
                $title,
                $message,
                'bookings'
            );

            notifyRentalStaff(
                'cashier',
                $id,
                'cancelled',
                $title,
                $message,
                'process'
            );
        }

        addRentalNotice(
            $b['user_id'],
            $id,
            $type,
            $title,
            $message,
            'bookings'
        );

        return true;

    } catch (Throwable $e) {
        error_log('Bell notification failed: ' . $e->getMessage());
        return false;
    }
}

function rejectedPaymentBellNotice(
    mixed $bookingId,
    mixed $reason
): void {
    try {
        $b = bookings('b.id=?', [$bookingId])[0] ?? null;

        if ($b) {
            addRentalNotice(
                $b['user_id'],
                $bookingId,
                'payment_rejected',
                'Payment rejected',
                $b['car'] . ' · ' . $reason,
                'bookings'
            );
        }

    } catch (Throwable $e) {
        error_log('Bell notification failed: ' . $e->getMessage());
    }
}