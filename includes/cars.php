<?php

function handle_cars(string $a): void {

    global $db, $me, $role, $page, $emailSent;

//add/edit car

    if ($a === 'save_car') {

        need('admin');

        $rawId = post('id');

        $id = $rawId === ''
            ? 0
            : postId('id', true);

        $angles = [
            'front',
            'rear',
            'side',
            'interior'
        ];

        $allowedTypes = [
            'Sedan',
            'SUV',
            'MPV',
            'Hatchback',
            'Pickup',
            'Van'
        ];

        $allowedTransmissions = [
            'Automatic',
            'Manual'
        ];

        //validate car info

        $name = post('name');

        $plate = strtoupper(post('plate'));

        $color = post('color');

        $type = post('type');

        $transmission = post('transmission');

        $rate = post('rate');

        if (
            $name === '' ||
            $plate === '' ||
            $color === ''
        ) {
            fail('Please complete all car details.');
        }

        if (mb_strlen($name, 'UTF-8') > 100) {

            fail(
                'Car name must not exceed 100 characters.'
            );

        }

        if (mb_strlen($plate, 'UTF-8') > 30) {

            fail(
                'Plate number must not exceed 30 characters.'
            );

        }

        if (mb_strlen($color, 'UTF-8') > 50) {

            fail(
                'Car color must not exceed 50 characters.'
            );

        }

        if (!in_array(
            $type,
            $allowedTypes,
            true
        )) {

            fail('Please select a valid vehicle type.');

        }

        if (!in_array(
            $transmission,
            $allowedTransmissions,
            true
        )) {

            fail('Please select a valid transmission.');

        }


        if (
            !preg_match(
                '/^[0-9]+(?:\.[0-9]{1,2})?$/D',
                $rate
            ) ||
            !is_numeric($rate) ||
            !is_finite((float) $rate) ||
            (float) $rate <= 0 ||
            (float) $rate > 9999999999.99
        ) {

            fail(
                'Enter a valid positive rental rate ' .
                'with a maximum of two decimal places.'
            );

        }


        /* NORMALIZE RENTAL RATE */

        $rate = number_format(
            (float) $rate,
            2,
            '.',
            ''
        );

        $values = [
            $name,
            $plate,
            $color,
            $type,
            $transmission,
            $rate
        ];

        $newFiles = [];

        $uploadDirectory =
            dirname(__DIR__) . '/uploads/';

        if (!is_dir($uploadDirectory)) {

            if (
                !mkdir($uploadDirectory, 0755, true) &&
                !is_dir($uploadDirectory)
            ) {

                fail(
                    'Unable to create the upload folder.'
                );

            }

        }

        if (!is_writable($uploadDirectory)) {

            fail(
                'The upload folder is not writable.'
            );

        }

        $uploadedPhotos = $_FILES['photos'] ?? [];

        if (!is_array($uploadedPhotos)) {

            fail('Invalid vehicle photo submission.');

        }

        foreach (['error', 'tmp_name'] as $field) {

            if (
                array_key_exists($field, $uploadedPhotos) &&
                !is_array($uploadedPhotos[$field])
            ) {

                fail('Invalid vehicle photo submission.');

            }

        }

        $db->beginTransaction();

        try {

            $duplicate = q(

                'SELECT id FROM cars
                 WHERE plate=?
                 AND id<>?',

                [$plate, $id]

            )->fetch();

            if ($duplicate) {

                throw new RuntimeException(
                    'This plate number is already registered.'
                );

            }

            if ($id > 0) {

                $car = q(

                    'SELECT id FROM cars
                     WHERE id=? FOR UPDATE',

                    [$id]

                )->fetch();

                if (!$car) {

                    throw new RuntimeException(
                        'Car not found.'
                    );

                }

                q(

                    'UPDATE cars SET
                        name=?,
                        plate=?,
                        color=?,
                        type=?,
                        transmission=?,
                        rate=?
                     WHERE id=?',

                    [...$values, $id]

                );

            } else {

                q(

                    'INSERT INTO cars
                    (
                        name,
                        plate,
                        color,
                        type,
                        transmission,
                        rate
                    )
                    VALUES (?, ?, ?, ?, ?, ?)',

                    $values

                );

                $id = (int) $db->lastInsertId();

            }

            $existing = [];

            $rows = q(

                'SELECT photo_angle, path
                 FROM photos
                 WHERE car_id=?
                 AND photo_angle IS NOT NULL',

                [$id]

            )->fetchAll();

            foreach ($rows as $row) {

                $existing[$row['photo_angle']] =
                    $row['path'];

            }

            $extensions = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            $imageTypes = [
                'image/jpeg' => IMAGETYPE_JPEG,
                'image/png' => IMAGETYPE_PNG,
                'image/webp' => IMAGETYPE_WEBP
            ];

            $fileInfo = new finfo(
                FILEINFO_MIME_TYPE
            );

            foreach ($angles as $angle) {

                $uploadError =
                    $uploadedPhotos['error'][$angle]
                    ?? UPLOAD_ERR_NO_FILE;

                if (!is_int($uploadError)) {

                    throw new RuntimeException(
                        'Invalid ' . $angle .
                        ' photo submission.'
                    );

                }

                if (
                    $uploadError === UPLOAD_ERR_NO_FILE
                ) {

                    if (empty($existing[$angle])) {

                        throw new RuntimeException(
                            'Please upload the ' .
                            $angle . ' photo.'
                        );

                    }

                    continue;

                }

                if (
                    $uploadError !== UPLOAD_ERR_OK
                ) {

                    throw new RuntimeException(
                        ucfirst($angle) .
                        ' photo upload failed. ' .
                        'Check the file size.'
                    );

                }

                $tmp =
                    $uploadedPhotos['tmp_name'][$angle]
                    ?? '';

                if (
                    !is_string($tmp) ||
                    $tmp === '' ||
                    !is_uploaded_file($tmp)
                ) {

                    throw new RuntimeException(
                        'Invalid ' . $angle .
                        ' photo upload.'
                    );

                }

                $fileSize = filesize($tmp);

                if (
                    $fileSize === false ||
                    $fileSize <= 0 ||
                    $fileSize > 5000000
                ) {

                    throw new RuntimeException(
                        ucfirst($angle) .
                        ' photo must be a valid image ' .
                        'and must not exceed 5 MB.'
                    );

                }

                $mime = $fileInfo->file($tmp);

                if (
                    !is_string($mime) ||
                    !isset($extensions[$mime])
                ) {

                    throw new RuntimeException(
                        'Only valid JPG, PNG and WebP ' .
                        'images are allowed.'
                    );

                }

                $extension = $extensions[$mime];

                $imageInfo = @getimagesize($tmp);

                if (
                    $imageInfo === false ||
                    $imageInfo[0] <= 0 ||
                    $imageInfo[1] <= 0 ||
                    $imageInfo[2] !== $imageTypes[$mime]
                ) {

                    throw new RuntimeException(
                        'The selected ' . $angle .
                        ' photo is not a valid image.'
                    );

                }

                $filename =
                    $id . '_' .
                    $angle . '_' .
                    bin2hex(random_bytes(12)) .
                    '.' . $extension;

                $path = 'uploads/' . $filename;

                $destination =
                    $uploadDirectory . $filename;

                if (!move_uploaded_file(
                    $tmp,
                    $destination
                )) {

                    throw new RuntimeException(
                        'Unable to upload the ' .
                        $angle . ' photo.'
                    );

                }

                $newFiles[] = $destination;

                q(

                    'DELETE FROM photos
                     WHERE car_id=?
                     AND photo_angle=?',

                    [$id, $angle]

                );

                q(

                    'INSERT INTO photos
                    (
                        car_id,
                        path,
                        photo_angle
                    )
                    VALUES (?, ?, ?)',

                    [$id, $path, $angle]

                );

                $existing[$angle] = $path;

            }

            foreach ($angles as $angle) {

                if (empty($existing[$angle])) {

                    throw new RuntimeException(
                        'All four vehicle photos are required.'
                    );

                }

            }

            q(

                'DELETE FROM photos
                 WHERE car_id=?
                 AND photo_angle IS NULL',

                [$id]

            );

            $db->commit();


        } catch (Throwable $e) {

            if ($db->inTransaction()) {

                $db->rollBack();

            }

            foreach ($newFiles as $file) {

                if (is_file($file)) {

                    @unlink($file);

                }

            }

            throw $e;

        }

        $page = 'cars';

    }

    //archive/unarchive car

    if ($a === 'toggle_car') {

        need('admin');

        $id = postId('id');

        q(

            'UPDATE cars
             SET active = 1 - active
             WHERE id=?',

            [$id]

        );

        $page = 'cars';

    }

}