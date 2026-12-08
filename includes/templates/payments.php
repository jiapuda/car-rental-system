<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit('Access denied.');
}

global $page, $role, $me, $menus;

$isReceipt = $page === 'receipt';
$isReport = $page === 'reports';

//retrieve payment records from the database

$sql = '
    SELECT
        p.*,
        b.user_id,
        c.name AS car,
        c.plate,
        u.name AS customer
    FROM payments p
    JOIN bookings b
        ON b.id = p.booking_id
    JOIN cars c
        ON c.id = b.car_id
    JOIN users u
        ON u.id = b.user_id
    WHERE 1 = 1
';

$params = [];

//Customers can only view their own payments.

if ($role === 'user') {
    $sql .= ' AND b.user_id = ?';
    $params[] = $me['id'];
}

/* Retrieve only the selected receipt. */

if ($isReceipt) {
    $sql .= ' AND p.id = ?';
    $params[] = (int) ($_GET['id'] ?? 0);
}

$sql .= ' ORDER BY p.id DESC';

$rows = q($sql, $params)->fetchAll();

$backPage = match ($role) {
    'admin' => 'reports',
    'cashier' => 'payments',
    default => 'payments'
};

$backLabel = match ($role) {
    'admin' => 'Back to Reports',
    'cashier' => 'Back to Payment History',
    default => 'Back to My Payments'
};

$pageTitle = $isReceipt
    ? 'Payment Receipt'
    : ($menus[$role][$page] ?? 'Payments');

/* ========================================
   REPORT TOTALS
======================================== */

$totalRecorded = 0;
$totalSimulated = 0;
$totalNonSimulated = 0;

if ($isReport) {
    foreach ($rows as $row) {
        $amount = (float) $row['amount'];

        $totalRecorded += $amount;

        if (!empty($row['is_simulated'])) {
            $totalSimulated += $amount;
        } else {
            $totalNonSimulated += $amount;
        }
    }
}

$receiptCssPath = dirname(__DIR__, 2)
    . '/receipt.css';

$receiptCssVersion = is_file($receiptCssPath)
    ? filemtime($receiptCssPath)
    : 1;

?>

<link
    rel="stylesheet"
    href="receipt.css?v=<?= h($receiptCssVersion) ?>"
>

