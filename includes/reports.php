<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit('Access denied.');
}

global $page, $me, $role;

function reportCategories(): array
{
    return [
        'payments' => 'Payments',
        'bookings' => 'Bookings',
        'vehicles' => 'Vehicle Utilization',
        'methods' => 'Payment Methods',
        'balances' => 'Outstanding Balances',
        'overdue' => 'Overdue Rentals'
    ];
}

function reportDate(mixed $value): string
{
    if (!is_string($value) || $value === '') {
        return '';
    }

    $date = DateTime::createFromFormat(
        '!Y-m-d',
        $value
    );

    if (!$date || $date->format('Y-m-d') !== $value) {
        return '';
    }

    return $value;
}

function reportFilters(): array
{
    $categories = reportCategories();

    $type = $_GET['report'] ?? 'payments';

    if (
        !is_string($type) ||
        !isset($categories[$type])
    ) {
        $type = 'payments';
    }

    $start = reportDate($_GET['start'] ?? '');
    $end = reportDate($_GET['end'] ?? '');

    $search = $_GET['search'] ?? '';

    $search = is_string($search)
        ? substr(trim($search), 0, 100)
        : '';

    $error = '';

    if (
        (!empty($_GET['start']) && $start === '') ||
        (!empty($_GET['end']) && $end === '')
    ) {
        $error = 'Please select valid dates.';
    }

    if ($start && $end && $start > $end) {
        $error = 'Start date cannot be after end date.';
    }

    return [
        'report' => $type,
        'start' => $start,
        'end' => $end,
        'search' => $search,
        'error' => $error
    ];
}

function reportDateConditions(
    string $column,
    array $filters,
    array &$params
): string {

    $sql = '';

    if ($filters['start'] !== '') {
        $sql .= " AND $column >= ?";
        $params[] = $filters['start'];
    }

    if ($filters['end'] !== '') {
        $sql .= " AND $column < DATE_ADD(?, INTERVAL 1 DAY)";
        $params[] = $filters['end'];
    }

    return $sql;
}

function reportSearchConditions(
    array $columns,
    array $filters,
    array &$params
): string {

    if ($filters['search'] === '') {
        return '';
    }

    $conditions = [];

    foreach ($columns as $column) {
        $conditions[] = "$column LIKE ?";
        $params[] = '%' . $filters['search'] . '%';
    }

    return ' AND (' .
        implode(' OR ', $conditions) .
        ')';
}

function reportRentalStatus(array $booking): string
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

    if (
        (float) $booking['paid'] >=
        requiredDownPayment($booking['total'])
    ) {
        return 'Ready for Pickup';
    }

    return 'Confirmed';
}

function reportPaymentRows(array $filters): array
{
    $params = [];

    $sql = "
        SELECT
            p.id,
            p.created_at,
            p.amount,
            p.method,
            p.is_simulated,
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
    ";

    $sql .= reportDateConditions(
        'p.created_at',
        $filters,
        $params
    );

    $sql .= reportSearchConditions(
        [
            'c.name',
            'c.plate',
            'u.name',
            'p.method',
            'p.id'
        ],
        $filters,
        $params
    );

    $sql .= ' ORDER BY p.id DESC';

    return q($sql, $params)->fetchAll();
}

function reportBookingRows(array $filters): array
{
    $params = [];

    $where = '1 = 1';

    if ($filters['report'] === 'balances') {

        $where .= "
            AND b.status IN (
                'Pending',
                'Confirmed',
                'Completed'
            )
        ";
    }

    if ($filters['report'] === 'overdue') {

        $where .= "
            AND b.status = 'Confirmed'
            AND b.picked_up_at IS NOT NULL
            AND b.returned_at IS NULL
            AND b.end_date < ?
        ";

        $params[] = date('Y-m-d');
    }

    $dateColumn = $filters['report'] === 'overdue'
        ? 'b.end_date'
        : 'b.created_at';

    $where .= reportDateConditions(
        $dateColumn,
        $filters,
        $params
    );

    $where .= reportSearchConditions(
        [
            'c.name',
            'c.plate',
            'u.name',
            'u.email',
            'b.status'
        ],
        $filters,
        $params
    );

    $rows = bookings($where, $params);

    foreach ($rows as &$row) {

        $row['rental_status'] =
            reportRentalStatus($row);

        $row['balance'] = max(
            0,
            round(
                (float) $row['total'] -
                (float) $row['paid'],
                2
            )
        );
    }

    unset($row);

    /* ONLY DISPLAY BOOKINGS WITH UNPAID BALANCES */

    if ($filters['report'] === 'balances') {

        $rows = array_values(
            array_filter(
                $rows,
                fn($row) => $row['balance'] > 0
            )
        );
    }

    return $rows;
}

