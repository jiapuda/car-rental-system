<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit('Access denied.');
}

const LOGIN_MAX_ATTEMPTS = 5;

const LOGIN_COOLDOWN_SECONDS = 60;

function loginAttemptKey(
    string $identifier,
    array|false $user = false
): string {

    if (is_array($user) && isset($user['id'])) {

        return hash(
            'sha256',
            'account:' . $user['id']
        );

    }

    return hash(
        'sha256',
        'identifier:' .
        mb_strtolower(
            trim($identifier),
            'UTF-8'
        )
    );

}

function protectLoginAttempt(
    string $key,
    bool $validCredentials
): void {

    global $db;

    $db->beginTransaction();

    try {

        q(
            'INSERT INTO login_attempts
                (attempt_key)
             VALUES (?)
             ON DUPLICATE KEY UPDATE
                attempt_key = attempt_key',

            [$key]
        );


        /* ========================================
           LOCK ATTEMPT RECORD

           Prevent simultaneous requests from
           incorrectly updating the counter.
        ======================================== */

        $attempt = q(
            'SELECT failed_attempts,
                    locked_until
             FROM login_attempts
             WHERE attempt_key = ?
             FOR UPDATE',

            [$key]
        )->fetch();


        $now = time();

        $failed = (int) $attempt['failed_attempts'];

        $lockedUntil = (int) $attempt['locked_until'];

        if ($lockedUntil > $now) {

            $remaining = $lockedUntil - $now;

            $db->commit();


            fail(
                'Too many failed login attempts. ' .
                'Please try again in ' .
                $remaining .
                ' second(s).'
            );

        }

        if (
            $lockedUntil > 0 &&
            $lockedUntil <= $now
        ) {

            $failed = 0;

        }

        if ($validCredentials) {

            q(
                'DELETE FROM login_attempts
                 WHERE attempt_key = ?',

                [$key]
            );

            $db->commit();

            return;

        }

        $failed++;

        if ($failed >= LOGIN_MAX_ATTEMPTS) {

            $lockedUntil =
                $now + LOGIN_COOLDOWN_SECONDS;

            q(
                'UPDATE login_attempts
                 SET failed_attempts = ?,
                     locked_until = ?
                 WHERE attempt_key = ?',

                [
                    $failed,
                    $lockedUntil,
                    $key
                ]
            );

            $db->commit();

            fail(
                'Too many failed login attempts. ' .
                'Please try again in ' .
                LOGIN_COOLDOWN_SECONDS .
                ' seconds.'
            );

        }

        q(
            'UPDATE login_attempts
             SET failed_attempts = ?,
                 locked_until = 0
             WHERE attempt_key = ?',

            [
                $failed,
                $key
            ]
        );

        $db->commit();

        $remaining = LOGIN_MAX_ATTEMPTS - $failed;


        fail(
            'Incorrect username, email or password. ' .
            $remaining .
            ' attempt(s) remaining.'
        );


    } catch (Throwable $e) {

        if ($db->inTransaction()) {

            $db->rollBack();

        }

        throw $e;

    }

}