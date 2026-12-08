<?php

function bookings($where = '1=1', $args = [])
{
    return q(
        "SELECT b.*,
                c.name AS car,
                c.plate,
                c.color,
                u.name AS customer,
                u.email,
                COALESCE(
                    (
                        SELECT SUM(amount)
                        FROM payments
                        WHERE booking_id = b.id
                    ), 0
                ) AS paid
         FROM bookings b
         JOIN cars c ON c.id = b.car_id
         JOIN users u ON u.id = b.user_id
         WHERE $where
         ORDER BY b.id DESC",
        $args
    )->fetchAll();
}

/* VALIDATE RENTAL DATES */

function validateRentalDates(string $start, string $end): int
{
    foreach ([$start, $end] as $date) {

        if (!is_string($date)) {
            fail('Invalid rental date.');
        }

        $valid = DateTime::createFromFormat(
            '!Y-m-d',
            $date
        );

        if (!$valid || $valid->format('Y-m-d') !== $date) {
            fail('Please select valid rental dates.');
        }
    }

    if ($start < date('Y-m-d')) {
        fail('Pickup date cannot be in the past.');
    }

    if ($end <= $start) {
        fail('Return date must be after the pickup date.');
    }

    return (new DateTime($start))
        ->diff(new DateTime($end))
        ->days;
}

/* CHECK VEHICLE AVAILABILITY */

function isCarAvailable(int|string $carId, string $start, string $end, bool $lock = false): bool
{
    $sql = "SELECT id
            FROM bookings
            WHERE car_id = ?
            AND status IN ('Pending', 'Confirmed')
            AND ((start_date < ? AND end_date > ?)
                 OR (picked_up_at IS NOT NULL
                     AND returned_at IS NULL
                     AND end_date <= CURRENT_DATE))
            LIMIT 1";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $reserved = q(
        $sql,
        [$carId, $end, $start]
    )->fetchColumn();

    return $reserved === false;
}

/* CALCULATE RENTAL COST */

function rentalSummary(float|int|string $rate, int $days): array
{
    $total = round((float) $rate * $days, 2);

    if (
        !is_finite($total) ||
        $total <= 0 ||
        $total > 9999999999.99
    ) {
        fail('Rental total is outside the supported amount range.');
    }

    $down = ceil(round($total * 100) / 2) / 100;

    return [
        'days' => (int) $days,
        'rate' => (float) $rate,
        'total' => $total,
        'down' => $down,
        'balance' => round($total - $down, 2)
    ];
}

/* PROCESS CUSTOMER RESERVATION */

function handle_bookings(string $a): void
{
    global $db, $me, $role, $page, $emailSent;

    if ($a !== 'book') {
        return;
    }

    need('user');

    $carId = postId('id');
    $start = post('start');
    $end = post('end');

    if ($carId <= 0) {
        fail('Invalid vehicle selected.');
    }

    $days = validateRentalDates($start, $end);

    if (post('booking_reviewed') !== '1') {
        fail('Please review your reservation first.');
    }

    $db->beginTransaction();

    /* LOCK VEHICLE TO PREVENT DOUBLE BOOKINGS */

    $car = q(
        'SELECT * FROM cars
         WHERE id = ?
         AND active = 1
         FOR UPDATE',
        [$carId]
    )->fetch();

    if (!$car) {
        fail('This vehicle is no longer available.');
    }

    /* FINAL SERVER-SIDE AVAILABILITY CHECK */

    if (!isCarAvailable($carId, $start, $end, true)) {
        fail(
            'This vehicle is already reserved for the selected dates.'
        );
    }

    $summary = rentalSummary(
        $car['rate'],
        $days
    );

    /* CHECK IF PRICE CHANGED AFTER REVIEW */

    $reviewedTotal = post('reviewed_total');

    if (
        !is_numeric($reviewedTotal) ||
        abs((float) $reviewedTotal - $summary['total']) > 0.001
    ) {
        fail(
            'The rental price has changed. Please review your reservation again.'
        );
    }

    /* VALIDATE PAYMENT METHOD AND TYPE */

    $method = post('method');
    $type = post('payment_type');

    if (
        !in_array($method, ['GCash', 'Maya'], true) ||
        !in_array($type, ['down', 'full'], true)
    ) {
        fail('Select a valid payment type and method.');
    }

    /* CALCULATE PAYMENT AMOUNT */

    $amount = $type === 'down'
        ? $summary['down']
        : $summary['total'];

    if (
        $amount <= 0 ||
        !is_numeric(post('reviewed_amount')) ||
        abs((float) post('reviewed_amount') - $amount) > 0.001
    ) {
        fail('Payment amount changed. Please review again.');
    }

    /* SAVE RESERVATION */

    q(
        'INSERT INTO bookings
        (
            user_id,
            car_id,
            start_date,
            end_date,
            total,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?)',
        [
            $me['id'],
            $carId,
            $start,
            $end,
            $summary['total'],
            'Pending'
        ]
    );

    $newBookingId = (int) $db->lastInsertId();

    /* GENERATE PAYMENT REFERENCE */

    $reference = 'SIM-' .
        date('Ymd') .
        '-' .
        strtoupper(bin2hex(random_bytes(8)));

    /* SAVE INITIAL PAYMENT REQUEST */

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
            $newBookingId,
            $reference,
            $method,
            $amount
        ]
    );

    /* COMMIT RESERVATION AND PAYMENT REQUEST */

    $db->commit();

    /* EXISTING BOOKING EMAIL EVENT */

    $emailSent = emitBookingEvent(
        $newBookingId,
        'Reservation received - Payment Submitted for Verification'
    );

    $page = 'bookings';
}

/* READ CURRENT VERIFIED PAYMENTS WHILE BOOKING IS LOCKED */

function currentVerifiedPaymentTotal(
    int|string $bookingId
): float
{
    $amounts = q(
        'SELECT amount FROM payments
         WHERE booking_id = ?
         FOR UPDATE',
        [$bookingId]
    )->fetchAll(PDO::FETCH_COLUMN);

    $cents = 0;

    foreach ($amounts as $amount) {
        $cents += (int) round((float) $amount * 100);
    }

    return $cents / 100;
}