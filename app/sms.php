<?php
/**
 * SMS Helper using Twilio
 * Sends SMS messages for phone verification
 */

require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Twilio\Rest\Client;
use Twilio\Exceptions\TwilioException;
use Twilio\Http\CurlClient;

/**
 * Send SMS using Twilio
 * @param string $to Recipient phone number (E.164 format: +1XXXXXXXXXX)
 * @param string $text Message text
 * @return bool Success status
 * @throws TwilioException if sending fails
 */
function send_sms($to, $text) {
    try {
        $sid   = env('TWILIO_SID');
        $token = env('TWILIO_TOKEN');
        $from  = env('TWILIO_FROM');
        
        // Debug logging
        error_log("=== SMS Debug Info ===");
        error_log("TO: {$to}");
        error_log("FROM: {$from}");
        error_log("SID: " . substr($sid, 0, 10) . "...");
        error_log("TOKEN: " . (empty($token) ? 'EMPTY' : 'EXISTS'));
        
        if (empty($sid) || empty($token) || empty($from)) {
            throw new Exception("Twilio credentials not configured in .env file");
        }
        
        // Create custom HTTP client with SSL verification disabled for development
        // WARNING: Only use this in development environment!
        // Twilio SDK 8.x: Pass options array to CurlClient constructor
        $httpClient = new CurlClient([
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false
        ]);
        
        $client = new Client($sid, $token);
        $client->setHttpClient($httpClient);
        
        $message = $client->messages->create(
            $to,
            [
                'from' => $from,
                'body' => $text
            ]
        );
        
        error_log("SMS sent successfully! Message SID: " . $message->sid);
        return true;
    } catch (TwilioException $e) {
        error_log("=== Twilio Error ===");
        error_log("Error Code: " . $e->getCode());
        error_log("Error Message: " . $e->getMessage());
        throw $e;
    }
}

