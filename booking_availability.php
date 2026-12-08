<?php

define('CAR_RENTAL_ENTRY', true);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/db.php';
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/bookings.php';

function availabilityResponse(array $data, int $status = 200): never
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        availabilityResponse([
            'success' => false,
            'message' => 'Invalid request method.'
        ], 405);
    }

    /* CUSTOMER AUTHENTICATION */

    $me = isset($_SESSION['uid'])
        ? q(
            'SELECT id, role FROM users
             WHERE id = ? AND active = 1',
            [$_SESSION['uid']]
        )->fetch()
        : false;

    if (!$me || $me['role'] !== 'user') {
        availabilityResponse([
            'success' => false,
            'message' => 'Please log in as a customer.'
        ], 403);
    }

    session_write_close();

    /* GET REQUEST INFORMATION */

    $carId = filter_var(
        getInput('car_id'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 2147483647]]
    );

    $start = getInput('start');
    $end = getInput('end');

    if (!$carId || $carId <= 0) {
        fail('Invalid vehicle selected.');
    }

    $days = validateRentalDates($start, $end);

    /* GET VEHICLE */

    $car = q(
        'SELECT id, name, rate
         FROM cars
         WHERE id = ?
         AND active = 1',
        [$carId]
    )->fetch();

    if (!$car) {
        availabilityResponse([
            'success' => true,
            'available' => false,
            'message' => 'This vehicle is unavailable.'
        ]);
    }

    /* CHECK EXISTING RESERVATIONS */

    $available = isCarAvailable(
        $carId,
        $start,
        $end
    );

    $summary = rentalSummary(
        $car['rate'],
        $days
    );

    availabilityResponse([
        'success' => true,
        'available' => $available,
        'message' => $available
            ? 'Vehicle is available for your selected dates.'
            : 'Vehicle is unavailable for the selected dates. It may already be reserved or awaiting return. Please choose different dates or another vehicle.',
        'summary' => $summary
    ]);

} catch (PDOException $e) {

    error_log($e->getMessage());

    availabilityResponse([
        'success' => false,
        'message' => 'Unable to check availability. Please try again.'
    ], 500);

} catch (Throwable $e) {

    if (get_class($e) === RuntimeException::class) {
        availabilityResponse([
            'success' => false,
            'message' => $e->getMessage()
        ], 400);
    }

    error_log('Availability API: ' . $e->getMessage());

    availabilityResponse([
        'success' => false,
        'message' => 'Unable to check availability. Please try again.'
    ], 500);
}