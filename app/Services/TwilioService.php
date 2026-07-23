<?php

namespace App\Services;

use Twilio\Rest\Client;

class TwilioService
{
    protected $client;
    protected $from;

   public function __construct()
{
    $this->client = new Client(
        config('services.twilio.sid'),
        config('services.twilio.token')
    );
    $this->from = config('services.twilio.phone');
}


    /**
     * Send SMS
     */
    public function sendSms($to, $message)
    {
        return $this->client->messages->create($to, [
            'from' => $this->from,
            'body' => $message,
        ]);
    }

    public function makeCall($receiverNumber)
    {
        return $this->client->calls->create(
            $receiverNumber,    // to -> customer or driver
            $this->from,        // from -> always your Twilio number
            [
                'url' => route('twilio.voice.answer') // TwiML webhook
            ]
        );
    }
    
    public function bridgeCall($callerNumber, $receiverNumber)
{
    return $this->client->calls->create(
        $callerNumber,   
        $this->from,
        [
           
        'url' => url('/api/customer/common/twilio/voice/bridge?userB=' . $receiverNumber)
        ]
    );
}

}
