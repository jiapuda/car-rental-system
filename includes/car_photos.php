<?php

function photos(mixed $id): void {

    $rows = q(
        "SELECT path, photo_angle
         FROM photos
         WHERE car_id=?
         AND photo_angle IS NOT NULL
         ORDER BY FIELD(
             photo_angle,
             'front',
             'rear',
             'side',
             'interior'
         )",
        [(int) $id]
    )->fetchAll();

    if (!$rows) {

        echo '
            <div class="placeholder">
                No car photo available
            </div>
        ';

        return;
    }

    $total = count($rows);

    echo '
        <div
            class="car-carousel"
            data-carousel
            tabindex="0"
            aria-label="Vehicle photos"
        >
    ';

    foreach ($rows as $i => $row) {

        $angle = ucfirst($row['photo_angle']);

        echo '
            <img
                class="carousel-image"
                src="' . h($row['path']) . '"
                alt="' . h($angle) . ' view"
                data-photo-angle="' . h($angle) . '"
                loading="lazy"
                ' . ($i > 0 ? 'hidden' : '') . '
            >
        ';
    }

    echo '
        <span
            class="carousel-angle"
            data-carousel-angle
            aria-live="polite"
        >
            ' . h(ucfirst($rows[0]['photo_angle'])) . '
        </span>
    ';

    if ($total > 1) {

        echo '
            <button
                type="button"
                class="carousel-arrow prev"
                data-step="-1"
                aria-label="Previous photo"
            >
                &#10094;
            </button>

            <button
                type="button"
                class="carousel-arrow next"
                data-step="1"
                aria-label="Next photo"
            >
                &#10095;
            </button>

            <span
                class="carousel-count"
                aria-live="polite"
            >
                1 / ' . $total . '
            </span>
        ';
    }

    echo '</div>';
}