<section class="payment-records-page <?= $isReceipt
    ? 'single-receipt-page'
    : 'payment-history-page' ?>">

    <!-- BACK NAVIGATION -->

    <?php if ($isReceipt): ?>

        <a
            href="?page=<?= h($backPage) ?>"
            class="receipt-back-link"
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="m12 19-7-7 7-7"/>
                <path d="M5 12h14"/>
            </svg>

            <?= h($backLabel) ?>

        </a>

    <?php endif; ?>

    <div class="receipt-page-heading">

        <div>

            <h1><?= h($pageTitle) ?></h1>

            <?php if (!$isReceipt && !$isReport): ?>

                <p class="receipt-page-subtitle">
                    View your recorded payments
                    and transaction receipts.
                </p>

            <?php endif; ?>

        </div>

        <?php if ($rows): ?>

            <button
                type="button"
                class="receipt-print-button"
                data-print
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    width="19"
                    height="19"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M6 9V3h12v6"/>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <rect x="6" y="14" width="12" height="8"/>
                </svg>

                Print / Save PDF

            </button>

        <?php endif; ?>

    </div>

    <?php if ($isReport): ?>

        <article class="receipt-report-summary">

            <div class="receipt-report-main">

                <small>
                    Total Recorded Payments
                    (includes simulations)
                </small>

                <h2>
                    <?= money($totalRecorded) ?>
                </h2>

            </div>

            <div class="receipt-report-breakdown">

                <div>
                    <span>Simulated Payments</span>

                    <strong>
                        <?= money($totalSimulated) ?>
                    </strong>
                </div>

                <div>
                    <span>Legacy / Non-demo Payments</span>

                    <strong>
                        <?= money($totalNonSimulated) ?>
                    </strong>
                </div>

            </div>

            <a
                href="?page=export"
                class="receipt-export-button"
            >
                Export CSV Report
            </a>

        </article>

    <?php endif; ?>

    <?php if (!$rows): ?>

        <article class="receipt-empty-state">

            <svg
                xmlns="http://www.w3.org/2000/svg"
                width="44"
                height="44"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.5"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M4 3h16v18l-4-2-4 2-4-2-4 2z"/>
                <path d="M8 8h8"/>
                <path d="M8 12h8"/>
            </svg>

            <h2>
                <?= $isReceipt
                    ? 'Receipt Not Found'
                    : 'No Payment Records' ?>
            </h2>

            <p>
                <?= $isReceipt
                    ? 'This receipt does not exist or you do not have permission to view it.'
                    : 'No payment records are available yet.' ?>
            </p>

            <?php if ($isReceipt): ?>

                <a
                    href="?page=<?= h($backPage) ?>"
                    class="receipt-view-button"
                >
                    <?= h($backLabel) ?>
                </a>

            <?php endif; ?>

        </article>

    <?php endif; ?>

    <div class="receipt-grid <?= $isReceipt
        ? 'receipt-grid-single'
        : '' ?>">

        <?php foreach ($rows as $row): ?>

            <?php

            $isSimulated = !empty(
                $row['is_simulated']
            );

            $timestamp = strtotime(
                $row['created_at']
            );

            $paymentDate = $timestamp !== false
                ? date('F j, Y', $timestamp)
                : $row['created_at'];

            $paymentTime = $timestamp !== false
                ? date('g:i A', $timestamp)
                : '';

            ?>

            <article class="payment-receipt-card">

                <!-- RECEIPT HEADER -->

                <div class="receipt-card-header">

                    <div class="receipt-brand">

                        <img
                            src="assets/images/carlogo.png"
                            alt="Car Rental System Logo"
                            class="receipt-logo"
                        >

                        <div>

                            <h2>Car Rental System</h2>

                            <span class="receipt-number">
                                Receipt #<?= h($row['id']) ?>
                            </span>

                        </div>

                    </div>

                    <div
                        class="receipt-approved-icon"
                        title="Payment recorded"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            width="26"
                            height="26"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <circle cx="12" cy="12" r="10"/>
                            <path d="m8 12 3 3 5-6"/>
                        </svg>
                    </div>

                </div>

                <!-- PAYMENT AMOUNT -->

                <div class="receipt-amount-section">

                    <span class="receipt-amount-label">
                        Payment Amount
                    </span>

                    <div class="receipt-payment-amount">
                        <?= money($row['amount']) ?>
                    </div>

                    <span class="receipt-approved-status">

                        <span
                            class="receipt-status-dot"
                            aria-hidden="true"
                        ></span>

                        <?= $isSimulated
                            ? 'Payment Approved'
                            : 'Payment Recorded' ?>

                    </span>

                </div>

                <!-- RECEIPT INFORMATION -->

                <dl class="receipt-information">

                    <div class="receipt-info-row">

                        <dt>Customer</dt>

                        <dd>
                            <?= h($row['customer']) ?>
                        </dd>

                    </div>

                    <div class="receipt-info-row">

                        <dt>Car Model</dt>

                        <dd>
                            <?= h($row['car']) ?>
                        </dd>

                    </div>

                    <div class="receipt-info-row">

                        <dt>Plate Number</dt>

                        <dd>
                            <?= h($row['plate']) ?>
                        </dd>

                    </div>

                    <div class="receipt-info-row">

                        <dt>Payment Method</dt>

                        <dd>

                            <span class="receipt-method">

                                <?= h($row['method']) ?>

                            </span>

                        </dd>

                    </div>

                    <div class="receipt-info-row">

                        <dt>Payment Date</dt>

                        <dd>
                            <?= h($paymentDate) ?>
                        </dd>

                    </div>

                    <?php if ($paymentTime !== ''): ?>

                        <div class="receipt-info-row">

                            <dt>Payment Time</dt>

                            <dd>
                                <?= h($paymentTime) ?>
                            </dd>

                        </div>

                    <?php endif; ?>

                </dl>

                <!-- SIMULATION NOTICE -->

                <?php if ($isSimulated): ?>

                    <div class="receipt-simulation-note">

                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            width="16"
                            height="16"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M12 11v5"/>
                            <path d="M12 8h.01"/>
                        </svg>

                        <span>
                            Simulated payment.
                            No actual money was transferred.
                        </span>

                    </div>

                <?php endif; ?>

                <?php if ($isReceipt): ?>

                    <div class="receipt-card-footer">

                        <p>
                            Thank you for choosing
                            Car Rental System.
                        </p>

                        <small>
                            Please keep this receipt
                            for your records.
                        </small>

                    </div>

                <?php else: ?>

                    <div class="receipt-card-actions">

                        <a
                            href="?page=receipt&id=<?= h($row['id']) ?>"
                            class="receipt-view-button"
                        >
                            View Receipt

                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="18"
                                height="18"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M5 12h14"/>
                                <path d="m12 5 7 7-7 7"/>
                            </svg>

                        </a>

                    </div>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    </div>

</section>