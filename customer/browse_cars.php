<?php

if (
    !defined('CAR_RENTAL_ENTRY') ||
    ($role ?? '') !== 'user'
) {
    http_response_code(403);
    exit('Access denied.');
}

$today = date('Y-m-d');

$search = getInput('search');
$type = getInput('type');
$trans = getInput('trans');
$max = getInput('max');
$start = getInput('start');
$end = getInput('end');

$filterError = '';
$validDates = false;

if ($start !== '' || $end !== '') {

    try {

        validateRentalDates($start, $end);

        $validDates = true;

    } catch (Throwable $e) {

        $filterError = $e->getMessage();
    }
}

if (
    $max !== '' &&
    (!is_numeric($max) || (float) $max < 0)
) {
    $filterError = 'Enter a valid maximum daily price.';
}

?>

<h1>Browse Cars</h1>

<p>Find the perfect car for your trip.</p>

<form class="filters" method="get"
      data-rental-filter>

    <input type="hidden"
           name="page"
           value="browse">

    <input
        name="search"
        placeholder="Search car model"
        value="<?= h($search) ?>"
    >

    <?php

    options(
        'type',
        [
            'All types',
            'Sedan',
            'SUV',
            'MPV',
            'Hatchback',
            'Pickup',
            'Van'
        ],
        $type
    );

    options(
        'trans',
        [
            'All transmissions',
            'Automatic',
            'Manual'
        ],
        $trans
    );

    ?>

    <input
        type="number"
        name="max"
        min="0"
        step="0.01"
        placeholder="Maximum daily price"
        value="<?= h($max) ?>"
    >

    <label>
        Pickup Date

        <input
            type="date"
            name="start"
            min="<?= h($today) ?>"
            value="<?= h($start) ?>"
        >
    </label>

    <label>
        Return Date

        <input
            type="date"
            name="end"
            min="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>"
            value="<?= h($end) ?>"
        >
    </label>

    <button type="submit">
        Filter Cars
    </button>

    <a href="index.php?page=browse"
       class="clear-car-filters">
        Clear Filters
    </a>

</form>

<?php if ($filterError): ?>

    <p class="error">
        <?= h($filterError) ?>
    </p>

<?php endif; ?>

<?php

$cars = [];

if (!$filterError) {

    $sql = 'SELECT * FROM cars WHERE active = 1';

    $args = [];

    if ($search !== '') {

        $sql .= ' AND name LIKE ?';

        $args[] = '%' . $search . '%';
    }

    if ($type !== '' && $type !== 'All types') {

        $sql .= ' AND type = ?';

        $args[] = $type;
    }

    if ($trans !== '' && $trans !== 'All transmissions') {

        $sql .= ' AND transmission = ?';

        $args[] = $trans;
    }

    if ($max !== '') {

        $sql .= ' AND rate <= ?';

        $args[] = $max;
    }

    if ($validDates) {

        $sql .= "
            AND NOT EXISTS (
                SELECT 1
                FROM bookings b
                WHERE b.car_id = cars.id
                AND b.status IN ('Pending', 'Confirmed')
                AND ((b.start_date < ? AND b.end_date > ?)
                     OR (b.picked_up_at IS NOT NULL AND b.returned_at IS NULL AND b.end_date <= CURRENT_DATE))
            )";

        $args[] = $end;
        $args[] = $start;
    }

    $sql .= ' ORDER BY type, name';

    $cars = q($sql, $args)->fetchAll();
}

?>

<div class="browse-results-heading">

    <h2>Rental Vehicles</h2>

    <span>
        <?= count($cars) ?> vehicle(s) found
    </span>

</div>

