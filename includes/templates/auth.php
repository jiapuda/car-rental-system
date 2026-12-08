<?php

global $page;

$mode = in_array($page, ['register', 'verify'], true)
    ? $page
    : 'login';

?>

<section class="auth">

    <img
        src="assets/images/carlogo.png"
        class="auth-logo"
        alt="Car Rental Logo"
    >

    <h1>Car Rental System</h1>

    <p class="auth-subtitle">
        Luxury rentals made simple
    </p>

    <?php if ($mode === 'verify'): ?>

        <h2>Verify Email</h2>

        <p>Enter the six-digit code sent to your email.</p>

        <?php
        form('verify');
        field('otp', 'Verification Code');
        ?>

        <button type="submit">Verify Email</button>

        </form>

        <p>
            <a href="?page=register">
                Register again / request a new code
            </a>
        </p>

    <?php else: ?>

        <?php if ($mode === 'register'): ?>

            <h2>Create Customer Account</h2>

        <?php endif; ?>

        <?php form($mode); ?>

        <?php if ($mode === 'register'): ?>

            <?php
            field(
                'first_name',
                'First Name',
                'text',
                post('first_name')
            );

            field(
                'middle_name',
                'Middle Name (Optional)',
                'text',
                post('middle_name'),
                false
            );

            field(
                'last_name',
                'Last Name',
                'text',
                post('last_name')
            );
            ?>

        <?php endif; ?>

        <?php
        field(
            'email',
            $mode === 'login'
                ? 'Username or Email'
                : 'Email Address',
            $mode === 'login'
                ? 'text'
                : 'email'
        );

        field(
            'password',
            'Password',
            'password'
        );
        ?>

        <button type="submit">

            <?= $mode === 'register'
                ? 'Register'
                : 'Login' ?>

        </button>

        </form>

        <?php if ($mode === 'login'): ?>

            <p>
                Don't have an account?

                <a href="?page=register">
                    Register Here
                </a>
            </p>

        <?php else: ?>

            <p>
                Already have an account?

                <a href="index.php">
                    Login Here
                </a>
            </p>

        <?php endif; ?>

    <?php endif; ?>

</section>
