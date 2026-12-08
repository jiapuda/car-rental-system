<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit('Access denied.');
}

global $role, $me;

$totalVehicles = 0;
$activeVehicles = 0;
$availableVehicles = 0;

$paymentTotals = [
    'total' => 0,
    'simulated' => 0,
    'non_simulated' => 0
];

$monthlyPayments = [];
$monthlyRows = [];
$maxMonthlyPayment = 1;

$requestCounts = [
    'Pending' => 0,
    'Approved' => 0,
    'Rejected' => 0
];

$todayPayments = 0;
$paymentMethods = [];
$totalTransactions = 0;
$recentRequests = [];

/* CUSTOMER VARIABLES */

$customerRentals = [];
$customerPayments = 0;

if (!in_array($role, ['admin', 'cashier', 'user'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

$rows = bookings(
    $role === 'user'
        ? 'b.user_id=?'
        : '1=1',
    $role === 'user'
        ? [$me['id']]
        : []
);

$displayName = $me['name'];

if ($role === 'user') {

    $displayName = trim(
        $me['first_name'] ?? ''
    );

    if ($displayName === '') {

        $nameParts = preg_split(
            '/\s+/u',
            trim($me['name'])
        );

        $displayName =
            $nameParts[0] ?? $me['name'];
    }
}

$bookingCounts = [
    'Total' => count($rows),
    'Pending' => 0,
    'Confirmed' => 0,
    'Cancelled' => 0,
    'Completed' => 0
];

foreach ($rows as $booking) {

    $status = $booking['status'];

    if (isset($bookingCounts[$status])) {
        $bookingCounts[$status]++;
    }
}

function dashboardRentalStatus(array $booking): string
{
    if ($booking['status'] !== 'Confirmed') {
        return $booking['status'];
    }

    if (!empty($booking['returned_at'])) {
        return 'Completed';
    }

    if (!empty($booking['picked_up_at'])) {

        return $booking['end_date'] < date('Y-m-d')
            ? 'Overdue'
            : 'Ongoing';
    }

    /* VERIFIED 50% DOWN PAYMENT IS SUFFICIENT */

    if (
        (float) $booking['paid'] >=
        requiredDownPayment($booking['total'])
    ) {
        return 'Ready for Pickup';
    }

    return 'Confirmed';
}

function dashboardStatusClass(string $status): string
{
    return match ($status) {

        'Completed', 'Approved' => 'success',

        'Confirmed', 'Ready for Pickup' => 'info',

        'Ongoing' => 'ongoing',

        'Overdue', 'Cancelled', 'Rejected' => 'danger',

        default => 'pending'
    };
}

//rental information

$rentalCounts = [
    'Pending' => 0,
    'Confirmed' => 0,
    'Ready for Pickup' => 0,
    'Ongoing' => 0,
    'Overdue' => 0,
    'Completed' => 0,
    'Cancelled' => 0
];

$activeRentals = [];
$upcomingOperations = [];
$remainingBalance = 0;

foreach ($rows as $booking) {

    $status = dashboardRentalStatus($booking);

    $rentalCounts[$status]++;

    if (
        in_array(
            $status,
            ['Ongoing', 'Overdue'],
            true
        )
    ) {
        $activeRentals[] = $booking;
    }

    //include completed rentals with unpaid balances

    if (
        in_array(
            $booking['status'],
            ['Pending', 'Confirmed', 'Completed'],
            true
        )
    ) {

        $remainingBalance += max(
            0,
            (float) $booking['total'] -
            (float) $booking['paid']
        );
    }

    //overdue or upcoming return

    if (
        $booking['status'] === 'Confirmed' &&
        !empty($booking['picked_up_at']) &&
        empty($booking['returned_at']) &&
        $booking['end_date'] <= $tomorrow
    ) {

        $upcomingOperations[] = [
            'booking' => $booking,
            'date' => $booking['end_date'],
            'type' => 'Return',
            'status' => $status
        ];
    }

    //upcoming pickup

    if (
        $booking['status'] === 'Confirmed' &&
        empty($booking['picked_up_at']) &&
        empty($booking['returned_at']) &&
        $booking['start_date'] >= $today &&
        $booking['start_date'] <= $tomorrow
    ) {

        $upcomingOperations[] = [
            'booking' => $booking,
            'date' => $booking['start_date'],
            'type' => 'Pickup',
            'status' => $status
        ];
    }
}

usort(
    $upcomingOperations,
    fn($a, $b) =>
        strcmp($a['date'], $b['date'])
);

//admin dashboard data

if ($role === 'admin') {

    $totalVehicles = (int) q(
        'SELECT COUNT(*) FROM cars'
    )->fetchColumn();

    $activeVehicles = (int) q(
        'SELECT COUNT(*)
         FROM cars
         WHERE active = 1'
    )->fetchColumn();

    $availableVehicles = (int) q(
        "SELECT COUNT(*)
         FROM cars c

         WHERE c.active = 1

         AND NOT EXISTS (

            SELECT 1
            FROM bookings b

            WHERE b.car_id = c.id

            AND b.status IN (
                'Pending',
                'Confirmed'
            )

            AND (

                (
                    b.start_date < ?
                    AND b.end_date > ?
                )

                OR

                (
                    b.picked_up_at IS NOT NULL
                    AND b.returned_at IS NULL
                )

            )

         )",

        [$tomorrow, $today]

    )->fetchColumn();

    /* RECORDED PAYMENTS */

    $paymentTotals = q(
        "SELECT

            COALESCE(
                SUM(amount), 0
            ) AS total,

            COALESCE(
                SUM(
                    CASE
                        WHEN is_simulated = 1
                        THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS simulated,

            COALESCE(
                SUM(
                    CASE
                        WHEN is_simulated = 0
                        THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS non_simulated

         FROM payments"

    )->fetch();

    /* LAST SIX MONTHS */

    $monthlyPayments = [];

    $firstMonth = new DateTime(
        'first day of this month'
    );

    $firstMonth->modify('-5 months');

    for ($i = 0; $i < 6; $i++) {

        $month = clone $firstMonth;

        $month->modify("+$i months");

        $monthlyPayments[
            $month->format('Y-m')
        ] = [
            'label' => $month->format('M'),
            'amount' => 0
        ];
    }

    $monthlyRows = q(
        "SELECT
            DATE_FORMAT(
                created_at,
                '%Y-%m'
            ) AS payment_month,

            SUM(amount) AS total

         FROM payments

         WHERE created_at >= ?

         GROUP BY payment_month

         ORDER BY payment_month",

        [
            $firstMonth->format('Y-m-d')
        ]

    )->fetchAll();

    foreach ($monthlyRows as $month) {

        $key = $month['payment_month'];

        if (isset($monthlyPayments[$key])) {

            $monthlyPayments[$key]['amount'] =
                (float) $month['total'];
        }
    }

    $maxMonthlyPayment = max(
        1,
        max(
            array_column(
                $monthlyPayments,
                'amount'
            )
        )
    );
}

//cashier dashboard data

if ($role === 'cashier') {

    $requestCounts = [
        'Pending' => 0,
        'Approved' => 0,
        'Rejected' => 0
    ];

    $requestRows = q(
        "SELECT
            status,
            COUNT(*) AS total

         FROM payment_requests

         GROUP BY status"

    )->fetchAll();

    foreach ($requestRows as $request) {

        if (isset(
            $requestCounts[$request['status']]
        )) {

            $requestCounts[$request['status']] =
                (int) $request['total'];
        }
    }

    $todayPayments = q(
        "SELECT COALESCE(SUM(amount), 0)

         FROM payments

         WHERE created_at >= ?
         AND created_at < ?",

        [$today, $tomorrow]

    )->fetchColumn();

    $paymentMethods = q(
        "SELECT
            method,
            COUNT(*) AS transactions,
            SUM(amount) AS total

         FROM payments

         GROUP BY method

         ORDER BY transactions DESC"

    )->fetchAll();

    $totalTransactions = array_sum(
        array_column(
            $paymentMethods,
            'transactions'
        )
    );


    $recentRequests = q(
        "SELECT
            pr.id,
            pr.method,
            pr.amount,
            pr.status,
            pr.created_at,
            c.name AS car,
            c.plate,
            u.name AS customer,
            u.email

         FROM payment_requests pr

         JOIN bookings b
            ON b.id = pr.booking_id

         JOIN cars c
            ON c.id = b.car_id

         JOIN users u
            ON u.id = b.user_id

         ORDER BY pr.id DESC

         LIMIT 5"

    )->fetchAll();
}

//customer dashboard data

if ($role === 'user') {

    $customerRentals = array_values(
        array_filter(
            $rows,

            fn($booking) =>
                in_array(
                    $booking['status'],
                    ['Pending', 'Confirmed'],
                    true
                )
        )
    );

    //show rental status

    usort(
        $customerRentals,

        function ($a, $b) {

            $activeA =
                !empty($a['picked_up_at']) &&
                empty($a['returned_at']);

            $activeB =
                !empty($b['picked_up_at']) &&
                empty($b['returned_at']);

            if ($activeA !== $activeB) {
                return $activeB <=> $activeA;
            }

            return strcmp(
                $a['start_date'],
                $b['start_date']
            );
        }
    );

    //customer payments

    $customerPayments = q(
        "SELECT COALESCE(SUM(p.amount), 0)

         FROM payments p

         JOIN bookings b
            ON b.id = p.booking_id

         WHERE b.user_id = ?",

        [$me['id']]

    )->fetchColumn();
}

$dashboardCssPath =
    dirname(__DIR__, 2) . '/dashboard.css';

$dashboardCssVersion =
    is_file($dashboardCssPath)
        ? filemtime($dashboardCssPath)
        : 1;

?>

<link
    rel="stylesheet"
    href="dashboard.css?v=<?= h($dashboardCssVersion) ?>"
>

<section class="analytics-dashboard">

    <div class="dash-heading">

        <div>

            <span class="dash-eyebrow">
                <?= h(
                    $role === 'user'
                        ? 'CUSTOMER PORTAL'
                        : strtoupper($role) . ' PORTAL'
                ) ?>
            </span>

            <h1>
                Welcome, <?= h($displayName) ?>!
            </h1>

            <p>
                <?php if ($role === 'admin'): ?>

                    Here is your car rental business overview.

                <?php elseif ($role === 'cashier'): ?>

                    Monitor payment requests and recorded transactions.

                <?php else: ?>

                    Manage your reservations, rentals and payments.

                <?php endif; ?>
            </p>

        </div>

        <div class="dash-date">

            <small>Today's Date</small>

            <strong>
                <?= h(date('F j, Y')) ?>
            </strong>

        </div>

    </div>

    <?php if ($role === 'admin'): ?>

        //admin dashboard

        <div class="dash-section-heading">

            <h2>Business Overview</h2>

            <span>Current system records</span>

        </div>

        <div class="dash-stat-grid">

            <?php

            $adminStats = [

                [
                    'Total Vehicles',
                    $totalVehicles,
                    $activeVehicles . ' active vehicles'
                ],

                [
                    'Available Today',
                    $availableVehicles,
                    'Available for today’s rental period'
                ],

                [
                    'Ongoing Rentals',
                    $rentalCounts['Ongoing'],
                    'Vehicles currently in use'
                ],

                [
                    'Overdue Rentals',
                    $rentalCounts['Overdue'],
                    'Vehicles awaiting return'
                ],

                [
                    'Ready for Pickup',
                    $rentalCounts['Ready for Pickup'],
                    'Down payment verified, not yet picked up'
                ],

                [
                    'Outstanding Balances',
                    money($remainingBalance),
                    'Pending, confirmed and completed bookings'
                ]

            ];

            foreach ($adminStats as $stat):

            ?>

                <article class="dash-stat">

                    <small><?= h($stat[0]) ?></small>

                    <h2><?= h($stat[1]) ?></h2>

                    <span><?= h($stat[2]) ?></span>

                </article>

            <?php endforeach; ?>

        </div>

        //recorded payments

        <div class="dash-section-heading">

            <h2>Payment Overview</h2>

        </div>

        <div class="dash-stat-grid">

            <article class="dash-stat">

                <small>Total Recorded Payments</small>

                <h2>
                    <?= money($paymentTotals['total']) ?>
                </h2>

                <span>Includes simulated payments</span>

            </article>

            <article class="dash-stat">

                <small>Simulated Payments</small>

                <h2>
                    <?= money($paymentTotals['simulated']) ?>
                </h2>

                <span>No actual money transferred</span>

            </article>

            <article class="dash-stat">

                <small>Legacy / Non-demo Payments</small>

                <h2>
                    <?= money($paymentTotals['non_simulated']) ?>
                </h2>

                <span>Non-simulated records</span>

            </article>

        </div>

        //admin charts

        <div class="dash-panel-grid">

            <article class="dash-panel">

                <div class="dash-panel-heading">

                    <div>

                        <h3>Monthly Recorded Payments</h3>

                        <p>Last six months, including simulations</p>

                    </div>

                </div>

                <div class="dash-month-chart">

                    <?php foreach ($monthlyPayments as $month): ?>

                        <?php

                        $height =
                            $month['amount'] /
                            $maxMonthlyPayment * 100;

                        ?>

                        <div class="dash-month-column">

                            <span class="dash-chart-amount">

                                <?= money($month['amount']) ?>

                            </span>

                            <div class="dash-bar-track">

                                <div
                                    class="dash-chart-bar"
                                    style="height:<?= h($height) ?>%"
                                    title="<?= h(
                                        money($month['amount'])
                                    ) ?>"
                                ></div>

                            </div>

                            <small>
                                <?= h($month['label']) ?>
                            </small>

                        </div>

                    <?php endforeach; ?>

                </div>

            </article>

            //rental status overview

            <article class="dash-panel">

                <h3>Rental Status Overview</h3>

                <p>Current operational status of all bookings</p>

                <div class="dash-status-chart">

                    <?php foreach (
                        $rentalCounts as $status => $count
                    ): ?>

                        <?php

                        $percentage =
                            $bookingCounts['Total'] > 0
                                ? $count /
                                  $bookingCounts['Total'] * 100
                                : 0;

                        ?>

                        <div class="dash-status-row">

                            <div class="dash-status-label">

                                <span><?= h($status) ?></span>

                                <strong><?= $count ?></strong>

                            </div>

                            <div class="dash-progress">

                                <div
                                    class="dash-progress-fill
                                    <?= h(
                                        dashboardStatusClass($status)
                                    ) ?>"
                                    style="width:<?= h($percentage) ?>%"
                                ></div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </article>

        </div>

        //upcoming rental operations

        <article class="dash-panel">

            <div class="dash-panel-heading">

                <div>

                    <h3>Upcoming Rental Operations</h3>

                    <p>
                        Today's and tomorrow's pickups,
                        returns and overdue vehicles
                    </p>

                </div>

                <a
                    href="?page=bookings"
                    class="dash-text-link"
                >
                    Manage Bookings
                </a>

            </div>

            <?php if (!$upcomingOperations): ?>

                <div class="dash-empty">

                    No upcoming rental operations.

                </div>

            <?php else: ?>

                <div class="dash-table-wrap">

                    <table class="dash-table">

                        <thead>

                            <tr>

                                <th>Vehicle</th>

                                <th>Customer</th>

                                <th>Operation</th>

                                <th>Schedule</th>

                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $upcomingOperations as $operation
                            ): ?>

                                <?php
                                $booking = $operation['booking'];
                                ?>

                                <tr>

                                    <td>

                                        <b>
                                            <?= h($booking['car']) ?>
                                        </b>

                                        <small>
                                            <?= h($booking['plate']) ?>
                                        </small>

                                    </td>

                                    <td>

                                        <?= h($booking['customer']) ?>

                                        <small>
                                            <?= h($booking['email']) ?>
                                        </small>

                                    </td>

                                    <td>
                                        <?= h($operation['type']) ?>
                                    </td>

                                    <td>

                                        <?= h(
                                            date(
                                                'M j, Y',
                                                strtotime(
                                                    $operation['date']
                                                )
                                            )
                                        ) ?>

                                    </td>

                                    <td>

                                        <span class="dash-status
                                            <?= h(
                                                dashboardStatusClass(
                                                    $operation['status']
                                                )
                                            ) ?>">

                                            <?= h($operation['status']) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </article>

    <?php elseif ($role === 'cashier'): ?>

        //cashier dashboard
        <div class="dash-section-heading">

            <h2>Payment Overview</h2>

            <span>All cashier transactions</span>

        </div>

        <div class="dash-stat-grid">

            <?php

            $cashierStats = [

                [
                    'Pending Payment Requests',
                    $requestCounts['Pending'],
                    'Awaiting verification'
                ],

                [
                    "Today's Recorded Payments",
                    money($todayPayments),
                    'Includes simulated payments'
                ],

                [
                    'Approved Requests',
                    $requestCounts['Approved'],
                    'Successfully verified'
                ],

                [
                    'Rejected Requests',
                    $requestCounts['Rejected'],
                    'Includes cancelled requests'
                ]

            ];

            foreach ($cashierStats as $stat):

            ?>

                <article class="dash-stat">

                    <small><?= h($stat[0]) ?></small>

                    <h2><?= h($stat[1]) ?></h2>

                    <span><?= h($stat[2]) ?></span>

                </article>

            <?php endforeach; ?>

        </div>

        //payment methods

        <article class="dash-panel">

            <div class="dash-panel-heading">

                <div>

                    <h3>Payment Method Breakdown</h3>

                    <p>Based on recorded transactions</p>

                </div>

                <strong>
                    <?= $totalTransactions ?> Transactions
                </strong>

            </div>

            <?php if (!$paymentMethods): ?>

                <div class="dash-empty">

                    No recorded payments yet.

                </div>

            <?php else: ?>

                <div class="dash-status-chart">

                    <?php foreach ($paymentMethods as $method): ?>

                        <?php

                        $percentage =
                            $totalTransactions > 0
                                ? $method['transactions'] /
                                  $totalTransactions * 100
                                : 0;

                        ?>

                        <div class="dash-status-row">

                            <div class="dash-status-label">

                                <span>

                                    <?= h($method['method']) ?>

                                    ·

                                    <?= (int) $method['transactions'] ?>

                                    transactions

                                </span>

                                <strong>

                                    <?= money($method['total']) ?>

                                </strong>

                            </div>

                            <div class="dash-progress">

                                <div
                                    class="dash-progress-fill gold"
                                    style="width:<?= h($percentage) ?>%"
                                ></div>

                            </div>

                            <small>

                                <?= number_format($percentage, 1) ?>%

                            </small>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </article>

        //recent payment requests

        <article class="dash-panel">

            <div class="dash-panel-heading">

                <div>

                    <h3>Recent Payment Requests</h3>

                    <p>Latest five submitted requests</p>

                </div>

                <a
                    href="?page=process"
                    class="dash-text-link"
                >
                    Process Payments
                </a>

            </div>

            <?php if (!$recentRequests): ?>

                <div class="dash-empty">

                    No payment requests available.

                </div>

            <?php else: ?>

                <div class="dash-table-wrap">

                    <table class="dash-table">

                        <thead>

                            <tr>

                                <th>Vehicle</th>

                                <th>Customer</th>

                                <th>Method</th>

                                <th>Amount</th>

                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $recentRequests as $request
                            ): ?>

                                <tr>

                                    <td>

                                        <b>
                                            <?= h($request['car']) ?>
                                        </b>

                                        <small>
                                            <?= h($request['plate']) ?>
                                        </small>

                                    </td>

                                    <td>

                                        <?= h($request['customer']) ?>

                                        <small>
                                            <?= h($request['email']) ?>
                                        </small>

                                    </td>

                                    <td>
                                        <?= h($request['method']) ?>
                                    </td>

                                    <td>

                                        <b>
                                            <?= money($request['amount']) ?>
                                        </b>

                                    </td>

                                    <td>

                                        <span class="dash-status
                                            <?= h(
                                                dashboardStatusClass(
                                                    $request['status']
                                                )
                                            ) ?>">

                                            <?= h($request['status']) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </article>

    <?php else: ?>

        //customer dashboard

        <div class="dash-section-heading">

            <h2>My Rental Overview</h2>

        </div>

        <div class="dash-stat-grid">

            <?php

            $customerStats = [

                [
                    'My Bookings',
                    $bookingCounts['Total'],
                    'All your reservations'
                ],

                [
                    'Active Rentals',
                    count($activeRentals),
                    'Ongoing and overdue rentals'
                ],

                [
                    'Completed Rentals',
                    $bookingCounts['Completed'],
                    'Finished reservations'
                ],

                [
                    'Remaining Balance',
                    money($remainingBalance),
                    'Pending, confirmed and completed bookings'
                ],

                [
                    'Total Recorded Payments',
                    money($customerPayments),
                    'Includes simulated payments'
                ]

            ];

            foreach ($customerStats as $stat):

            ?>

                <article class="dash-stat">

                    <small><?= h($stat[0]) ?></small>

                    <h2><?= h($stat[1]) ?></h2>

                    <span><?= h($stat[2]) ?></span>

                </article>

            <?php endforeach; ?>

        </div>

        <!-- CUSTOMER RENTALS -->

        <div class="dash-section-heading">

            <h2>Current and Upcoming Rentals</h2>

            <a
                href="?page=bookings"
                class="dash-text-link"
            >
                View All Bookings
            </a>

        </div>

        <?php if (!$customerRentals): ?>

            <article class="dash-panel dash-empty">

                <h3>No Active Reservations</h3>

                <p>
                    Browse our available vehicles
                    to make your next reservation.
                </p>

                <a
                    href="?page=browse"
                    class="dash-button"
                >
                    Browse Cars
                </a>

            </article>

        <?php else: ?>

            <div class="dash-rental-grid">

                <?php foreach (
                    array_slice(
                        $customerRentals,
                        0,
                        3
                    ) as $booking
                ): ?>

                    <?php

                    $status =
                        dashboardRentalStatus($booking);

                    $balance = max(
                        0,
                        (float) $booking['total'] -
                        (float) $booking['paid']
                    );

                    $progress =
                        (float) $booking['total'] > 0
                            ? min(
                                100,
                                (float) $booking['paid'] /
                                (float) $booking['total'] * 100
                            )
                            : 0;

                    /* RETRIEVE EXISTING VEHICLE PHOTO */

                    $photo = q(
                        "SELECT path

                         FROM photos

                         WHERE car_id = ?

                         ORDER BY
                            CASE
                                WHEN photo_angle = 'front'
                                THEN 0
                                ELSE 1
                            END,
                            id ASC

                         LIMIT 1",

                        [$booking['car_id']]

                    )->fetchColumn();

                    ?>

                    <article class="dash-rental-card">

                        <?php if ($photo): ?>

                            <img
                                class="dash-car-photo"
                                src="<?= h($photo) ?>"
                                alt="<?= h($booking['car']) ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <div class="dash-photo-placeholder">

                                No vehicle photo available

                            </div>

                        <?php endif; ?>

                        <div class="dash-rental-body">

                            <div class="dash-rental-heading">

                                <div>

                                    <h3>
                                        <?= h($booking['car']) ?>
                                    </h3>

                                    <p>

                                        <?= h($booking['color']) ?>

                                        ·

                                        <?= h($booking['plate']) ?>

                                    </p>

                                </div>

                                <span class="dash-status
                                    <?= h(
                                        dashboardStatusClass($status)
                                    ) ?>">

                                    <?= h($status) ?>

                                </span>

                            </div>

                            <div class="dash-rental-dates">

                                <div>

                                    <small>Pickup Date</small>

                                    <b>

                                        <?= h(
                                            date(
                                                'M j, Y',
                                                strtotime(
                                                    $booking['start_date']
                                                )
                                            )
                                        ) ?>

                                    </b>

                                </div>

                                <div>

                                    <small>Return Date</small>

                                    <b>

                                        <?= h(
                                            date(
                                                'M j, Y',
                                                strtotime(
                                                    $booking['end_date']
                                                )
                                            )
                                        ) ?>

                                    </b>

                                </div>

                            </div>

                            <?php if ($status === 'Overdue'): ?>

                                <div class="dash-overdue-message">

                                    Your scheduled return date has
                                    passed. Please arrange the
                                    vehicle's return.

                                </div>

                            <?php endif; ?>

                            <div class="dash-payment-summary">

                                <div>

                                    <span>Total Rental Fee</span>

                                    <b>
                                        <?= money($booking['total']) ?>
                                    </b>

                                </div>

                                <div>

                                    <span>Recorded Payments</span>

                                    <b>
                                        <?= money($booking['paid']) ?>
                                    </b>

                                </div>

                                <div>

                                    <span>Remaining Balance</span>

                                    <b>
                                        <?= money($balance) ?>
                                    </b>

                                </div>

                            </div>

                            <div class="dash-status-label">

                                <span>Payment Progress</span>

                                <strong>
                                    <?= number_format($progress, 0) ?>%
                                </strong>

                            </div>

                            <div class="dash-progress">

                                <div
                                    class="dash-progress-fill gold"
                                    style="width:<?= h($progress) ?>%"
                                ></div>

                            </div>

                            <a
                                href="?page=bookings"
                                class="dash-button"
                            >
                                View My Bookings
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    <?php endif; ?>

    <div class="dash-section-heading">

        <div>

            <h2>Booking Summary</h2>

            <p>
                Based on the original reservation statuses
            </p>

        </div>

    </div>

    <div class="dash-booking-grid">

        <?php foreach (
            $bookingCounts as $status => $count
        ): ?>

            <article class="dash-stat dash-booking-stat">

                <small>
                    <?= h($status) ?> Bookings
                </small>

                <h2><?= $count ?></h2>

            </article>

        <?php endforeach; ?>

    </div>

    <!-- =====================================
         ROLE-BASED QUICK LINKS
    ====================================== -->

    <div class="dash-section-heading">

        <h2>Quick Actions</h2>

    </div>

    <?php

    $quickLinks = match ($role) {

        'admin' => [

            [
                'cars',
                'Manage Cars',
                'Manage vehicle inventory'
            ],

            [
                'bookings',
                'Manage Bookings',
                'Monitor rental operations'
            ],

            [
                'users',
                'Manage Users',
                'Manage existing accounts'
            ],

            [
                'reports',
                'View Reports',
                'Review recorded payments'
            ],

            [
                'activity',
                'Activity Logs',
                'Monitor system activities'
            ]

        ],

        'cashier' => [

            [
                'process',
                'Process Payments',
                'Verify submitted payments'
            ],

            [
                'payments',
                'Payment History',
                'View payments and receipts'
            ]

        ],

        default => [

            [
                'browse',
                'Browse Cars',
                'Find your next rental vehicle'
            ],

            [
                'bookings',
                'My Bookings',
                'Manage your reservations'
            ],

            [
                'payments',
                'My Payments',
                'View your payments and receipts'
            ]

        ]

    };

    ?>

    <div class="dash-quick-grid">

        <?php foreach ($quickLinks as $link): ?>

            <a
                href="?page=<?= h($link[0]) ?>"
                class="dash-quick-link"
            >

                <div>

                    <strong><?= h($link[1]) ?></strong>

                    <small><?= h($link[2]) ?></small>

                </div>

                <span aria-hidden="true">&rarr;</span>

            </a>

        <?php endforeach; ?>

    </div>

</section>