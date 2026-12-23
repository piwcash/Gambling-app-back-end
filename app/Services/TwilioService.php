<?php

namespace App\Services;

use Twilio\Rest\Client;

class TwilioService
{
    protected $client;
    protected $verifyServiceSid;

    public function __construct()
    {
        $this->client = new Client(
            config('services.twilio.sid'),
            config('services.twilio.token')
        );

        $this->verifyServiceSid = config(
            'services.twilio.verify_service_sid'
        );
    }

    public function sendOtp($to, $otp)
    {
        return $this->client
            ->verify
            ->v2
            ->services($this->verifyServiceSid)
            ->verifications
            ->create(
                $to,
                'sms',
                [
                    'customCode' => (string) $otp,
                ]
            );
    }
}