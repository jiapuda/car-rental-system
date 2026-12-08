<?php

if (!defined('CAR_RENTAL_ENTRY')) {
    http_response_code(403);
    exit;
}

function recordActivity(
    mixed $action,
    mixed $status,
    mixed $actor = null
): void {
    global $events, $me;

    $labels = [
        'login' => 'Account login',
        'logout' => 'Account logout',
        'register' => 'Registration verification requested',
        'verify' => 'Account verified',
        'setup' => 'System setup',
        'create_user' => 'Account creation',
        'save_car' => 'Car information saved',
        'toggle_car' => 'Car availability changed',
        'toggle_user' => 'Account status changed',
        'book' => 'Reservation and payment submitted',
        'cancel' => 'Reservation cancelled',
        'complete' => 'Rental completed',
        'pickup' => 'Vehicle picked up',
        'return' => 'Vehicle returned',
        'simulate_payment' => 'Payment submitted',
        'approve_payment' => 'Payment approved',
        'reject_payment' => 'Payment rejected'
    ];

    $action = is_string($action) && isset($labels[$action])
        ? $action
        : 'invalid_request';

    $description = $labels[$action] ?? 'Invalid request';

    try {
        $events->emit(
            'activity.recorded',
            $actor ?? $me ?? [],
            $action,
            $description,
            $status
        );
    } catch (Throwable $e) {
        error_log('Activity logging failed: ' . $e->getMessage());
    }
}

function saveActivityLog(
    mixed $actor,
    mixed $action,
    mixed $description,
    mixed $status
): void {
    q(
        'INSERT INTO activity_logs (
            user_id,
            actor_name,
            actor_role,
            event_type,
            description,
            status,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $actor['id'] ?? null,
            $actor['name'] ?? 'Guest',
            $actor['role'] ?? 'guest',
            $action,
            $description,
            $status,
            date('Y-m-d H:i:s')
        ]
    );
}