function reportVehicleRows(array $filters): array
{
    $params = [];

    $sql = "
        SELECT
            c.id,
            c.name AS car,
            c.plate,
            c.type,
            c.active,

            COUNT(b.id) AS reservations,

            COALESCE(
                SUM(
                    CASE
                        WHEN b.picked_up_at IS NOT NULL
                        THEN 1
                        ELSE 0
                    END
                ), 0
            ) AS actual_rentals,

            COALESCE(
                SUM(
                    DATEDIFF(
                        b.end_date,
                        b.start_date
                    )
                ), 0
            ) AS booked_days

        FROM cars c

        LEFT JOIN bookings b

            ON b.car_id = c.id

            AND b.status IN (
                'Confirmed',
                'Completed'
            )
    ";

    $sql .= reportDateConditions(
        'b.created_at',
        $filters,
        $params
    );

    $sql .= ' WHERE 1 = 1';

    $sql .= reportSearchConditions(
        [
            'c.name',
            'c.plate',
            'c.type'
        ],
        $filters,
        $params
    );

    $sql .= "
        GROUP BY
            c.id,
            c.name,
            c.plate,
            c.type,
            c.active

        ORDER BY
            reservations DESC,
            booked_days DESC,
            c.name ASC
    ";

    return q($sql, $params)->fetchAll();
}

function reportMethodRows(array $filters): array
{
    $payments = reportPaymentRows($filters);

    $methods = [];

    foreach ($payments as $payment) {

        $method = $payment['method'];

        if (!isset($methods[$method])) {

            $methods[$method] = [
                'method' => $method,
                'transactions' => 0,
                'total' => 0,
                'simulated' => 0,
                'non_simulated' => 0
            ];
        }

        $amount = (float) $payment['amount'];

        $methods[$method]['transactions']++;

        $methods[$method]['total'] += $amount;

        if ($payment['is_simulated']) {

            $methods[$method]['simulated'] +=
                $amount;

        } else {

            $methods[$method]['non_simulated'] +=
                $amount;
        }
    }

    $rows = array_values($methods);

    usort(
        $rows,
        fn($a, $b) => $b['total'] <=> $a['total']
    );

    return $rows;
}

