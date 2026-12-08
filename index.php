<?php

define('CAR_RENTAL_ENTRY', true);

require __DIR__ . '/db.php';
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/events.php';
require __DIR__ . '/includes/activity_logs.php';
$events->on('activity.recorded', 'saveActivityLog');
require __DIR__ . '/includes/notifications.php';
require __DIR__ . '/includes/car_photos.php';
require __DIR__ . '/email_events.php';
require __DIR__ . '/simulated_payments.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/cars.php';
require __DIR__ . '/includes/users.php';
require __DIR__ . '/includes/bookings.php';
require __DIR__ . '/includes/payments.php';
require __DIR__ . '/includes/booking_status.php';

/* ========================================
   EVENT REGISTRATION
======================================== */

$events->on('booking.changed', 'bookingEmail');
$events->on('booking.changed', 'bookingBellNotice');
$events->on('payment.rejected', 'rejectedPaymentBellNotice');
$events->on('email.requested', 'notifyEmail');

$events->on('action.login', 'handle_auth');
$events->on('action.register', 'handle_auth');
$events->on('action.verify', 'handle_auth');
$events->on('action.logout', 'handle_auth');
$events->on('action.setup', 'handle_auth');
$events->on('action.create_user', 'handle_auth');

$events->on('action.save_car', 'handle_cars');
$events->on('action.toggle_car', 'handle_cars');

$events->on('action.toggle_user', 'handle_users');

$events->on('action.book', 'handle_bookings');

$events->on('action.pay', 'handle_payments');

$events->on('action.cancel', 'handle_booking_status');
$events->on('action.complete', 'handle_booking_status');
$events->on('action.pickup', 'handle_booking_status');
$events->on('action.return', 'handle_booking_status');

$events->on(
    'action.simulate_payment',
    'processSimulatedPayment'
);

$events->on(
    'action.approve_payment',
    'processSimulatedPayment'
);

$events->on(
    'action.reject_payment',
    'processSimulatedPayment'
);

/* ========================================
   CURRENT USER
======================================== */

$me = isset($_SESSION['uid'])
    ? q(
        'SELECT * FROM users
         WHERE id = ? AND active = 1',
        [$_SESSION['uid']]
    )->fetch()
    : false;

$role = $me['role'] ?? 'guest';

$page = getInput('page', 'dashboard');

$error = '';

/* ========================================
   ROLE-BASED NAVIGATION
======================================== */

$menus = [

    /* CUSTOMER NAVIGATION */

    'user' => [
        'dashboard' => 'Dashboard',
        'browse' => 'Browse Cars',
        'bookings' => 'My Bookings',
        'payments' => 'My Payments'
    ],

    /* CASHIER NAVIGATION */

    'cashier' => [
        'dashboard' => 'Dashboard',
        'process' => 'Process Payments',
        'payments' => 'Payment History'
    ],

    /* ADMIN NAVIGATION */

    'admin' => [
        'dashboard' => 'Dashboard',
        'cars' => 'Manage Cars',
        'users' => 'Manage Users',
        'bookings' => 'Manage Bookings',
        'reports' => 'Reports',
        'activity' => 'Activity Logs'
    ]
];

require __DIR__ . '/includes/controller.php';
require __DIR__ . '/includes/reports.php';

/* ========================================
   AUTOMATIC ASSET VERSIONING
======================================== */

