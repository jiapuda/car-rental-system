<?php

if (
    !defined('CAR_RENTAL_ENTRY') ||
    ($role ?? '') !== 'admin'
) {
    http_response_code(403);
    exit('Access denied.');
}

$angles = [
    'front' => 'Front',
    'rear' => 'Rear',
    'side' => 'Side',
    'interior' => 'Interior'
];

$cars = q(
    'SELECT * FROM cars
     ORDER BY active DESC, id DESC'
)->fetchAll();

$photoRows = q(
    'SELECT car_id, photo_angle, path
     FROM photos
     WHERE photo_angle IS NOT NULL'
)->fetchAll();

$photosByCar = [];

foreach ($photoRows as $photo) {
    $photosByCar[$photo['car_id']][$photo['photo_angle']]
        = $photo['path'];
}

/* ========================================
   ADD AND EDIT CAR MODAL
======================================== */

$renderCarModal = function (
    $car = [],
    $existingPhotos = []
) use ($angles) {

    $isEdit = !empty($car['id']);

    $modalId = $isEdit
        ? 'edit-car-' . $car['id']
        : 'add-car';

    ?>

    <dialog
        id="<?= h($modalId) ?>"
        class="vehicle-modal"
        aria-labelledby="<?= h($modalId) ?>-title"
    >

        <!-- MODAL HEADER -->

        <div class="vehicle-modal-header">

            <div>

                <h2 id="<?= h($modalId) ?>-title">

                    <?= $isEdit
                        ? 'Edit Car Details'
                        : 'Add New Car' ?>

                </h2>

                <p>

                    <?php if ($isEdit): ?>

                        Update <?= h($car['name']) ?>'s
                        information and photos.

                    <?php else: ?>

                        Register a new vehicle
                        for your rental fleet.

                    <?php endif; ?>

                </p>

            </div>

            <button
                type="button"
                class="vehicle-modal-close"
                data-close-car
                aria-label="Close dialog"
            >
                &times;
            </button>

        </div>

        <!-- CAR FORM -->

        <form
            method="post"
            action="?page=cars"
            enctype="multipart/form-data"
            class="car-editor-form"
        >

            <?= csrf() ?>

            <input
                type="hidden"
                name="action"
                value="save_car"
            >

            <input
                type="hidden"
                name="id"
                value="<?= h($car['id'] ?? '') ?>"
            >

            <div class="vehicle-modal-body">

                <!-- CAR INFORMATION -->

                <h3 class="vehicle-section-heading">
                    Car Information
                </h3>

                <div class="vehicle-details-grid">

                    <label>

                        Car Model

                        <input
                            type="text"
                            name="name"
                            placeholder="e.g. Toyota Wigo"
                            value="<?= h($car['name'] ?? '') ?>"
                            required
                        >

                    </label>

                    <label>

                        Plate Number

                        <input
                            type="text"
                            name="plate"
                            placeholder="e.g. CRS 1101"
                            value="<?= h($car['plate'] ?? '') ?>"
                            required
                        >

                    </label>

                    <label>

                        Car Color

                        <input
                            type="text"
                            name="color"
                            placeholder="e.g. Orange"
                            value="<?= h($car['color'] ?? '') ?>"
                            required
                        >

                    </label>

                    <label>

                        Car Type

                        <select name="type" required>

                            <option value="">
                                Select car type
                            </option>

                            <?php foreach ([
                                'Sedan',
                                'SUV',
                                'MPV',
                                'Hatchback',
                                'Pickup',
                                'Van'
                            ] as $type): ?>

                                <option
                                    value="<?= h($type) ?>"
                                    <?= ($car['type'] ?? '') === $type
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= h($type) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        Transmission

                        <select
                            name="transmission"
                            required
                        >

                            <option value="">
                                Select transmission
                            </option>

                            <?php foreach ([
                                'Automatic',
                                'Manual'
                            ] as $transmission): ?>

                                <option
                                    value="<?= h($transmission) ?>"
                                    <?= ($car['transmission'] ?? '')
                                        === $transmission
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= h($transmission) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        Daily Rental Rate (₱)

                        <input
                            type="number"
                            name="rate"
                            min="0.01"
                            step="0.01"
                            placeholder="1500.00"
                            value="<?= h($car['rate'] ?? '') ?>"
                            required
                        >

                    </label>

                </div>

                <!-- CAR PHOTO SECTION -->

                <section class="vehicle-photo-section">

                    <h3>Car Photos</h3>

                    <p class="vehicle-photo-description">

                        <?= $isEdit
                            ? 'Replace only the photos you want to change.'
                            : 'Upload one photo for each vehicle angle.' ?>

                    </p>

                    <div class="vehicle-photo-grid">

                        <?php foreach (
                            $angles as $angle => $title
                        ): ?>

                            <?php

                            $path =
                                $existingPhotos[$angle] ?? '';

                            $hasPhoto = !empty($path);

                            $inputId =
                                $modalId . '-photo-' . $angle;

                            ?>

                            <div
                                class="vehicle-photo-slot"
                                data-photo-slot
                                data-angle="<?= h($angle) ?>"
                            >

                                <h4>

                                    <?= h($title) ?> View

                                </h4>

                                <!-- PHOTO PREVIEW -->

                                <div class="vehicle-photo-frame">

                                    <img
                                        data-slot-preview
                                        <?php if ($hasPhoto): ?>

                                            src="<?= h($path) ?>"

                                        <?php endif; ?>
                                        alt="<?= h($title) ?> photo"
                                        <?= !$hasPhoto
                                            ? 'hidden'
                                            : '' ?>
                                    >

                                    <!-- EMPTY PLACEHOLDER -->

                                    <div
                                        class="vehicle-photo-empty"
                                        data-slot-placeholder
                                        <?= $hasPhoto
                                            ? 'hidden'
                                            : '' ?>
                                    >

                                        <svg
                                            width="36"
                                            height="36"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.5"
                                            aria-hidden="true"
                                        >

                                            <rect
                                                x="3"
                                                y="3"
                                                width="18"
                                                height="18"
                                                rx="3"
                                            />

                                            <circle
                                                cx="8.5"
                                                cy="8.5"
                                                r="1.5"
                                            />

                                            <path
                                                d="M21 15l-5-5L5 21"
                                            />

                                        </svg>

                                        <span>
                                            No photo uploaded
                                        </span>

                                    </div>

                                </div>

                                <!-- FILE INPUT -->

                                <input
                                    type="file"
                                    name="photos[<?= h($angle) ?>]"
                                    id="<?= h($inputId) ?>"
                                    class="vehicle-photo-input"
                                    accept="image/jpeg,image/png,image/webp"
                                    data-slot-input
                                    <?= !$hasPhoto
                                        ? 'required'
                                        : '' ?>
                                >

                                <!-- UPLOAD BUTTON -->

                                <label
                                    for="<?= h($inputId) ?>"
                                    class="vehicle-photo-button"
                                    data-slot-button
                                >

                                    <?= $hasPhoto
                                        ? 'Replace ' . h($title) . ' Photo'
                                        : 'Add ' . h($title) . ' Photo' ?>

                                </label>

                                <small
                                    class="vehicle-photo-filename"
                                    data-slot-filename
                                    aria-live="polite"
                                >

                                    <?= $hasPhoto
                                        ? 'Current photo'
                                        : 'JPG, PNG or WebP' ?>

                                </small>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <p class="vehicle-photo-note">

                        Maximum file size: 5 MB per photo.
                        All four angles are required.

                    </p>

                </section>

            </div>

            <!-- MODAL FOOTER -->

            <div class="vehicle-modal-footer">

                <button
                    type="button"
                    class="vehicle-modal-cancel"
                    data-close-car
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="vehicle-modal-save"
                >

                    <?= $isEdit
                        ? 'Save Changes'
                        : 'Save Car' ?>

                </button>

            </div>

        </form>

    </dialog>

    <?php
};

