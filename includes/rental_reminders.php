<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit;
}

function getRentalReminderType(string $endDate): ?string
{
    $today = date('Y-m-d');

    $tomorrow = date(
        'Y-m-d',
        strtotime('+1 day')
    );

    if ($endDate < $today) {
        return 'rental.overdue';
    }

    if ($endDate === $today) {
        return 'rental.return_due';
    }

    if ($endDate === $tomorrow) {
        return 'rental.upcoming_return';
    }

    return null;
}

function getRentalReminderDetails(
    array $booking,
    string $type
): ?array
{
    $car = $booking['car'];

    $returnDate = date(
        'F j, Y',
        strtotime($booking['end_date'])
    );

    if ($type === 'rental.upcoming_return') {

        return [
            'title' => 'Upcoming Return',
            'message' =>
                'Your ' . $car .
                ' is scheduled for return tomorrow, ' .
                $returnDate . '.'
        ];

    }

    if ($type === 'rental.return_due') {

        return [
            'title' => 'Return Due Today',
            'message' =>
                'Your ' . $car .
                ' is scheduled for return today, ' .
                $returnDate . '.'
        ];

    }

    if ($type === 'rental.overdue') {

        return [
            'title' => 'Vehicle Overdue',
            'message' =>
                'Your ' . $car .
                ' has passed its scheduled return date of ' .
                $returnDate .
                '. Please arrange its return.'
        ];

    }

    return null;
}

function saveRentalReminderNotice(
    array $booking,
    string $type,
    array $details
): bool {

    if ((int) $booking['customer_active'] === 1) {

        addRentalNotice(
            $booking['user_id'],
            $booking['id'],
            $type,
            $details['title'],
            $details['message'],
            'bookings'
        );

    }

    if (
        $type === 'rental.return_due' ||
        $type === 'rental.overdue'
    ) {

        $message =
            $booking['car'] .
            ' · Plate: ' . $booking['plate'] .
            ' · Customer: ' . $booking['customer'] .
            ' · Return date: ' . $booking['end_date'];

        notifyRentalStaff(
            'admin',
            $booking['id'],
            $type,
            $details['title'],
            $message,
            'bookings'
        );

    }

    return true;
}

function sendRentalReminderEmail(
    array $booking,
    string $type,
    array $details
): bool {
    if ((int) $booking['customer_active'] !== 1) {
        return false;
    }

    $body = '
        <p>Hello ' . h($booking['customer']) . '!</p>

        <h2 style="color:#ffd700;">
            ' . h($details['title']) . '
        </h2>

        <p>' . h($details['message']) . '</p>

        <div style="
            background:#222222;
            padding:20px;
            border-radius:10px;
        ">

            <p>
                <strong>Car Model:</strong>
                ' . h($booking['car']) . '
            </p>

            <p>
                <strong>Plate Number:</strong>
                ' . h($booking['plate']) . '
            </p>

            <p>
                <strong>Pickup Date:</strong>
                ' . h($booking['start_date']) . '
            </p>

            <p>
                <strong>Scheduled Return:</strong>
                ' . h($booking['end_date']) . '
            </p>

        </div>

        <p>
            Please check My Bookings for your
            current rental information.
        </p>

        <p>
            Thank you for choosing our
            Car Rental System!
        </p>
    ';

    return notifyEmail(
        $booking['email'],
        $details['title'],
        $body
    );
}

function logRentalReminderActivity(
    array $booking,
    string $type,
    array $details,
    string $status
): void {
    global $events;

    try {

        $actor = [
            'id' => null,
            'name' => 'System',
            'role' => 'system'
        ];

        $description =
            $details['title'] .
            ' - ' . $booking['car'] .
            ' (' . $booking['plate'] . ')';

        $events->emit(
            'activity.recorded',
            $actor,
            $type,
            $description,
            $status
        );

    } catch (Throwable $e) {

        error_log(
            'Rental reminder activity failed: ' .
            $e->getMessage()
        );

    }
}

