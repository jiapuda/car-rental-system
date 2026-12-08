<?php

if (!defined('CAR_RENTAL_ENTRY') || ($role ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

$search = is_string($_GET['search'] ?? null)
    ? substr(trim($_GET['search']), 0, 100)
    : '';

$filterRole = $_GET['actor_role'] ?? '';
$filterStatus = $_GET['status'] ?? '';

$where = ['1=1'];
$args = [];

if ($search !== '') {
    $where[] = '(actor_name LIKE ? OR description LIKE ?)';
    $args[] = '%' . $search . '%';
    $args[] = '%' . $search . '%';
}

if (in_array($filterRole, ['admin', 'cashier', 'user', 'guest'], true)) {
    $where[] = 'actor_role=?';
    $args[] = $filterRole;
}

if (in_array($filterStatus, ['Success', 'Failed'], true)) {
    $where[] = 'status=?';
    $args[] = $filterStatus;
}

$condition = implode(' AND ', $where);

$count = (int) q(
    'SELECT COUNT(*) FROM activity_logs WHERE ' . $condition,
    $args
)->fetchColumn();

$pages = max(1, (int) ceil($count / 25));

$current = max(
    1,
    min($pages, (int) ($_GET['log_page'] ?? 1))
);

$offset = ($current - 1) * 25;

$rows = q(
    'SELECT * FROM activity_logs WHERE ' . $condition .
    ' ORDER BY id DESC LIMIT 25 OFFSET ' . $offset,
    $args
)->fetchAll();

$stats = q(
    "SELECT
        COUNT(*) AS total,
        SUM(created_at >= ?) AS today,
        SUM(status='Failed') AS failed
    FROM activity_logs",
    [date('Y-m-d') . ' 00:00:00']
)->fetch();

?>

<h1>Activity Logs</h1>

<p>Monitor successful and failed system actions.</p>

<div class="cards">

    <?php foreach ([
        'Total Events' => 'total',
        "Today's Events" => 'today',
        'Failed Events' => 'failed'
    ] as $label => $key): ?>

        <article>
            <small><?= h($label) ?></small>
            <h2><?= (int) $stats[$key] ?></h2>
        </article>

    <?php endforeach; ?>

</div>

<article style="margin-top:24px">

    <form
        method="get"
        style="display:flex;gap:12px;flex-wrap:wrap;align-items:end"
    >

        <input
            type="hidden"
            name="page"
            value="activity"
        >

        <label>
            Search

            <input
                name="search"
                value="<?= h($search) ?>"
                placeholder="Name or activity"
            >
        </label>

        <label>
            Role

            <select name="actor_role">

                <option value="">All roles</option>

                <?php foreach ([
                    'admin' => 'Admin',
                    'cashier' => 'Cashier',
                    'user' => 'Customer',
                    'guest' => 'Guest'
                ] as $v => $label): ?>

                    <option
                        value="<?= h($v) ?>"
                        <?= $filterRole === $v ? 'selected' : '' ?>
                    >
                        <?= h($label) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </label>

        <label>
            Status

            <select name="status">

                <option value="">All statuses</option>

                <?php foreach (['Success', 'Failed'] as $v): ?>

                    <option
                        <?= $filterStatus === $v ? 'selected' : '' ?>
                    >
                        <?= h($v) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </label>

        <button type="submit">Filter</button>

        <a href="?page=activity">Clear</a>

    </form>

    <div style="overflow-x:auto;margin-top:20px">

        <table style="width:100%;border-collapse:collapse;text-align:left">

            <thead>
                <tr>

                    <?php foreach ([
                        'Date and time',
                        'User',
                        'Role',
                        'Activity',
                        'Status'
                    ] as $label): ?>

                        <th style="padding:12px">
                            <?= h($label) ?>
                        </th>

                    <?php endforeach; ?>

                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $row): ?>

                    <tr style="border-top:1px solid var(--border)">

                        <?php foreach ([
                            'created_at',
                            'actor_name',
                            'actor_role',
                            'description',
                            'status'
                        ] as $key): ?>

                            <td style="padding:12px">
                                <?= h(
                                    $key === 'actor_role' &&
                                    $row[$key] === 'user'
                                        ? 'Customer'
                                        : $row[$key]
                                ) ?>
                            </td>

                        <?php endforeach; ?>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="5" style="padding:12px">
                            No activity logs found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <p>
        <?= $count ?> matching events ·
        Page <?= $current ?> of <?= $pages ?>
    </p>

    <?php foreach ([
        'Previous' => $current - 1,
        'Next' => $current + 1
    ] as $label => $n): ?>

        <?php if ($n >= 1 && $n <= $pages): ?>

            <a
                style="margin-right:20px"
                href="?<?= h(http_build_query([
                    'page' => 'activity',
                    'search' => $search,
                    'actor_role' => is_string($filterRole)
                        ? $filterRole
                        : '',
                    'status' => is_string($filterStatus)
                        ? $filterStatus
                        : '',
                    'log_page' => $n
                ])) ?>"
            >
                <?= h($label) ?>
            </a>

        <?php endif; ?>

    <?php endforeach; ?>

</article>