<div class="browse-car-grid">

    <?php foreach ($cars as $car): ?>

        <?php $carId = (int) $car['id']; ?>

        <article class="browse-car-card">

            <?php photos($carId); ?>

            <h2><?= h($car['name']) ?></h2>

            <div class="browse-car-specifications">

                <p>
                    Type:
                    <?= h($car['type']) ?>
                </p>

                <p>
                    Color:
                    <?= h($car['color']) ?>
                </p>

                <p>
                    Transmission:
                    <?= h($car['transmission']) ?>
                </p>

            </div>

            <strong>
                <?= money($car['rate']) ?> / day
            </strong>

            <?php if ($validDates): ?>

                <p class="filtered-availability">
                    Available for selected dates
                </p>

            <?php endif; ?>

            <button
                type="button"
                class="view-car-button"
                data-view-car="car-details-<?= $carId ?>"
            >
                View Car Details
            </button>

            <button
                type="button"
                class="reserve-car-button"
                data-open-booking="booking-<?= $carId ?>"
            >
                Reserve Car
            </button>

            <!-- VEHICLE DETAILS MODAL -->

            <dialog
                class="car-details-dialog"
                id="car-details-<?= $carId ?>"
                aria-label="Vehicle details"
            >

                <button
                    type="button"
                    class="car-details-close"
                    data-close-car
                    aria-label="Close details"
                >
                    &times;
                </button>

                <h2><?= h($car['name']) ?></h2>

                <?php photos($carId); ?>

                <p>
                    Type: <?= h($car['type']) ?>
                </p>

                <p>
                    Color: <?= h($car['color']) ?>
                </p>

                <p>
                    Transmission:
                    <?= h($car['transmission']) ?>
                </p>

                <strong>
                    <?= money($car['rate']) ?> / day
                </strong>

                <p>
                    Use the arrows to view the front,
                    rear, side and interior photos.
                </p>

                <button
                    type="button"
                    class="reserve-car-button"
                    data-open-booking="booking-<?= $carId ?>"
                >
                    Reserve This Car
                </button>

            </dialog>

            <!-- RESERVATION MODAL -->

            <dialog
                class="booking-dialog"
                id="booking-<?= $carId ?>"
                data-booking-dialog
                data-car-id="<?= $carId ?>"
                data-rate="<?= h($car['rate']) ?>"
                data-today="<?= h($today) ?>"
                aria-labelledby="booking-title-<?= $carId ?>"
            >

                <div class="booking-dialog-header">

                    <div>

                        <h2 id="booking-title-<?= $carId ?>">
                            Reserve <?= h($car['name']) ?>
                        </h2>

                        <p>
                            <?= h($car['type']) ?>
                            &middot;
                            <?= h($car['color']) ?>
                            &middot;
                            <?= h($car['transmission']) ?>
                        </p>

                    </div>

                    <button
                        type="button"
                        class="booking-close"
                        data-close-booking
                        aria-label="Close reservation"
                    >
                        &times;
                    </button>

                </div>

                <form method="post"
                      data-booking-form>

                    <?= csrf() ?>

                    <input
                        type="hidden"
                        name="action"
                        value="book"
                    >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= $carId ?>"
                    >

                    <input
                        type="hidden"
                        name="booking_reviewed"
                        value="0"
                    >

                    <input
                        type="hidden"
                        name="reviewed_total"
                        value=""
                    >

                    <input type="hidden" name="reviewed_amount" value="">
                    <!-- DATE SELECTION -->

                    <section data-booking-selection>

                        <p>Select your rental dates.</p>

                        <div class="booking-date-grid">

                            <label>

                                Pickup Date

                                <input
                                    type="date"
                                    name="start"
                                    min="<?= h($today) ?>"
                                    value="<?= h($validDates ? $start : '') ?>"
                                    required
                                >

                            </label>

                            <label>

                                Return Date

                                <input
                                    type="date"
                                    name="end"
                                    value="<?= h($validDates ? $end : '') ?>"
                                    required
                                >

                            </label>

                        </div>

                        <div
                            class="booking-availability"
                            data-availability-message
                            role="status"
                            aria-live="polite"
                        >
                            Select pickup and return dates.
                        </div>

                        <div class="rental-summary">

                            <h3>Rental Summary</h3>

                            <div class="rental-summary-row">

                                <span>Daily Rate</span>

                                <strong data-rental-rate>
                                    <?= money($car['rate']) ?>
                                </strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Rental Duration</span>

                                <strong data-rental-days>
                                    0 days
                                </strong>

                            </div>

                            <div class="rental-summary-row rental-total">

                                <span>Total Rental Cost</span>

                                <strong data-rental-total>
                                    ₱0.00
                                </strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Down Payment (50%)</span>

                                <strong data-rental-down>
                                    ₱0.00
                                </strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Remaining Balance</span>

                                <strong data-rental-balance>
                                    ₱0.00
                                </strong>

                            </div>

                        </div>

                        <div class="reservation-payment-options">
                            <h3>Select Payment Type</h3>
                            <div class="reservation-choice-grid">
                                <label><input type="radio" name="payment_type" value="down" checked> <span>50% Down Payment<strong data-choice-down>₱0.00</strong></span></label>
                                <label><input type="radio" name="payment_type" value="full"> <span>Full Payment<strong data-choice-full>₱0.00</strong></span></label>
                            </div>
                            <h3>Select Payment Method</h3>
                            <div class="reservation-choice-grid">
                                <label><input type="radio" name="method" value="GCash" required> GCash</label>
                                <label><input type="radio" name="method" value="Maya" required> Maya</label>
                            </div>
                            <div class="rental-summary-row"><span>Amount to Pay</span><strong data-initial-payment>₱0.00</strong></div>
                            <p class="payment-footnote">Simulated payment · No actual money transfer</p>
                        </div>
                        <button
                            type="button"
                            class="booking-primary-button"
                            data-review-booking
                            disabled
                        >
                            Review Reservation
                        </button>

                    </section>

                    <!-- RESERVATION REVIEW -->

                    <section data-booking-review hidden>

                        <h3>Review Your Reservation</h3>

                        <div class="rental-summary">

                            <div class="rental-summary-row">

                                <span>Vehicle</span>

                                <strong>
                                    <?= h($car['name']) ?>
                                </strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Pickup Date</span>

                                <strong data-review-start></strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Return Date</span>

                                <strong data-review-end></strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Rental Duration</span>

                                <strong data-review-days></strong>

                            </div>

                            <div class="rental-summary-row rental-total">

                                <span>Total Rental Cost</span>

                                <strong data-review-total></strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Required Down Payment</span>

                                <strong data-review-down></strong>

                            </div>

                            <div class="rental-summary-row">

                                <span>Balance After Approval</span>

                                <strong data-review-remaining></strong>

                            </div>

                        </div>

                        <div class="rental-summary">
                            <div class="rental-summary-row"><span>Payment Type</span><strong data-booking-payment-type></strong></div>
                            <div class="rental-summary-row"><span>Payment Method</span><strong data-booking-payment-method></strong></div>
                            <div class="rental-summary-row rental-total"><span>Amount to Pay</span><strong data-booking-payment-amount></strong></div>
                        </div>
                        <p class="payment-footnote">Simulated payment · No actual money transfer</p>
                        <p class="booking-payment-note">

                            Your reservation will remain pending
                            until at least 50% of the rental cost
                            is verified by the cashier.

                        </p>

                        <div class="booking-review-actions">

                            <button
                                type="button"
                                class="booking-secondary-button"
                                data-back-booking
                            >
                                Change Details
                            </button>

                            <button
                                type="submit"
                                class="booking-primary-button"
                                data-confirm-booking
                            >
                                Confirm Reservation and Payment
                            </button>

                        </div>

                    </section>

                </form>

            </dialog>

        </article>

    <?php endforeach; ?>

</div>

<?php if (!$cars && !$filterError): ?>

    <article class="no-rental-results">

        <h3>No available vehicles found</h3>

        <p>
            Try changing your filters or selecting
            different rental dates.
        </p>

        <a href="index.php?page=browse">
            View All Vehicles
        </a>

    </article>

<?php endif; ?>