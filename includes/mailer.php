<?php
/**
 * UniSwap - Mailer & OTP Dispatcher
 * PHPMailer integration with robust DEV_MODE logging and on-screen demo verification
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/functions.php';

// Load Composer autoloader if present
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

/**
 * Send an OTP verification code via email (or dev log)
 */
function send_otp_email(string $toEmail, string $toName, string $otpCode, string $purpose = 'signup'): array {
    $subject = ($purpose === 'signup')
        ? 'Your UniSwap Student Verification Code: ' . $otpCode
        : 'UniSwap Password Reset Code: ' . $otpCode;

    $actionText = ($purpose === 'signup')
        ? 'complete your student account registration'
        : 'reset your account password';

    $htmlBody = '
    <div style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; max-width: 580px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
        <div style="background: linear-gradient(135deg, #3730a3 0%, #0d9488 100%); padding: 32px 24px; text-align: center;">
            <h1 style="color: #ffffff; margin: 0; font-size: 26px; font-weight: 700; letter-spacing: -0.5px;">UniSwap</h1>
            <p style="color: #e0e7ff; margin: 6px 0 0 0; font-size: 14px;">JECRC University Student Marketplace</p>
        </div>
        <div style="padding: 32px 24px;">
            <p style="font-size: 16px; color: #1e293b; margin-top: 0;">Hello <strong>' . htmlspecialchars($toName) . '</strong>,</p>
            <p style="font-size: 15px; color: #475569; line-height: 1.6;">Use the one-time verification code below to ' . $actionText . ' on UniSwap. This code is confidential and valid for <strong>10 minutes</strong>.</p>
            
            <div style="background: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 10px; padding: 20px; text-align: center; margin: 28px 0;">
                <span style="font-size: 34px; font-weight: 800; letter-spacing: 8px; color: #3730a3; font-family: monospace;">' . htmlspecialchars($otpCode) . '</span>
            </div>

            <p style="font-size: 13px; color: #64748b; line-height: 1.5;">If you did not request this verification code, please ignore this email or contact campus support.</p>
        </div>
        <div style="background: #f1f5f9; padding: 16px 24px; text-align: center; border-top: 1px solid #e2e8f0;">
            <p style="font-size: 12px; color: #94a3b8; margin: 0;">UniSwap • JECRC University, Sitapura Industrial Area, Jaipur, Rajasthan</p>
        </div>
    </div>';

    // Log OTP if in DEV_MODE or if SMTP fails
    $logEntry = sprintf(
        "[%s] OTP: %s | Purpose: %s | Recipient: %s <%s>\n",
        date('Y-m-d H:i:s'),
        $otpCode,
        $purpose,
        $toName,
        $toEmail
    );

    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    @file_put_contents($logDir . '/otp.log', $logEntry, FILE_APPEND);

    // Save in session for development display
    if (defined('DEV_MODE') && DEV_MODE) {
        $_SESSION['dev_last_otp'] = [
            'code'      => $otpCode,
            'email'     => $toEmail,
            'purpose'   => $purpose,
            'timestamp' => time()
        ];
    }

    // Attempt live sending via PHPMailer if configured
    if (class_exists('PHPMailer\PHPMailer\PHPMailer') && !empty(SMTP_USER) && SMTP_USER !== 'demo@uniswap.jecrc.ac.in') {
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = (SMTP_SECURE === 'ssl') ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = SMTP_PORT;

            $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
            $mail->addAddress($toEmail, $toName);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = "Your UniSwap verification code is: {$otpCode}. Valid for 10 minutes.";

            $mail->send();
            return ['success' => true, 'mode' => 'smtp', 'message' => 'OTP sent successfully to your email.'];
        } catch (Exception $e) {
            @file_put_contents($logDir . '/error.log', "[" . date('Y-m-d H:i:s') . "] Mailer Exception: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }

    // When DEV_MODE is on, return success with notice
    return [
        'success' => true,
        'mode'    => 'dev_mode',
        'otp'     => $otpCode,
        'message' => 'OTP generated successfully (Demo Mode: code visible on screen and recorded in logs/otp.log).'
    ];
}

/**
 * Send an email to platform administration (used by Contact page in non-DEV mode)
 */
function send_admin_email(string $subject, string $htmlBody, string $replyToEmail = '', string $replyToName = ''): bool {
    if (defined('DEV_MODE') && DEV_MODE) {
        return true;
    }

    if (class_exists('PHPMailer\PHPMailer\PHPMailer') && !empty(SMTP_USER) && SMTP_USER !== 'demo@uniswap.jecrc.ac.in') {
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = (SMTP_SECURE === 'ssl') ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = SMTP_PORT;

            $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
            $mail->addAddress(MAIL_FROM_ADDRESS, 'UniSwap Admin');
            if ($replyToEmail !== '') {
                $mail->addReplyTo($replyToEmail, $replyToName ?: $replyToEmail);
            }
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = strip_tags($htmlBody);

            $mail->send();
            return true;
        } catch (Exception $e) {
            $logDir = __DIR__ . '/../logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0755, true);
            }
            @file_put_contents($logDir . '/error.log', "[" . date('Y-m-d H:i:s') . "] Admin Mailer Exception: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }

    return false;
}
