<?php
session_start();
require_once '../../config/env_loader.php';
require_once '../../app/mailer.php';

// API endpoint - only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Get POST data
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['requestId'], $data['buyerEmail'], $data['sellerEmail'], $data['slot'], $data['propertyAddress'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

$requestId = $data['requestId'];
$buyerName = $data['buyerName'] ?? 'Buyer';
$buyerEmail = $data['buyerEmail'];
$sellerName = $data['sellerName'] ?? 'Seller';
$sellerEmail = $data['sellerEmail'];
$slot = $data['slot'];
$propertyAddress = $data['propertyAddress'];
$message = $data['message'] ?? '';

try {
    // Parse the slot string (e.g., "2025-01-15 10:00 AM - 10:30 AM")
    // Expected format: "YYYY-MM-DD HH:MM AM/PM - HH:MM AM/PM"
    if (preg_match('/(\d{4}-\d{2}-\d{2})\s+(\d{1,2}:\d{2}\s+[AP]M)\s+-\s+(\d{1,2}:\d{2}\s+[AP]M)/', $slot, $matches)) {
        $date = $matches[1];
        $startTime = $matches[2];
        $endTime = $matches[3];
        
        // Convert to DateTime objects
        $startDateTime = DateTime::createFromFormat('Y-m-d g:i A', "$date $startTime");
        $endDateTime = DateTime::createFromFormat('Y-m-d g:i A', "$date $endTime");
        
        if (!$startDateTime || !$endDateTime) {
            throw new Exception('Invalid date/time format');
        }
    } else {
        throw new Exception('Invalid slot format');
    }
    
    // Generate unique UID for calendar event
    $uid = 'showing-' . $requestId . '@listleap.com';
    
    // Create iCalendar (.ics) content
    $icsContent = generateICS(
        $uid,
        $startDateTime,
        $endDateTime,
        "Property Showing - $propertyAddress",
        "Confirmed property showing at:\n$propertyAddress\n\nBuyer: $buyerName\nSeller: $sellerName\n\n" . ($message ? "Message: $message\n\n" : "") . "Please arrive on time. If you need to reschedule, please contact the other party.",
        $propertyAddress,
        $buyerEmail,
        $sellerEmail
    );
    
    // Send email to buyer
    $buyerMailSent = sendCalendarEmail(
        $buyerEmail,
        $buyerName,
        "Property Showing Confirmed - $propertyAddress",
        generateEmailHTML($buyerName, 'buyer', $slot, $propertyAddress, $sellerName, $message),
        $icsContent,
        "showing-{$requestId}.ics"
    );
    
    // Send email to seller
    $sellerMailSent = sendCalendarEmail(
        $sellerEmail,
        $sellerName,
        "Property Showing Confirmed - $propertyAddress",
        generateEmailHTML($sellerName, 'seller', $slot, $propertyAddress, $buyerName, $message),
        $icsContent,
        "showing-{$requestId}.ics"
    );
    
    if ($buyerMailSent && $sellerMailSent) {
        echo json_encode([
            'success' => true,
            'message' => 'Calendar invites sent successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to send some emails'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Calendar invite error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to send calendar invite: ' . $e->getMessage()
    ]);
}

// Generate iCalendar (.ics) file content
function generateICS($uid, $startDateTime, $endDateTime, $summary, $description, $location, $attendee1, $attendee2) {
    $now = new DateTime();
    $dtstamp = $now->format('Ymd\THis\Z');
    $dtstart = $startDateTime->format('Ymd\THis');
    $dtend = $endDateTime->format('Ymd\THis');
    
    // Escape special characters in iCalendar format
    $summary = str_replace([',', ';', "\n"], ['\\,', '\\;', '\\n'], $summary);
    $description = str_replace([',', ';', "\n"], ['\\,', '\\;', '\\n'], $description);
    $location = str_replace([',', ';', "\n"], ['\\,', '\\;', '\\n'], $location);
    
    $ics = "BEGIN:VCALENDAR\r\n";
    $ics .= "VERSION:2.0\r\n";
    $ics .= "PRODID:-//ListLeap//Property Showing//EN\r\n";
    $ics .= "METHOD:REQUEST\r\n";
    $ics .= "CALSCALE:GREGORIAN\r\n";
    $ics .= "BEGIN:VEVENT\r\n";
    $ics .= "UID:$uid\r\n";
    $ics .= "DTSTAMP:$dtstamp\r\n";
    $ics .= "DTSTART:$dtstart\r\n";
    $ics .= "DTEND:$dtend\r\n";
    $ics .= "SUMMARY:$summary\r\n";
    $ics .= "DESCRIPTION:$description\r\n";
    $ics .= "LOCATION:$location\r\n";
    $ics .= "STATUS:CONFIRMED\r\n";
    $ics .= "SEQUENCE:0\r\n";
    $ics .= "ATTENDEE;CN=Attendee1;ROLE=REQ-PARTICIPANT:mailto:$attendee1\r\n";
    $ics .= "ATTENDEE;CN=Attendee2;ROLE=REQ-PARTICIPANT:mailto:$attendee2\r\n";
    $ics .= "BEGIN:VALARM\r\n";
    $ics .= "TRIGGER:-PT30M\r\n";
    $ics .= "ACTION:DISPLAY\r\n";
    $ics .= "DESCRIPTION:Reminder: Property showing in 30 minutes\r\n";
    $ics .= "END:VALARM\r\n";
    $ics .= "END:VEVENT\r\n";
    $ics .= "END:VCALENDAR\r\n";
    
    return $ics;
}

// Send email with calendar invite
function sendCalendarEmail($to, $name, $subject, $htmlBody, $icsContent, $icsFilename) {
    try {
        $mail = getMailer();
        
        // Recipients
        $mail->addAddress($to, $name);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);
        
        // Add calendar attachment
        $mail->addStringAttachment($icsContent, $icsFilename, 'base64', 'text/calendar');
        
        return $mail->send();
    } catch (Exception $e) {
        error_log("Mailer Error: " . $e->getMessage());
        return false;
    }
}

// Generate email HTML
function generateEmailHTML($recipientName, $role, $slot, $propertyAddress, $otherPartyName, $message) {
    $roleText = $role === 'buyer' ? 'buyer' : 'seller';
    $otherRoleText = $role === 'buyer' ? 'seller' : 'buyer';
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; margin: 0; padding: 0; background-color: #f7f9fc; }
            .container { max-width: 600px; margin: 40px auto; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
            .header { background: linear-gradient(135deg, #1B4EFF, #4F7DFF); padding: 40px 30px; text-align: center; color: white; }
            .header h1 { margin: 0; font-size: 28px; font-weight: 700; }
            .header p { margin: 10px 0 0; font-size: 16px; opacity: 0.9; }
            .content { padding: 40px 30px; }
            .greeting { font-size: 18px; color: #0B1220; margin-bottom: 20px; }
            .info-box { background: #F0F9FF; border: 2px solid #BAE6FD; border-radius: 12px; padding: 20px; margin: 20px 0; }
            .info-row { display: flex; align-items: flex-start; margin-bottom: 12px; }
            .info-row:last-child { margin-bottom: 0; }
            .info-icon { width: 24px; margin-right: 12px; color: #1B4EFF; }
            .info-text { flex: 1; color: #2B3955; line-height: 1.6; }
            .info-text strong { display: block; color: #0B1220; font-weight: 600; margin-bottom: 4px; }
            .message-box { background: #FFF9E6; border-left: 4px solid #FFA500; padding: 16px; margin: 20px 0; border-radius: 8px; }
            .message-box p { margin: 0; color: #5B6477; font-style: italic; }
            .cta-button { display: inline-block; background: linear-gradient(135deg, #1B4EFF, #4F7DFF); color: white; text-decoration: none; padding: 14px 28px; border-radius: 10px; font-weight: 600; margin: 20px 0; }
            .footer { background: #F7F9FC; padding: 30px; text-align: center; color: #5B6477; font-size: 14px; border-top: 1px solid #E6EBF2; }
            .footer a { color: #1B4EFF; text-decoration: none; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>✅ Property Showing Confirmed</h1>
                <p>Your showing appointment has been scheduled</p>
            </div>
            
            <div class="content">
                <div class="greeting">
                    Hi ' . htmlspecialchars($recipientName) . ',
                </div>
                
                <p style="color: #2B3955; line-height: 1.6; margin-bottom: 20px;">
                    Great news! Your property showing has been confirmed. Please find the details below:
                </p>
                
                <div class="info-box">
                    <div class="info-row">
                        <div class="info-icon">📍</div>
                        <div class="info-text">
                            <strong>Property Address</strong>
                            ' . htmlspecialchars($propertyAddress) . '
                        </div>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-icon">📅</div>
                        <div class="info-text">
                            <strong>Date & Time</strong>
                            ' . htmlspecialchars($slot) . '
                        </div>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-icon">👤</div>
                        <div class="info-text">
                            <strong>' . ucfirst($otherRoleText) . '</strong>
                            ' . htmlspecialchars($otherPartyName) . '
                        </div>
                    </div>
                </div>
                
                ' . ($message ? '<div class="message-box"><p>"' . htmlspecialchars($message) . '"</p></div>' : '') . '
                
                <p style="color: #2B3955; line-height: 1.6; margin: 20px 0;">
                    <strong>📎 Calendar Invite Attached</strong><br>
                    A calendar invitation is attached to this email. Open it to add this showing to your Google Calendar, Outlook, or any other calendar app.
                </p>
                
                <p style="color: #5B6477; font-size: 14px; line-height: 1.6; margin-top: 30px; padding-top: 20px; border-top: 1px solid #E6EBF2;">
                    <strong>Important:</strong><br>
                    • Please arrive on time<br>
                    • If you need to reschedule, please contact the other party immediately<br>
                    • Bring a valid ID for verification<br>
                </p>
            </div>
            
            <div class="footer">
                <p>This is an automated message from <strong>ListLeap</strong></p>
                <p style="margin-top: 10px;">
                    <a href="https://listleap.com">Visit Website</a> | 
                    <a href="mailto:support@listleap.com">Contact Support</a>
                </p>
            </div>
        </div>
    </body>
    </html>
    ';
    
    return $html;
}

