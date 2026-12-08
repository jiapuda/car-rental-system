<?php

function handle_users(string $a): void {

    global $db, $me, $role, $page, $emailSent;

    /* ENABLE OR DISABLE USER */

    if ($a === 'toggle_user') {

        need('admin');

        q(
            'UPDATE users
             SET active = 1 - active
             WHERE id=? AND id<>?',
            [postId('id'), $me['id']]
        );
    }
}