function assetVersion(string $file): int|false
{
    $path = __DIR__ . '/' . $file;

    return is_file($path)
        ? filemtime($path)
        : 1;
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Car Rental System</title>

    <!-- STYLESHEETS -->

    <link
        rel="stylesheet"
        href="style.css?v=<?= assetVersion('style.css') ?>"
    >

    <link
        rel="stylesheet"
        href="car_photos.css?v=<?= assetVersion('car_photos.css') ?>"
    >

    <link
        rel="stylesheet"
        href="car_modal.css?v=<?= assetVersion('car_modal.css') ?>"
    >

    <link
        rel="stylesheet"
        href="booking.css?v=<?= assetVersion('booking.css') ?>"
    >

    <!-- JAVASCRIPT -->

    <script
        src="script.js?v=<?= assetVersion('script.js') ?>"
        defer
    ></script>

    <script
        src="booking.js?v=<?= assetVersion('booking.js') ?>"
        defer
    ></script>

    <link rel="stylesheet" href="notifications.css?v=<?= assetVersion('notifications.css') ?>">
    <script src="notifications.js?v=<?= assetVersion('notifications.js') ?>" defer></script>
</head>

<body class="<?= $me ? 'portal' : 'guest' ?>">

<?php if ($me): ?>

    <header>

        <a href="index.php">
            Car Rental System
        </a>

        <div class="notification-header">
            <div class="notification-widget" data-notification-widget data-csrf="<?= h($_SESSION['csrf']) ?>">
                <button type="button" class="notification-toggle" aria-label="Notifications" aria-expanded="false" aria-controls="notification-panel">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                    <span class="notification-count" hidden></span>
                </button>
                <div id="notification-panel" class="notification-panel" hidden>
                    <div class="notification-heading"><strong>Notifications</strong><button type="button" data-read-all>Mark all as read</button></div>
                    <div data-notification-list aria-live="polite">Loading notifications...</div>
                </div>
            </div>
            <span><?= h($me['name']) ?></span>
        </div>

    </header>

<?php endif; ?>

<div class="layout">

    <!-- SIDEBAR -->

    <?php if ($me): ?>

        <nav>

            <div class="sidebar-logo">

                <img
                    src="assets/images/carlogo.png"
                    alt="Car Rental Logo"
                    class="sidebar-logo-image"
                >

            </div>

            <small>

                <?= h(
                    strtoupper(
                        $role === 'user'
                            ? 'customer'
                            : $role
                    )
                ) ?>

                PORTAL

            </small>

            <?php foreach (
                $menus[$role] as $key => $label
            ): ?>

                <a
                    class="<?= $page === $key
                        ? 'selected'
                        : '' ?>"
                    href="?page=<?= h($key) ?>"
                >

                    <?= h($label) ?>

                </a>

            <?php endforeach; ?>

            <?php form('logout'); ?>

                <button type="submit">
                    Log Out
                </button>

            </form>

        </nav>

    <?php endif; ?>

    <main>

        <!-- ERROR NOTIFICATIONS -->

        <?php if ($error): ?>

            <p class="error">

                <?= h($error) ?>

            </p>

        <?php endif; ?>

        <!-- SUCCESS NOTIFICATIONS -->

        <?php if (isset($_SESSION['flash'])): ?>

            <p class="success">

                <?= h($_SESSION['flash']) ?>

            </p>

            <?php unset($_SESSION['flash']); ?>

        <?php endif; ?>

        <?php

        /* =====================================
           ROLE-BASED PAGE ROUTING
        ===================================== */

        $rolePages = [

            /* ADMIN PAGES */

            'admin' => [

                'dashboard' =>
                    'admin/dashboard.php',

                'cars' =>
                    'admin/manage_cars.php',

                'users' =>
                    'admin/manage_users.php',

                'bookings' =>
                    'admin/manage_bookings.php',

                'reports' =>
                    'admin/reports.php',

                'activity' => 'admin/activity_logs.php',

                'receipt' =>
                    'admin/receipt.php'
            ],

            /* CASHIER PAGES */

            'cashier' => [

                'dashboard' =>
                    'cashier/dashboard.php',

                'process' =>
                    'cashier/process_payments.php',

                'payments' =>
                    'cashier/payment_history.php',

                'receipt' =>
                    'cashier/receipt.php'
            ],

            /* CUSTOMER PAGES */

            'user' => [

                'dashboard' =>
                    'customer/dashboard.php',

                'browse' =>
                    'customer/browse_cars.php',

                'bookings' =>
                    'customer/my_bookings.php',

                'payments' =>
                    'customer/my_payments.php',

                'receipt' =>
                    'customer/receipt.php'
            ]
        ];

        /* =====================================
           PORTAL ACCESS VALIDATION
        ===================================== */

        $requestedPortal = getInput('portal');

        $actualPortal = $role === 'user'
            ? 'customer'
            : $role;

        if (!$me) {

            $view = 'includes/templates/auth.php';

        } elseif (
            (
                $requestedPortal !== '' &&
                $requestedPortal !== $actualPortal
            )
            ||
            !isset($rolePages[$role][$page])
        ) {

            $view = 'includes/templates/denied.php';

        } else {

            $view = $rolePages[$role][$page];
        }

        require __DIR__ . '/' . $view;

        ?>

    </main>

</div>

</body>

</html>