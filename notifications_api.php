<?php

define('CAR_RENTAL_ENTRY', true);

require __DIR__ . '/db.php';

require __DIR__ . '/includes/events.php';

require __DIR__ . '/includes/activity_logs.php';

require __DIR__ . '/includes/notifications.php';

require __DIR__ . '/email_events.php';

require __DIR__ . '/includes/rental_reminders.php';


/* ========================================
   REGISTER EVENT SUBSCRIBERS
======================================== */

$events->on(
    'activity.recorded',
    'saveActivityLog'
);

registerRentalReminderEvents();


/* ========================================
   JSON RESPONSE HEADERS
======================================== */

header(
    'Content-Type: application/json; charset=utf-8'
);

header('Cache-Control: no-store');


try {

    /* ========================================
       VERIFY CURRENT USER
    ======================================== */

    $user = q(
        'SELECT id, role
         FROM users
         WHERE id = ?
         AND active = 1',

        [
            $_SESSION['uid'] ?? 0
        ]

    )->fetch();


    if (!$user) {

        http_response_code(401);

        echo json_encode([
            'success' => false
        ]);

        exit;

    }

    $id = $user['id'];


    /* ========================================
       HANDLE MARK ALL AS READ
    ======================================== */

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (
            empty($_SESSION['csrf']) ||

            !is_string($_POST['csrf'] ?? null) ||

            !hash_equals(
                $_SESSION['csrf'],
                $_POST['csrf']
            )
        ) {

            http_response_code(403);

            echo json_encode([
                'success' => false
            ]);

            exit;

        }


        if (
            ($_POST['action'] ?? '') !== 'read_all'
        ) {

            http_response_code(400);

            echo json_encode([
                'success' => false
            ]);

            exit;

        }


        q(
            'UPDATE notifications
             SET is_read = 1
             WHERE user_id = ?
             AND is_read = 0',

            [$id]
        );


    } elseif (
        $_SERVER['REQUEST_METHOD'] !== 'GET'
    ) {

        http_response_code(405);

        echo json_encode([
            'success' => false
        ]);

        exit;

    }


    /* ========================================
       CHECK IF REMINDER CHECK IS NEEDED
    ======================================== */

    $shouldCheckReminders = false;

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {

        $lastCheck = (int) (
            $_SESSION['last_rental_reminder_check']
            ?? 0
        );

        $currentTime = time();


        /* CHECK ONCE PER MINUTE PER SESSION */

        if ($currentTime - $lastCheck >= 60) {

            $_SESSION[
                'last_rental_reminder_check'
            ] = $currentTime;

            $shouldCheckReminders = true;

        }

    }


    /* RELEASE SESSION LOCK */

    session_write_close();


    /* ========================================
       AUTOMATIC RETURN DATE CHECK
    ======================================== */

    if ($shouldCheckReminders) {

        checkRentalReminders();

    }


    /* ========================================
       GET CURRENT USER NOTIFICATIONS
    ======================================== */

    $rows = q(
        'SELECT
            id,
            title,
            message,
            target_page,
            is_read,
            created_at

         FROM notifications

         WHERE user_id = ?

         ORDER BY id DESC

         LIMIT 30',

        [$id]

    )->fetchAll();


    /* ========================================
       COUNT UNREAD NOTIFICATIONS
    ======================================== */

    $count = q(
        'SELECT COUNT(*)
         FROM notifications
         WHERE user_id = ?
         AND is_read = 0',

        [$id]

    )->fetchColumn();


    /* ========================================
       RETURN JSON RESPONSE
    ======================================== */

    echo json_encode(

        [
            'success' => true,

            'unread' => (int) $count,

            'notifications' => $rows
        ],

        JSON_INVALID_UTF8_SUBSTITUTE

    );


} catch (Throwable $e) {

    error_log(
        'Notification API: ' .
        $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false
    ]);

}