function buildAdminReport(array $filters): array
{
    $headers = [];
    $rows = [];
    $stats = [];
    $receiptIds = [];

    if ($filters['error'] !== '') {

        return [
            'headers' => [],
            'rows' => [],
            'stats' => [],
            'receipt_ids' => []
        ];
    }

    switch ($filters['report']) {

        /* ========================================
           PAYMENT REPORT
        ======================================== */

        case 'payments':

            $payments = reportPaymentRows($filters);

            $recorded = 0;
            $simulated = 0;
            $nonSimulated = 0;

            $headers = [
                'Receipt',
                'Date',
                'Vehicle',
                'Plate Number',
                'Customer',
                'Method',
                'Amount',
                'Transaction Mode'
            ];

            foreach ($payments as $payment) {

                $amount = (float) $payment['amount'];

                $recorded += $amount;

                if ($payment['is_simulated']) {
                    $simulated += $amount;
                } else {
                    $nonSimulated += $amount;
                }

                $rows[] = [
                    '#' . $payment['id'],
                    $payment['created_at'],
                    $payment['car'],
                    $payment['plate'],
                    $payment['customer'],
                    $payment['method'],
                    number_format($amount, 2, '.', ''),
                    $payment['is_simulated']
                        ? 'Simulation'
                        : 'Legacy / non-demo'
                ];

                $receiptIds[] = $payment['id'];
            }

            $stats = [
                'Recorded Payments' => money($recorded),
                'Simulated Payments' => money($simulated),
                'Non-simulated Payments' => money($nonSimulated),
                'Transactions' => count($payments)
            ];

            break;

        /* ========================================
           BOOKING REPORT
        ======================================== */

        case 'bookings':

            $bookings = reportBookingRows($filters);

            $counts = [
                'Pending' => 0,
                'Confirmed' => 0,
                'Completed' => 0,
                'Cancelled' => 0
            ];

            $headers = [
                'Vehicle',
                'Plate Number',
                'Customer',
                'Pickup Date',
                'Return Date',
                'Rental Fee',
                'Recorded Payments',
                'Status'
            ];

            foreach ($bookings as $booking) {

                $counts[$booking['status']]++;

                $rows[] = [
                    $booking['car'],
                    $booking['plate'],
                    $booking['customer'],
                    $booking['start_date'],
                    $booking['end_date'],
                    $booking['total'],
                    $booking['paid'],
                    $booking['rental_status']
                ];
            }

            $stats = [
                'Total Bookings' => count($bookings),
                'Pending' => $counts['Pending'],
                'Confirmed' => $counts['Confirmed'],
                'Completed' => $counts['Completed'],
                'Cancelled' => $counts['Cancelled']
            ];

            break;


        case 'vehicles':

            $vehicles = reportVehicleRows($filters);

            $reservedVehicles = 0;
            $totalReservations = 0;
            $actualRentals = 0;

            $headers = [
                'Vehicle',
                'Plate Number',
                'Type',
                'Inventory Status',
                'Reservations',
                'Recorded Pickups',
                'Booked Days'
            ];

            foreach ($vehicles as $vehicle) {

                if ($vehicle['reservations'] > 0) {
                    $reservedVehicles++;
                }

                $totalReservations +=
                    (int) $vehicle['reservations'];

                $actualRentals +=
                    (int) $vehicle['actual_rentals'];

                $rows[] = [
                    $vehicle['car'],
                    $vehicle['plate'],
                    $vehicle['type'],
                    $vehicle['active']
                        ? 'Active'
                        : 'Inactive',
                    $vehicle['reservations'],
                    $vehicle['actual_rentals'],
                    $vehicle['booked_days']
                ];
            }

            $stats = [
                'Matching Vehicles' => count($vehicles),
                'Reserved Vehicles' => $reservedVehicles,
                'Confirmed / Completed' => $totalReservations,
                'Recorded Pickups' => $actualRentals
            ];

            break;

        case 'methods':

            $methods = reportMethodRows($filters);

            $total = array_sum(
                array_column($methods, 'total')
            );

            $transactions = array_sum(
                array_column($methods, 'transactions')
            );

            $simulated = array_sum(
                array_column($methods, 'simulated')
            );

            $headers = [
                'Payment Method',
                'Transactions',
                'Recorded Amount',
                'Simulated Amount',
                'Non-simulated Amount',
                'Amount Share'
            ];

            foreach ($methods as $method) {

                $percentage = $total > 0
                    ? $method['total'] / $total * 100
                    : 0;

                $rows[] = [
                    $method['method'],
                    $method['transactions'],
                    number_format(
                        $method['total'],
                        2,
                        '.',
                        ''
                    ),
                    number_format(
                        $method['simulated'],
                        2,
                        '.',
                        ''
                    ),
                    number_format(
                        $method['non_simulated'],
                        2,
                        '.',
                        ''
                    ),
                    number_format($percentage, 1) . '%'
                ];
            }

            $stats = [
                'Payment Methods' => count($methods),
                'Transactions' => $transactions,
                'Recorded Payments' => money($total),
                'Simulated Payments' => money($simulated)
            ];

            break;

        /* ========================================
           OUTSTANDING BALANCES

           Completed rentals remain included
           until their remaining balances are paid.
        ======================================== */

        case 'balances':

            $bookings = reportBookingRows($filters);

            $outstanding = 0;

            $headers = [
                'Vehicle',
                'Plate Number',
                'Customer',
                'Email',
                'Rental Fee',
                'Recorded Payments',
                'Remaining Balance',
                'Status'
            ];

            foreach ($bookings as $booking) {

                $outstanding += $booking['balance'];

                $rows[] = [
                    $booking['car'],
                    $booking['plate'],
                    $booking['customer'],
                    $booking['email'],
                    $booking['total'],
                    $booking['paid'],
                    number_format(
                        $booking['balance'],
                        2,
                        '.',
                        ''
                    ),
                    $booking['rental_status']
                ];
            }

            $stats = [
                'Unpaid Bookings' => count($bookings),
                'Outstanding Balance' => money($outstanding)
            ];

            break;

        case 'overdue':

            $bookings = reportBookingRows($filters);

            $today = new DateTime(date('Y-m-d'));

            $totalOverdueDays = 0;

            $headers = [
                'Vehicle',
                'Plate Number',
                'Customer',
                'Email',
                'Actual Pickup',
                'Expected Return',
                'Days Overdue',
                'Status'
            ];

            foreach ($bookings as $booking) {

                $returnDate = new DateTime(
                    $booking['end_date']
                );

                $days = (int) $returnDate
                    ->diff($today)
                    ->days;

                $totalOverdueDays += $days;

                $rows[] = [
                    $booking['car'],
                    $booking['plate'],
                    $booking['customer'],
                    $booking['email'],
                    $booking['picked_up_at'],
                    $booking['end_date'],
                    $days,
                    'Overdue'
                ];
            }

            $stats = [
                'Overdue Rentals' => count($bookings),
                'Total Overdue Days' => $totalOverdueDays
            ];

            break;
    }

    return [
        'headers' => $headers,
        'rows' => $rows,
        'stats' => $stats,
        'receipt_ids' => $receiptIds
    ];
}

