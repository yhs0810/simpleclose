<?php
/**
 * Email Helper using PHPMailer
 * Sends emails via SMTP for email verification and other notifications
 */

require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send email using PHPMailer
 * @param string $to Recipient email address
 * @param string $subject Email subject
 * @param string $html HTML body content
 * @return bool Success status
 * @throws Exception if sending fails
 */
function send_mail($to, $subject, $html) {
    try {
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = env('SMTP_HOST', 'smtp.gmail.com');
        $mail->SMTPAuth   = true;
        $mail->Username   = env('SMTP_USER');
        $mail->Password   = env('SMTP_PASS');
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = intval(env('SMTP_PORT', 587));
        
        // Recipients
        $mail->setFrom(env('SMTP_USER'), 'ListLeap');
        $mail->addAddress($to);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = strip_tags($html); // Plain text for non-HTML mail clients
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mail sending failed: {$mail->ErrorInfo}");
        throw $e;
    }
}


