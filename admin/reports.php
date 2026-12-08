<?php

if (
    !defined('CAR_RENTAL_ENTRY') ||
    ($role ?? '') !== 'admin'
) {
    http_response_code(403);
    exit('Access denied.');
}

/* ========================================
   PRESERVE ORIGINAL REPORT INTERFACE
======================================== */

if (($_GET['view'] ?? '') === 'receipts') {

    ?>

    <div style="margin-bottom: 20px;">

        <a href="?page=reports">
            &larr; Back to Reports & Analytics
        </a>

    </div>

    <?php

    require dirname(__DIR__) .
        '/includes/templates/payments.php';

    return;

}

/* ========================================
   REPORT DATA
======================================== */

$filters = reportFilters();

$categories = reportCategories();

$report = buildAdminReport($filters);

$selectedReport = $filters['report'];

$exportUrl = '?' . http_build_query([
    'page' => 'export',
    'report' => $selectedReport,
    'start' => $filters['start'],
    'end' => $filters['end'],
    'search' => $filters['search']
]);

/* ========================================
   REPORT DESCRIPTIONS
======================================== */

$descriptions = [

    'payments' =>
        'Review recorded payment transactions, including simulated payments.',

    'bookings' =>
        'Monitor reservations and their current rental statuses.',

    'vehicles' =>
        'Compare vehicle reservations, recorded pickups and scheduled rental days.',

    'methods' =>
        'Compare recorded payments across available and historical payment methods.',

    'balances' =>
        'Review pending and confirmed bookings with unpaid rental balances.',

    'overdue' =>
        'Monitor vehicles that have not been returned after their scheduled return date.'

];

$dateLabels = [

    'payments' => 'Payment date',

    'bookings' => 'Reservation creation date',

    'vehicles' => 'Reservation creation date',

    'methods' => 'Payment date',

    'balances' => 'Reservation creation date',

    'overdue' => 'Scheduled return date'

];

/* ========================================
   REPORT STYLESHEET
======================================== */

$reportsCssPath = dirname(__DIR__) .
    '/reports.css';

$reportsCssVersion = is_file($reportsCssPath)
    ? filemtime($reportsCssPath)
    : 1;

?>

<link
    rel="stylesheet"
    href="reports.css?v=<?= h($reportsCssVersion) ?>"
>