?>

<!-- ========================================
     MANAGE CARS PAGE
========================================= -->

<section class="admin-manage-cars">

    <!-- PAGE HEADER -->

    <div class="admin-vehicle-header">

        <div>

            <h1>Manage Cars</h1>

            <p>
                Add, update and manage rental vehicles.
            </p>

        </div>

        <button
            type="button"
            class="admin-add-car-button"
            data-view-car="add-car"
        >
            + Add New Car
        </button>

    </div>

    <!-- REGISTERED VEHICLES -->

    <div class="admin-car-list-heading">

        <h2>Registered Vehicles</h2>

        <span class="admin-car-count">

            <?= count($cars) ?>

            <?= count($cars) === 1
                ? 'vehicle'
                : 'vehicles' ?>

        </span>

    </div>

    <?php if (!$cars): ?>

        <div class="admin-car-empty">

            <h3>No vehicles registered</h3>

            <p>
                Add a new car to start managing
                your rental vehicles.
            </p>

            <button
                type="button"
                class="admin-add-car-button"
                data-view-car="add-car"
            >
                + Add New Car
            </button>

        </div>

    <?php else: ?>

        <div class="admin-car-grid">

            <?php foreach ($cars as $car): ?>

                <article class="admin-car-card">

                    <!-- CAR IMAGE -->

                    <div class="admin-car-image">

                        <?php photos($car['id']); ?>

                    </div>

                    <!-- CAR NAME AND STATUS -->

                    <div class="admin-car-title">

                        <h2>

                            <?= h($car['name']) ?>

                        </h2>

                        <span
                            class="admin-car-status
                            <?= $car['active']
                                ? 'is-active'
                                : 'is-archived' ?>"
                        >

                            <?= $car['active']
                                ? 'Active'
                                : 'Archived' ?>

                        </span>

                    </div>

                    <!-- CAR SPECIFICATIONS -->

                    <div class="admin-car-specifications">

                        <div class="admin-car-spec">

                            <span>Color</span>

                            <strong>

                                <?= h($car['color']) ?>

                            </strong>

                        </div>

                        <div class="admin-car-spec">

                            <span>Type</span>

                            <strong>

                                <?= h($car['type']) ?>

                            </strong>

                        </div>

                        <div class="admin-car-spec">

                            <span>Transmission</span>

                            <strong>

                                <?= h($car['transmission']) ?>

                            </strong>

                        </div>

                    </div>

                    <!-- RENTAL RATE -->

                    <div class="admin-car-rate">

                        <strong>

                            <?= money($car['rate']) ?>

                        </strong>

                        <span>/ day</span>

                    </div>

                    <!-- CAR ACTIONS -->

                    <div class="admin-car-actions">

                        <button
                            type="button"
                            class="admin-car-edit-button"
                            data-view-car="edit-car-<?= h($car['id']) ?>"
                        >
                            Edit Car Details
                        </button>

                        <?php action(
                            'toggle_car',
                            $car['id'],
                            $car['active']
                                ? 'Archive Car'
                                : 'Restore Car'
                        ); ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <!-- ADD NEW CAR MODAL -->

    <?php $renderCarModal(); ?>

    <!-- INDIVIDUAL EDIT CAR MODALS -->

    <?php foreach ($cars as $car): ?>

        <?php

        $renderCarModal(
            $car,
            $photosByCar[$car['id']] ?? []
        );

        ?>

    <?php endforeach; ?>

</section>