function reportCsvCell(mixed $value): string
{
    $value = (string) $value;

    if (
        preg_match(
            '/^[\s]*[=+\-@]|^[\t\r\n]/u',
            $value
        )
    ) {
        return "'" . $value;
    }

    return $value;
}

if ($page === 'export') {

    if (!$me || $role !== 'admin') {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!isset($_GET['report'])) {

        $rows = q(
            'SELECT
                id,
                created_at,
                amount,
                method,
                is_simulated
             FROM payments'
        )->fetchAll();

        header('Content-Type: text/csv; charset=UTF-8');

        header(
            'Content-Disposition: attachment; filename="payments.csv"'
        );

        $file = fopen('php://output', 'w');

        fputcsv(
            $file,
            [
                'Receipt',
                'Date',
                'Amount',
                'Method',
                'Transaction mode'
            ]
        );

        foreach ($rows as $row) {

            fputcsv(
                $file,
                [
                    $row['id'],
                    $row['created_at'],
                    $row['amount'],
                    $row['method'],
                    $row['is_simulated']
                        ? 'Simulation'
                        : 'Legacy / non-demo'
                ]
            );
        }

        fclose($file);
        exit;
    }

    $filters = reportFilters();

    if ($filters['error'] !== '') {
        http_response_code(400);
        exit($filters['error']);
    }

    $report = buildAdminReport($filters);

    $filename = $filters['report'] .
        '-report-' .
        date('Y-m-d') .
        '.csv';

    header('Content-Type: text/csv; charset=UTF-8');

    header(
        'Content-Disposition: attachment; filename="' .
        $filename .
        '"'
    );

    $file = fopen('php://output', 'w');

    fwrite($file, "\xEF\xBB\xBF");

    fputcsv($file, $report['headers']);

    foreach ($report['rows'] as $row) {

        fputcsv(
            $file,
            array_map('reportCsvCell', $row)
        );
    }

    fclose($file);
    exit;
}