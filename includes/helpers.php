<?php

function need(string|array $allowedRoles): void {

    global $role;

    if (!in_array(
        $role,
        (array) $allowedRoles,
        true
    )) {
        fail('Access denied.');
    }
}

function post(string $key): string {

    $value = $_POST[$key] ?? '';

    if (!is_string($value)) {
        fail('Invalid form input. Please try again.');
    }

    if (str_contains($value, "\0")) {
        fail('Invalid characters in form input.');
    }

    if (!mb_check_encoding($value, 'UTF-8')) {
        fail('Invalid text encoding.');
    }

    return trim($value);
}

function getInput(
    string $key,
    string $default = ''
): string {

    $value = $_GET[$key] ?? $default;

    if (
        !is_string($value) ||
        str_contains($value, "\0") ||
        !mb_check_encoding($value, 'UTF-8')
    ) {
        return $default;
    }

    return trim($value);
}

function postId(
    string $key = 'id',
    bool $allowZero = false
): int {

    $value = post($key);

    $id = filter_var(
        $value,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => $allowZero ? 0 : 1,
                'max_range' => 2147483647
            ]
        ]
    );

    if ($id === false) {
        fail('Invalid record selected.');
    }

    return $id;
}

function form(string $action): void {

    echo '<form method="post">' .

        csrf() .

        '<input type="hidden"
                name="action"
                value="' . h($action) . '">';
}

function field(
    string $name,
    string $label,
    string $type = 'text',
    mixed $value = '',
    bool $required = true
): void {

    echo '<label>' . h($label) .

        '<input ' .

        ($required ? 'required ' : '') .

        'name="' . h($name) . '"
         type="' . h($type) . '" ' .

        ($type === 'number'
            ? 'step="0.01"'
            : '') .

        ' value="' . h($value) . '">

        </label>';
}

function options(
    string $name,
    array $values,
    mixed $selected = ''
): void {

    echo '<select name="' . h($name) . '">';

    foreach ($values as $value) {

        echo '<option value="' . h($value) . '"' .

            ($value === $selected
                ? ' selected'
                : '') .

            '>' . h($value) . '</option>';
    }

    echo '</select>';
}

function action(
    string $action,
    mixed $id,
    string $label
): void {

    form($action);

    echo '<input type="hidden"
                 name="id"
                 value="' . h($id) . '">

          <button type="submit">' .

              h($label) .

          '</button>

          </form>';
}