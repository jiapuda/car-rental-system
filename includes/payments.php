<?php

function handle_payments(string $a): void {

    if ($a !== 'pay') {
        return;
    }

    need('cashier');

    fail(
        'Manual payments are no longer available. '
        . 'Please review the customer payment request.'
    );
}