<section class="admin-reports">

    <!-- PAGE HEADING -->

    <div class="report-heading">

        <div>

            <span class="report-eyebrow">
                ADMIN PORTAL
            </span>

            <h1>Reports &amp; Analytics</h1>

            <p>
                Monitor rental operations
                and recorded transactions.
            </p>

        </div>

        <a
            href="?page=reports&view=receipts"
            class="report-secondary report-no-print"
        >
            Receipt Cards
        </a>

    </div>


    <!-- REPORT NAVIGATION -->

    <div class="report-tabs report-no-print">

        <?php foreach (
            $categories as $key => $label
        ): ?>

            <?php

            $categoryUrl = '?' . http_build_query([
                'page' => 'reports',
                'report' => $key,
                'start' => $filters['start'],
                'end' => $filters['end']
            ]);

            ?>

            <a
                href="<?= h($categoryUrl) ?>"
                class="report-tab <?= $selectedReport === $key
                    ? 'active'
                    : '' ?>"
                <?= $selectedReport === $key
                    ? 'aria-current="page"'
                    : '' ?>
            >

                <?= h($label) ?>

            </a>

        <?php endforeach; ?>

    </div>


    <!-- REPORT FILTERS -->

    <article class="report-panel report-no-print">

        <h2>Report Filters</h2>

        <p>

            Filter by:

            <?= h($dateLabels[$selectedReport]) ?>

        </p>

        <form method="get" class="report-filter-form">

            <input
                type="hidden"
                name="page"
                value="reports"
            >

            <input
                type="hidden"
                name="report"
                value="<?= h($selectedReport) ?>"
            >

            <div class="report-filter-grid">

                <label>

                    Start Date

                    <input
                        type="date"
                        name="start"
                        value="<?= h($filters['start']) ?>"
                    >

                </label>

                <label>

                    End Date

                    <input
                        type="date"
                        name="end"
                        value="<?= h($filters['end']) ?>"
                    >

                </label>

                <label>

                    Search Records

                    <input
                        type="search"
                        name="search"
                        maxlength="100"
                        placeholder="Vehicle, plate, customer..."
                        value="<?= h($filters['search']) ?>"
                    >

                </label>

            </div>

            <div class="report-filter-actions">

                <button type="submit">
                    Apply Filters
                </button>

                <a
                    href="?page=reports&report=<?= h($selectedReport) ?>"
                    class="report-secondary"
                >
                    Clear Filters
                </a>

            </div>

        </form>

    </article>


    <!-- VALIDATION ERROR -->

    <?php if ($filters['error'] !== ''): ?>

        <p class="error">

            <?= h($filters['error']) ?>

        </p>

    <?php else: ?>


        <!-- REPORT SUMMARY -->

        <div class="report-section-heading">

            <h2>

                <?= h($categories[$selectedReport]) ?>

                Overview

            </h2>

            <p>

                <?= h($descriptions[$selectedReport]) ?>

            </p>

        </div>

        <div class="report-stat-grid">

            <?php foreach (
                $report['stats'] as $label => $value
            ): ?>

                <article class="report-stat">

                    <small>

                        <?= h($label) ?>

                    </small>

                    <h2>

                        <?= h($value) ?>

                    </h2>

                </article>

            <?php endforeach; ?>

        </div>


        <!-- REPORT TABLE -->

        <article class="report-panel report-results">

            <div class="report-table-heading">

                <div>

                    <h2>

                        <?= h($categories[$selectedReport]) ?>

                        Report

                    </h2>

                    <p>

                        <?= count($report['rows']) ?>

                        matching records

                    </p>

                </div>

                <div class="report-table-actions report-no-print">

                    <button
                        type="button"
                        data-print
                        class="report-secondary"
                    >
                        Print / Save PDF
                    </button>

                    <a
                        href="<?= h($exportUrl) ?>"
                        class="report-primary"
                    >
                        Export CSV
                    </a>

                </div>

            </div>


            <!-- REPORT PERIOD -->

            <div class="report-period">

                <span>

                    <b>From:</b>

                    <?= h(
                        $filters['start'] ?: 'All dates'
                    ) ?>

                </span>

                <span>

                    <b>To:</b>

                    <?= h(
                        $filters['end'] ?: 'All dates'
                    ) ?>

                </span>

                <span>

                    <b>Date basis:</b>

                    <?= h($dateLabels[$selectedReport]) ?>

                </span>

                <?php if ($filters['search'] !== ''): ?>

                    <span>

                        <b>Search:</b>

                        <?= h($filters['search']) ?>

                    </span>

                <?php endif; ?>

            </div>


            <!-- REPORT NOTES -->

            <?php if (
                in_array(
                    $selectedReport,
                    ['payments', 'methods'],
                    true
                )
            ): ?>

                <p class="report-note">

                    Recorded amounts include simulated
                    payments. Simulated transactions
                    do not represent actual money transfers.

                </p>

            <?php elseif ($selectedReport === 'vehicles'): ?>

                <p class="report-note">

                    Booked days represent scheduled rental
                    duration for confirmed and completed
                    reservations, not actual vehicle usage.

                </p>

            <?php elseif ($selectedReport === 'balances'): ?>

                <p class="report-note">

                    Remaining balances use all recorded
                    payments for each matching booking.
                    Pending payment requests are excluded.

                </p>

            <?php endif; ?>


            <!-- EMPTY STATE -->

            <?php if (!$report['rows']): ?>

                <div class="report-empty">

                    <svg
                        width="44"
                        height="44"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.5"
                        aria-hidden="true"
                    >
                        <rect
                            x="5"
                            y="3"
                            width="14"
                            height="18"
                            rx="2"
                        />

                        <path d="M9 8h6M9 12h6M9 16h4"/>

                    </svg>

                    <h3>No Matching Records</h3>

                    <p>

                        There are no records matching
                        your selected report and filters.

                    </p>

                </div>

            <?php else: ?>


                <!-- TABLE -->

                <div class="report-table-wrap">

                    <table class="report-table">

                        <thead>

                            <tr>

                                <?php foreach (
                                    $report['headers'] as $heading
                                ): ?>

                                    <th scope="col">

                                        <?= h($heading) ?>

                                    </th>

                                <?php endforeach; ?>

                                <?php if (
                                    $selectedReport === 'payments'
                                ): ?>

                                    <th
                                        scope="col"
                                        class="report-no-print"
                                    >
                                        Action
                                    </th>

                                <?php endif; ?>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $report['rows'] as $index => $row
                            ): ?>

                                <tr>

                                    <?php foreach (
                                        $row as $column => $value
                                    ): ?>

                                        <?php

                                        $heading =
                                            $report['headers'][$column];

                                        $moneyColumns = [
                                            'Amount',
                                            'Rental Fee',
                                            'Recorded Payments',
                                            'Remaining Balance',
                                            'Recorded Amount',
                                            'Simulated Amount',
                                            'Non-simulated Amount'
                                        ];

                                        $isMoney = in_array(
                                            $heading,
                                            $moneyColumns,
                                            true
                                        );

                                        ?>

                                        <td class="<?= $isMoney
                                            ? 'report-money'
                                            : '' ?>">

                                            <?php if (
                                                $heading === 'Status'
                                            ): ?>

                                                <?php

                                                $statusClass = match (
                                                    $value
                                                ) {

                                                    'Completed' =>
                                                        'success',

                                                    'Confirmed',
                                                    'Ready for Pickup' =>
                                                        'info',

                                                    'Ongoing' =>
                                                        'ongoing',

                                                    'Cancelled',
                                                    'Overdue' =>
                                                        'danger',

                                                    default =>
                                                        'pending'

                                                };

                                                ?>

                                                <span class="report-status <?= h($statusClass) ?>">

                                                    <?= h($value) ?>

                                                </span>

                                            <?php elseif ($isMoney): ?>

                                                <?= money($value) ?>

                                            <?php else: ?>

                                                <?= h($value) ?>

                                            <?php endif; ?>

                                        </td>

                                    <?php endforeach; ?>


                                    <!-- EXISTING RECEIPT ACCESS -->

                                    <?php if (
                                        $selectedReport === 'payments'
                                    ): ?>

                                        <td class="report-no-print">

                                            <a
                                                class="report-receipt-link"
                                                href="?page=receipt&id=<?= h(
                                                    $report['receipt_ids'][$index]
                                                ) ?>"
                                            >

                                                View Receipt

                                            </a>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>


            <!-- REPORT FOOTER -->

            <div class="report-footer">

                <small>

                    Generated on

                    <?= h(date('F j, Y - g:i A')) ?>

                </small>

                <small>

                    Car Rental System

                </small>

            </div>

        </article>

    <?php endif; ?>

</section>