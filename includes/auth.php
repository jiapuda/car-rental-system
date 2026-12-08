<?php

require_once __DIR__ . '/login_security.php';

function handle_auth(string $a): void {

    global $db, $me, $role, $page, $emailSent;

    if ($a === 'login') {

        $hasUsername = (bool) q(

            "SHOW COLUMNS FROM users LIKE 'username'"

        )->fetch();

        $identifier = post('email');

        $user = q(

            $hasUsername

                ? 'SELECT * FROM users
                   WHERE (email=? OR username=?)
                   AND active=1'

                : 'SELECT * FROM users
                   WHERE email=? AND active=1',

            $hasUsername

                ? [$identifier, $identifier]

                : [$identifier]

        )->fetch();

        $validCredentials =

            $user &&

            password_verify(

                post('password'),

                $user['password']

            );

        $attemptKey = loginAttemptKey(

            $identifier,

            $user

        );

        protectLoginAttempt(

            $attemptKey,

            $validCredentials

        );

        if (!session_regenerate_id(true)) {

            fail(

                'Unable to establish a secure session.
                 Please try again.'

            );

        }

        $_SESSION['csrf'] = bin2hex(

            random_bytes(32)

        );

        $_SESSION['uid'] = $user['id'];

        recordActivity(

            'login',

            'Success',

            $user

        );

        go('index.php');

    }

    if (in_array(

        $a,

        ['setup', 'create_user'],

        true

    )) {

        fail(

            'Admin and Cashier accounts must be
             created through the database.'

        );

    }

    if ($a === 'register') {

        need('guest');


        $first = post('first_name');

        $middle = post('middle_name');

        $last = post('last_name');


        $name = implode(

            ' ',

            array_filter(

                [$first, $middle, $last],

                fn($part) => $part !== ''

            )

        );


        if (

            $first === '' ||

            $last === '' ||

            mb_strlen($name, 'UTF-8') > 100

        ) {

            fail(

                'First and last names are required.
                 Combined name must not exceed
                 100 characters.'

            );

        }

        $email = post('email');

        $password = post('password');

        if (

            !$name ||

            !filter_var(

                $email,

                FILTER_VALIDATE_EMAIL

            ) ||

            strlen($password) < 8

        ) {

            fail(

                'Enter a valid name, email and
                 password of at least 8 characters.'

            );

        }


        $existing = q(

            'SELECT id FROM users WHERE email=?',

            [$email]

        )->fetch();


        if ($existing) {

            fail('Email is already registered.');

        }


        $pending =

            $_SESSION['pending_registration'] ?? null;


        if (

            $pending &&

            time() - $pending['sent'] < 60

        ) {

            fail(

                'Please wait 60 seconds before
                 requesting another code.'

            );

        }

        $otp = (string) random_int(

            100000,

            999999

        );


        $_SESSION['pending_registration'] = [

            'name' => $name,

            'first_name' => $first,

            'middle_name' => $middle,

            'last_name' => $last,

            'email' => $email,

            'password' => password_hash(

                $password,

                PASSWORD_DEFAULT

            ),

            'otp' => password_hash(

                $otp,

                PASSWORD_DEFAULT

            ),

            'sent' => time(),

            'attempts' => 0

        ];


        if (!emitEmailEvent(

            $email,

            'Verify your email',

            '<p>Your verification code is:</p>
             <h2>' . h($otp) . '</h2>
             <p>Valid for 10 minutes.</p>'

        )) {

            unset(

                $_SESSION['pending_registration']

            );


            fail(

                'Unable to send verification code.
                 Please try again.'

            );

        }

        $_SESSION['flash'] =

            'Verification code sent. Check your inbox.';

        recordActivity(

            'register',

            'Success'

        );

        go('index.php?page=verify');

    }

    if ($a === 'verify') {

        need('guest');

        $pending =

            $_SESSION['pending_registration'] ?? null;


        if (

            !$pending ||

            time() - $pending['sent'] >= 600 ||

            $pending['attempts'] >= 5

        ) {

            unset(

                $_SESSION['pending_registration']

            );


            fail(

                'Code expired or too many attempts.
                 Please register again.'

            );

        }


        $_SESSION['pending_registration']['attempts']++;

        if (!password_verify(

            post('otp'),

            $pending['otp']

        )) {

            fail('Incorrect verification code.');

        }

        if (!isset(

            $pending['first_name'],

            $pending['last_name']

        )) {

            unset(

                $_SESSION['pending_registration']

            );


            fail(

                'Please register again using
                 the updated name fields.'

            );

        }

        q(

            'INSERT INTO users (

                name,

                first_name,

                middle_name,

                last_name,

                email,

                password,

                role

            ) VALUES (?,?,?,?,?,?,?)',

            [

                $pending['name'],

                $pending['first_name'],

                $pending['middle_name'] ?: null,

                $pending['last_name'],

                $pending['email'],

                $pending['password'],

                'user'

            ]

        );

        $verifiedId = (int) $db->lastInsertId();


        recordActivity(

            'verify',

            'Success',

            [

                'id' => $verifiedId,

                'name' => $pending['name'],

                'role' => 'user'

            ]

        );

        unset(

            $_SESSION['pending_registration']

        );

        $sent = emitEmailEvent(

            $pending['email'],

            'Welcome to Car Rental System',

            '<p>Hello ' . h($pending['name']) . '!</p>
             <p>Your email is verified.
             You may now log in and reserve a car.</p>'

        );

        $_SESSION['flash'] =

            'Registration successful. Please log in.' .

            ($sent

                ? ''

                : ' Welcome email could not be sent.');

        go('index.php');

    }

    if ($a === 'logout') {

        recordActivity(

            'logout',

            'Success'

        );


        $_SESSION = [];


        if (ini_get('session.use_cookies')) {

            $params = session_get_cookie_params();


            setcookie(

                session_name(),

                '',

                [

                    'expires' => time() - 42000,

                    'path' => $params['path'],

                    'domain' => $params['domain'],

                    'secure' => $params['secure'],

                    'httponly' => $params['httponly'],

                    'samesite' =>

                        $params['samesite'] ?? 'Lax'

                ]

            );

        }

        session_destroy();

        go('index.php');

    }

}