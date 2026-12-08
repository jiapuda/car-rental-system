<?php

global $db, $page, $events, $emailSent, $error;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $a = 'invalid_request';

    try {

        $sessionToken = $_SESSION['csrf'] ?? '';

        $submittedToken = post('csrf');

        if (
            !is_string($sessionToken) ||
            $sessionToken === '' ||
            $submittedToken === '' ||
            !hash_equals(
                $sessionToken,
                $submittedToken
            )
        ) {
            fail('Invalid request. Please refresh.');
        }

        $a = post('action');

        $known = [
            'login',
            'register',
            'verify',
            'logout',
            'setup',
            'create_user',
            'save_car',
            'toggle_car',
            'toggle_user',
            'book',
            'cancel',
            'complete',
            'pickup',
            'return',
            'simulate_payment',
            'approve_payment',
            'reject_payment'
        ];

        if (!in_array($a, $known, true)) {
            fail('Unknown action.');
        }

        if (
            $a === 'pickup' ||
            $a === 'return'
        ) {
            need('admin');
        }

        $events->emit(
            'action.' . $a,
            $a
        );

        recordActivity($a, 'Success');

        $messages = [

            'login' =>
                'Logged in successfully.',

            'register' =>
                'Registration submitted. Please check your email for verification.',

            'verify' =>
                'Account verified successfully.',

            'logout' =>
                'Logged out successfully.',

            'setup' =>
                'System setup completed.',

            'create_user' =>
                'Account created successfully.',

            'save_car' =>
                'Car information saved successfully.',

            'toggle_car' =>
                'Car availability updated successfully.',

            'toggle_user' =>
                'Account status updated successfully.',

            'book' =>
                'Reservation and payment request submitted successfully! Please wait for cashier verification.',

            'cancel' =>
                'Reservation cancelled successfully.',

            'pickup' =>
                'Vehicle pickup recorded successfully.',

            'return' =>
                'Vehicle return recorded successfully.',

            'complete' =>
                'Booking marked as completed.',

            'simulate_payment' =>
                'Payment submitted successfully! Please wait for cashier verification.',

            'approve_payment' =>
                'Payment approved successfully.',

            'reject_payment' =>
                'Payment request rejected successfully.'
        ];

        $message = $messages[$a]
            ?? 'Operation completed successfully.';

        if (isset($emailSent) && !$emailSent) {

            $message .=
                ' Email notification failed; '
                . 'the record was saved.';
        }

        $_SESSION['flash'] = $message;

        go(
            'index.php?page=' .
            urlencode($page)
        );


    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        try {

            recordActivity($a, 'Failed');

        } catch (Throwable $logError) {

            error_log(
                'Activity logging failed: ' .
                $logError->getMessage()
            );
        }

        if ($e instanceof PDOException) {

            error_log(
                'Database operation failed: ' .
                $e->getMessage()
            );

            $error =
                'Database operation failed. ' .
                'Check for duplicate email or plate number.';

        } elseif (get_class($e) === RuntimeException::class) {

            $error = $e->getMessage();

        } else {

            error_log(
                'System error: ' .
                get_class($e) .
                ' - ' .
                $e->getMessage()
            );

            $error =
                'An unexpected error occurred. ' .
                'Please try again.';
        }
    }
}