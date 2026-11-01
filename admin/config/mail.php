<?php
/**
 * FixMyCity - Mail Configuration (PHPMailer + SMTP)
 * Used for: OTP verification emails, complaint status notifications
 */

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);

define('SMTP_USERNAME', 'dhruvikvyas4162@gmail.com');
define('SMTP_PASSWORD', 'hnpy fxob fphf gymy');

define('SMTP_FROM_EMAIL', 'dhruvikvyas4162@gmail.com');
define('SMTP_FROM_NAME', 'FixMyCity');
define('SMTP_SECURE', 'tls');

require_once __DIR__ . '/../vendor/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendMail(string $toEmail, string $toName, string $subject, string $bodyHtml): bool
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;

        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $bodyHtml;
        $mail->AltBody = strip_tags($bodyHtml);

        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('Mail send failed: ' . $mail->ErrorInfo);
        return false;
    }
}

function generateOTP(): string
{
    return str_pad(
        (string) random_int(0, 999999),
        6,
        '0',
        STR_PAD_LEFT
    );
}

function emailTemplate(string $title, string $bodyHtml): string
{
    return "
    <div style='font-family: Arial, sans-serif; max-width:600px; margin:auto; border:1px solid #e0e0e0; border-radius:8px; overflow:hidden;'>
        <div style='background:#0d3b3e; color:#fff; padding:20px; text-align:center;'>
            <h2 style='margin:0;'>FixMyCity</h2>
            <p style='margin:4px 0 0; font-size:13px; opacity:0.8;'>
                Smart City Complaint System
            </p>
        </div>

        <div style='padding:24px; color:#333;'>
            <h3 style='color:#0d3b3e;'>{$title}</h3>
            {$bodyHtml}
        </div>

        <div style='background:#f4f4f4; padding:12px; text-align:center; font-size:12px; color:#888;'>
            This is an automated message from FixMyCity. Please do not reply.
        </div>
    </div>";
}