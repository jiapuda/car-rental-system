<?php

global $role, $me;

if (!defined('CAR_RENTAL_ENTRY') || ($role ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

$users = q(
    'SELECT * FROM users ORDER BY id DESC'
)->fetchAll();

?>

<h1>Manage Users</h1>

<p>
    View and manage registered accounts.
    Staff accounts are created through the database only.
</p>

<div class="table-scroll">

    <table>

        <thead>
            <tr>
                <th>Full Name</th>
                <th>Username / Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>

        <tbody>

            <?php foreach ($users as $user): ?>

                <tr>

                    <td>
                        <?= h($user['name']) ?>
                    </td>

                    <td>
                        <?= h($user['email']) ?>
                    </td>

                    <td>
                        <?= h(
                            $user['role'] === 'user'
                                ? 'Customer'
                                : ucfirst($user['role'])
                        ) ?>
                    </td>

                    <td>
                        <?= $user['active']
                            ? 'Active'
                            : 'Disabled' ?>
                    </td>

                    <td>

                        <?php if ($user['id'] != $me['id']): ?>

                            <?php action(
                                'toggle_user',
                                $user['id'],
                                $user['active']
                                    ? 'Disable'
                                    : 'Enable'
                            ); ?>

                        <?php else: ?>

                            Current Account

                        <?php endif; ?>

                    </td>

                </tr>

            <?php endforeach; ?>

        </tbody>

    </table>

</div>