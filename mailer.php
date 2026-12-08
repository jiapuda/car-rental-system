<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function sendEmail(
    mixed $recipient,
    mixed $subject,
    mixed $message
): bool {
    $config = require __DIR__ . '/mail_config.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();

        $mail->Host = $config['host'];
        $mail->SMTPAuth = true;

        $mail->Username = $config['username'];
        $mail->Password = $config['password'];

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $config['port'];
        $mail->Timeout = 30;
        $mail->CharSet = 'UTF-8';
        $mail->SMTPDebug = 0;

        $mail->setFrom(
            $config['username'],
            $config['sender_name']
        );

        $mail->addAddress($recipient);

        $mail->isHTML(true);

        $mail->Subject = $subject;

        $mail->Body = '
            <div style="
                background:#050505;
                padding:30px;
                font-family:Segoe UI,Arial,sans-serif;
                color:#ffffff;
            ">

                <div style="
                    max-width:600px;
                    margin:auto;
                    background:#151515;
                    border:1px solid #ffd700;
                    border-radius:15px;
                    padding:30px;
                ">

                    <h1 style="
                        color:#ffd700;
                        text-align:center;
                        font-size:28px;
                    ">
                        CAR RENTAL SYSTEM
                    </h1>

                    <p style="
                        color:#bdbdbd;
                        text-align:center;
                    ">
                        Luxury rentals made simple
                    </p>

                    <hr style="
                        border:0;
                        border-top:1px solid #ffd700;
                    ">

                    <div style="
                        color:#ffffff;
                        font-size:16px;
                        line-height:1.7;
                        padding:20px 0;
                    ">

                        ' . $message . '

                    </div>

                    <hr style="
                        border:0;
                        border-top:1px solid #444444;
                    ">

                    <p style="
                        text-align:center;
                        color:#aaaaaa;
                        font-size:12px;
                    ">
                        This is an automated email from
                        Car Rental System.
                        Please do not reply.
                    </p>

                </div>

            </div>
        ';

        $mail->AltBody = strip_tags($message);

        $mail->send();

        return true;

    } catch (Exception $e) {
        error_log(
            'Email sending failed: ' . $mail->ErrorInfo
        );

        return false;
    }
}