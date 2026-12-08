<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/mailer.php';

function notifyEmail(
    mixed $email,
    mixed $subject,
    mixed $body
): bool {
    try {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        return sendEmail($email, $subject, $body);

    } catch (Throwable $e) {
        error_log(
            'Email notification failed: ' . $e->getMessage()
        );

        return false;
    }
}

function bookingEmail(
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

        $body = '
            <p>Hello ' . h($b['customer']) . '!</p>

            <h2 style="color:#ffd700;">
                ' . h($subject) . '
            </h2>
        ';

        $details = [
            'Car Model' => $b['car'],
            'Plate Number' => $b['plate'],
            'Car Color' => $b['color'],
            'Pickup Date' => $b['start_date'],
            'Return Date' => $b['end_date'],
            'Booking Status' => $b['status'],
            'Total Rental Fee' => money($b['total']),
            'Amount Paid' => money($b['paid']),
            'Remaining Balance' => money(
                $b['total'] - $b['paid']
            )
        ];

        if (!empty($b['picked_up_at'])) {
            $details['Actual Pickup'] = $b['picked_up_at'];
        }

        if (!empty($b['returned_at'])) {
            $details['Actual Return'] = $b['returned_at'];
        }

        $body .= '
            <div style="
                background:#222222;
                padding:20px;
                border-radius:10px;
            ">
        ';

        foreach ($details as $label => $value) {
            $body .= '
                <p>
                    <strong>' . h($label) . ':</strong>
                    ' . h($value) . '
                </p>
            ';
        }

        $body .= '</div>';

        if ($b['status'] === 'Pending') {
            $body .= '
                <h3 style="color:#ffd700;">
                    Required 50% Down Payment
                </h3>

                <h2 style="color:#ffd700;">
                    ' . h(
                        money(
                            ceil($b['total'] * 50) / 100
                        )
                    ) . '
                </h2>

                <p>
                    Choose a simulated payment in My Bookings or visit the cashier for a demonstration cash payment.
                </p>
            ';
        }

        if ($receipt !== null) {
            $body .= '
                <h3 style="color:#ffd700;">
                    Payment Receipt
                </h3>

                <p>
                    Receipt Number: #' . h($receipt) . '
                </p>

                <p>
                    Payment Amount:
                    ' . h(money($amount)) . '
                </p>

                <p>
                    Payment Method:
                    ' . h($method) . '
                </p>
            ';
        }

        if ($b['status'] === 'Cancelled') {
            $body .= '
                <p>
                    Your reservation has been cancelled.
                    You may browse our available cars
                    to make another reservation.
                </p>
            ';
        }

        if ($b['status'] === 'Completed') {
            $body .= '
                <p>
                    Your rental has been completed.
                    Thank you for choosing our
                    Car Rental System!
                </p>
            ';
        }

        $body .= '
            <p>
                Academic demonstration only.
                No actual money transfer is required
                for simulated payments.
            </p>
        ';

        return notifyEmail(
            $b['email'],
            $subject,
            $body
        );

    } catch (Throwable $e) {
        error_log(
            'Booking notification failed: ' .
            $e->getMessage()
        );

        return false;
    }
}