function processRentalReminder(
    int|string $bookingId
): bool
{
    global $db, $events;

    $booking = null;
    $type = null;
    $details = null;
    $reminderId = null;

    try {

        $db->beginTransaction();

        $booking = q(
            "SELECT
                b.*,
                c.name AS car,
                c.plate,
                u.name AS customer,
                u.email,
                u.active AS customer_active

             FROM bookings b

             INNER JOIN cars c
                ON c.id = b.car_id

             INNER JOIN users u
                ON u.id = b.user_id

             WHERE b.id = ?
             AND b.status = 'Confirmed'
             AND b.picked_up_at IS NOT NULL
             AND b.returned_at IS NULL

             FOR UPDATE",

            [$bookingId]

        )->fetch();

        if (!$booking) {

            $db->rollBack();

            return false;

        }

        $type = getRentalReminderType(
            $booking['end_date']
        );

        if ($type === null) {

            $db->rollBack();

            return false;

        }

        $details = getRentalReminderDetails(
            $booking,
            $type
        );

        $today = date('Y-m-d');

        $existing = q(
            "SELECT id
             FROM rental_reminders
             WHERE booking_id = ?
             AND reminder_type = ?
             AND reminder_date = ?
             LIMIT 1",

            [
                $booking['id'],
                $type,
                $today
            ]

        )->fetchColumn();

        if ($existing) {

            $db->rollBack();

            return false;

        }

        q(
            "INSERT INTO rental_reminders
            (
                booking_id,
                reminder_type,
                reminder_date,
                email_status,
                created_at
            )
            VALUES (?, ?, ?, 'Pending', ?)",

            [
                $booking['id'],
                $type,
                $today,
                date('Y-m-d H:i:s')
            ]
        );

        $reminderId = $db->lastInsertId();

        $results = $events->emit(
            $type,
            $booking,
            $type,
            $details
        );

        if (($results[0] ?? false) !== true) {

            throw new RuntimeException(
                'Rental notification could not be saved.'
            );

        }

        $db->commit();

    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        error_log(
            'Rental reminder failed: ' .
            $e->getMessage()
        );

        if ($booking && $type && $details) {

            logRentalReminderActivity(
                $booking,
                $type,
                $details,
                'Failed'
            );

        }

        return false;

    }

    $emailSent = false;

    try {

        $results = $events->emit(
            'rental.reminder_email',
            $booking,
            $type,
            $details
        );

        $emailSent =
            ($results[0] ?? false) === true;

    } catch (Throwable $e) {

        error_log(
            'Rental reminder email failed: ' .
            $e->getMessage()
        );

    }

    try {

        q(
            "UPDATE rental_reminders
             SET email_status = ?
             WHERE id = ?",

            [
                $emailSent ? 'Sent' : 'Failed',
                $reminderId
            ]
        );

    } catch (Throwable $e) {

        error_log(
            'Reminder email status update failed: ' .
            $e->getMessage()
        );

    }

    logRentalReminderActivity(
        $booking,
        $type,
        $details,
        'Success'
    );

    if (!$emailSent) {

        logRentalReminderActivity(
            $booking,
            'rental.reminder_email',
            [
                'title' => 'Reminder email not sent'
            ],
            'Failed'
        );

    }

    return true;
}

function checkRentalReminders()
{
    try {

        $today = date('Y-m-d');

        $tomorrow = date(
            'Y-m-d',
            strtotime('+1 day')
        );

        $bookings = q(
            "SELECT b.id
             FROM bookings b

             WHERE b.status = 'Confirmed'
             AND b.picked_up_at IS NOT NULL
             AND b.returned_at IS NULL
             AND b.end_date <= ?

             AND NOT EXISTS (

                SELECT 1
                FROM rental_reminders r

                WHERE r.booking_id = b.id
                AND r.reminder_date = ?

                AND r.reminder_type = CASE

                    WHEN b.end_date < ?
                        THEN 'rental.overdue'

                    WHEN b.end_date = ?
                        THEN 'rental.return_due'

                    ELSE 'rental.upcoming_return'

                END

             )

             ORDER BY b.end_date ASC
             LIMIT 10",

            [
                $tomorrow,
                $today,
                $today,
                $today
            ]

        )->fetchAll();

        foreach ($bookings as $booking) {

            processRentalReminder(
                $booking['id']
            );

        }

    } catch (Throwable $e) {

        error_log(
            'Automatic rental check failed: ' .
            $e->getMessage()
        );

    }
}

function registerRentalReminderEvents()
{
    global $events;

    $events->on(
        'rental.upcoming_return',
        'saveRentalReminderNotice'
    );

    $events->on(
        'rental.return_due',
        'saveRentalReminderNotice'
    );

    $events->on(
        'rental.overdue',
        'saveRentalReminderNotice'
    );

    $events->on(
        'rental.reminder_email',
        'sendRentalReminderEmail'
    );

}