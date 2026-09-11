<?php

namespace App\Services;

use Stripe\Stripe;
use Stripe\Account;
use Stripe\File;
use Stripe\AccountLink;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use App\Models\Transaction;
use App\Models\User;
use Stripe\Event;
use Stripe\Webhook;
use Illuminate\Support\Facades\Http;

class StripeService
{
    private $stripe;
    private const COUNTRY_CODES = [
        'india' => 'IN',
        'in' => 'IN',
        'united states' => 'US',
        'united states of america' => 'US',
        'usa' => 'US',
        'us' => 'US',
        'united kingdom' => 'GB',
        'uk' => 'GB',
        'great britain' => 'GB',
        'canada' => 'CA',
        'ca' => 'CA',
        'australia' => 'AU',
        'au' => 'AU',
    ];

    public function __construct()
    {
        Stripe::setApiKey(config('services.stripe.secret_key'));
        $this->stripe = new StripeClient(config('services.stripe.secret_key'));
    }

 //link method

    public function createOnboardingLink(string $accountId): string
    {
        $link = $this->stripe->accountLinks->create([
            'account' => $accountId,
            'type' => 'account_onboarding',
            'refresh_url' => config('services.stripe.refresh_url'),
            'return_url' => config('services.stripe.return_url'),
        ]);

        return $link->url;
    }

    public function createConnectedAccount(?string $email = null): string
    {
        $response = $this->createAccount(['email' => $email]);

        if (($response['status'] ?? 0) != 1) {
            throw new \Exception($response['message'] ?? 'Unable to create Stripe connected account.');
        }

        return $response['accountID'];
    }

    public function createCustomerForUser($user): string
    {
        $payload = [
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ];

        if (!empty($user->email)) {
            $payload['email'] = $user->email;
        }

        if (!empty($user->full_name)) {
            $payload['name'] = $user->full_name;
        }

        if (!empty($user->phone_number)) {
            $payload['phone'] = $user->phone_number;
        }

        $customer = $this->stripe->customers->create($payload);

        return $customer->id;
    }

     public function createTokenPaymentIntent(
        $user,
        int $amountInCents,
        int $tokens
    ): array {
        $paymentIntent = $this->stripe->paymentIntents->create([
            'amount' => $amountInCents,
            'currency' => 'usd',
            'customer' => $user->stripe_customer_id,
            'setup_future_usage' => 'off_session',
            'automatic_payment_methods' => [
                'enabled' => true,
            ],
            'metadata' => [
                'type' => 'token_purchase',
                'user_id' => (string) $user->id,
                'tokens' => (string) $tokens,
            ],
        ]);
    
        return [
            'payment_intent_id' => $paymentIntent->id,
            'client_secret' => $paymentIntent->client_secret,
            'status' => $paymentIntent->status,
            'amount_in_cents' => $paymentIntent->amount,
            'currency' => $paymentIntent->currency,
        ];
    }
    
    public function retrievePaymentIntent(string $paymentIntentId): array
    {
        $paymentIntent = $this->stripe->paymentIntents->retrieve(
            $paymentIntentId,
            []
        );
    
        return [
            'status' => $paymentIntent->status,
            'amount_received' => $paymentIntent->amount_received,
            'currency' => $paymentIntent->currency,
            'user_id' => (string) (
                $paymentIntent->metadata->user_id ?? ''
            ),
            'tokens' => (string) (
                $paymentIntent->metadata->tokens ?? ''
            ),
        ];
    }

public function createWithdrawalTransfer(string $accountId,int $amountInCents,array $metadata = [],?string $idempotencyKey = null): array {
    $requestOptions = [];

    if ($idempotencyKey) {
        $requestOptions['idempotency_key'] =
            $idempotencyKey;
    }

    $transfer = $this->stripe->transfers->create([
        'amount' => $amountInCents,
        'currency' => config(
            'services.stripe.currency',
            'usd'
        ),
        'destination' => $accountId,
        'metadata' => $metadata,
    ], $requestOptions);

    return [
        'transfer_id' => $transfer->id,
        'amount_in_cents' => $transfer->amount,
        'currency' => $transfer->currency,
    ];
}

    //Bank account api's
    public function connectedAccountArray($payload)
    {
        $dob = null;

        if (!empty($payload['dob']) && is_string($payload['dob']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $payload['dob'])) {
            $dobParts = explode("-", $payload['dob']);
            $dob = [
                'day' => $dobParts[2],
                'month' => $dobParts[1],
                'year' => $dobParts[0],
            ];
        }

        $phone = trim(($payload['countryCode'] ?? '') . ' ' . ($payload['phoneNumber'] ?? ''));

        $connectedAccountArray = [
            'type' => 'express',
            'business_type' => 'individual',
            'country' => $this->normalizeStripeCountry($payload['country'] ?? config('services.stripe.country', env('STRIPE_COUNTRY'))),
            'capabilities' => [
                'card_payments' => ['requested' => true],
                'transfers' => ['requested' => true],
            ],
            "business_profile" => [
                "url" => "https://lokesh-dev.parastechnologies.in/sports-betting/",
                "mcc" => 4722,
            ],
            'individual' => [
                // "id_number" => $payload['idNumber'],
                "first_name" => $payload['firstName'] ?? '',
                "last_name" => $payload['lastName'] ?? '',
                // "address" => [
                //                 "city" => $payload['city'] ?? '',
                //                 "country" => $payload['country'] ?? env('STRIPE_COUNTRY'),
                //                 "line1" => $payload['addressLine1'] ?? '',
                //                 "line2" => $payload['addressLine2'] ?? '',
                //                 "postal_code" => $payload['postalCode'] ?? '',
                //                 "state" => $payload['state'] ?? ''
                //             ],
            ],
        //   "tos_acceptance" =>[
        //         "date" => time(),
        //         "ip"   => $_SERVER['REMOTE_ADDR'],
        //     ],
        ];

        if (!empty($payload['email'])) {
            $connectedAccountArray['email'] = $payload['email'];
            $connectedAccountArray['individual']['email'] = $payload['email'];
        }

        if ($phone !== '') {
            $connectedAccountArray['individual']['phone'] = $phone;
        }

        if ($dob) {
            $connectedAccountArray['individual']['dob'] = $dob;
        }

        return $connectedAccountArray;
    }
    
    public function createAccount($payload)
    {
        try{
            $connectedAccountArray = $this->connectedAccountArray($payload);
            $responseData = $this->createAccountV2($connectedAccountArray);

            $response = ['status'=>1, 'accountID' => $responseData['id']];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }catch (\Exception $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }

    private function createAccountV2(array $payload): array
{
    $accountPayload = [
        'identity' => [
            'country' => $this->normalizeStripeCountry($payload['country'] ?? config('services.stripe.country', 'US')),
            'entity_type' => 'individual',
        ],
        'dashboard' => 'express',
        'defaults' => [
            'responsibilities' => [
                'fees_collector' => 'application',
                'losses_collector' => 'application',
            ],
        ],
        'configuration' => [
            'merchant' => [
                'capabilities' => [
                    'card_payments' => ['requested' => true],
                ],
            ],
            'recipient' => [
                'capabilities' => [
                    'stripe_balance' => [
                        'stripe_transfers' => ['requested' => true],
                    ],
                ],
            ],
        ],
    ];

    if (!empty($payload['email'])) {
        $accountPayload['contact_email'] = $payload['email'];
    }

    if (!empty($payload['individual']['first_name']) || !empty($payload['individual']['last_name'])) {
        $accountPayload['display_name'] = trim(
            ($payload['individual']['first_name'] ?? '') . ' ' . ($payload['individual']['last_name'] ?? '')
        );
    }

    // personal details — was missing, so Stripe asked for it again
    if (!empty($payload['individual']['first_name'])) {
        $accountPayload['identity']['individual']['given_name'] = $payload['individual']['first_name'];
    }
    if (!empty($payload['individual']['last_name'])) {
        $accountPayload['identity']['individual']['surname'] = $payload['individual']['last_name'];
    }
    if (!empty($payload['individual']['email'])) {
        $accountPayload['identity']['individual']['email'] = $payload['individual']['email'];
    }
    if (!empty($payload['individual']['phone'])) {
        $accountPayload['identity']['individual']['phone'] = $payload['individual']['phone'];
    }
    if (!empty($payload['individual']['dob'])) {
        $accountPayload['identity']['individual']['date_of_birth'] = array_map('intval', $payload['individual']['dob']);
    }

    // business/public details — was missing, so Business/Public steps stayed unchecked
    if (!empty($payload['business_profile']['mcc'])) {
        $accountPayload['configuration']['merchant']['mcc'] = (string) $payload['business_profile']['mcc'];
    }
    if (!empty($payload['business_profile']['url'])) {
        $accountPayload['defaults']['profile']['business_url'] = $payload['business_profile']['url'];
    }

    if (!empty($payload['individual']['first_name']) || !empty($payload['individual']['last_name'])) {
        $accountPayload['display_name'] = trim(
            ($payload['individual']['first_name'] ?? '') . ' ' . ($payload['individual']['last_name'] ?? '')
        );
    }

    $response = Http::withToken(config('services.stripe.secret_key'))
        ->withHeaders([
            'Stripe-Version' => config('services.stripe.api_version'),
        ])
        ->asJson()
        ->post('https://api.stripe.com/v2/core/accounts', $accountPayload);

    if ($response->failed()) {
        throw new \Exception(
            $response->json('error.message') ?? $response->json('message') ?? $response->body()
        );
    }

    if (!$response->json('id')) {
        throw new \Exception('Stripe account id was not returned.');
    }

    return $response->json();
}

    private function normalizeStripeCountry($country): string
    {
        $country = trim((string) $country);

        if ($country === '') {
            return config('services.stripe.country', 'US');
        }

        $key = strtolower($country);

        if (isset(self::COUNTRY_CODES[$key])) {
            return self::COUNTRY_CODES[$key];
        }

        if (preg_match('/^[a-zA-Z]{2}$/', $country)) {
            return strtoupper($country);
        }

        return config('services.stripe.country', 'US');
    }
    
    public function verifyDocs($payload)
    {
        try{
            $frontFile = File::create([
                'purpose' => 'identity_document', 
                'file' => fopen('storage/app/public/uploads/vehicle/documents/drivingLicenceFront/'.$payload['frontFile'], 'r'),  
            ]);
            
            $backFile = File::create([
                'purpose' => 'identity_document', 
                'file' => fopen('storage/app/public/uploads/vehicle/documents/drivingLicenceBack/'.$payload['backFile'], 'r'),  
            ]);
            
            if($frontFile->id && $backFile->id){
                $account = \Stripe\Account::update($payload['accountID'],[
    				"individual" => [
        					"verification"=> [
        					"document"=> [
            					"back"=> $backFile->id,
            					"details"=> null,
            					"details_code"=> null,
            					"front"=> $frontFile->id
        				    ],
        				],
                    ]
    			]);
    			
    			$response = ["status" => 1, "verificationStatus" => $account['individual']['verification']->status];
	        }
	        else{
	            $response = ["status" => 0,"message" => __('messages.wrong')];
	        }
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function createBankToken($payload)
    {
        try{
            $createBankToken = \Stripe\Token::create(array(
				"bank_account" => array(
					"country" => env('STRIPE_COUNTRY'),
					"currency" => env('STRIPE_CURRENCY'),
					"account_holder_name" =>  $payload['accountHolderName'],
					"account_holder_type" => "individual",
					"routing_number" => $payload['routingNumber'],
					"account_number" => $payload['accountNumber']
				)
			));
			
            $response = ["status" => 1, "bankToken" => $createBankToken->id];
        }
        catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function createExternalAccount($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET')); 
            
            $createExternalAccount = $stripe->accounts->createExternalAccount(
                $payload['accountID'],
                ['external_account' => $payload['bankToken']]
            );
			
            $response = ["status" => 1, "externalAccountID" => $createExternalAccount->id];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function updateExternalAccount($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET')); 
            
            $updateExternalAccount = $stripe->accounts->updateExternalAccount(
                $payload['accountID'],
                $payload['externalAccountID'],
                [
                    'default_for_currency' => true,
                ]
            );
		
            $response = ["status" => 1];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    //Payment api's
    public function createPaymentToken($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_PUBLISHABLE_KEY')); 
            $createPaymentToken = $stripe->tokens->create([
              'card' => [
                'number' => $payload['cardNumber'],
                'exp_month' => $payload['expMonth'],
                'exp_year' => $payload['expYear'],
                'cvc' => $payload['cvc'],
              ],
            ]);
			
            $response = ["status" =>1, "paymentToken"=> $createPaymentToken->id, "cardType"=>$createPaymentToken['card']['brand']];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function createCustomer($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET'));
            
            $createCustomer = $stripe->customers->create([
            	'phone' => $payload['countryCode'].$payload['phoneNumber'],
            	'name'  => $payload['fullName']
            ]);
			
            $response = ["status" =>1, "customerID"=>$createCustomer->id];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    // public function createPayment($payload)
    // {
    //     try{
    //         $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET'));
             
    //         $amount = (int) round($payload['amount'] * 100);

    //         $createPayment = $stripe->paymentIntents->create(
    //         	[
    //         		'amount' => $amount,
    //         		'currency' => env('STRIPE_CURRENCY'),
    //         		'payment_method_types' => ['card'],
    //         		'customer' => $payload['customerID'],
    //         		'confirmation_method' => 'manual',
    //         		'confirm' => true,
    //         		'payment_method_data' => [
    //         			'type' => 'card',
    //         			'card' => [
    //         				'token' => $payload['paymentToken'],
    //         			]
    //         		],
    //         		"description" => "Payment Trip ID : ".$payload['bookingID']
    //         	] 
    //         );
      
    //         $response = ['status'=>'1','paymentIntentID'=>$createPayment->id];
    //     }catch (ApiErrorException $e) {
    //         $response = ['status'=>0, 'message' => $e->getMessage()];
    //     }
    //     return $response;
    // }
    
      public function createPayment($payload){
        try{
             $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET'));
            
            $amount = (int) round($payload['amount'] * 100);
            
            $createPaymentIntent=$stripe->paymentIntents->create([
              'amount' => $amount,
              'currency' => 'usd',
              'customer' => $payload['customerID'],
              'metadata' => $payload['metadata'],
              'automatic_payment_methods' => [
                'enabled' => 'true',
              ],
            ]);
            
            $response=[
                "status"=>1,
                "paymentIntentID"=>$createPaymentIntent->id,
                "clientSecret"=>$createPaymentIntent->client_secret,
            ];
        }
        catch(\Exception $e)
        {
            $response=[
                "status"=>0, 
                "message"=>$e->getMessage()  
            ];
        }  
        return $response; 
    }
    
    public static function createEphermalKey($customerID){
    try{
        \Stripe\Stripe::setApiKey(env('STRIPE_SECRET'));
        $stripe_version = \Stripe\Stripe::getApiVersion(); 
        $createEphemeralKey = \Stripe\EphemeralKey::create(
            ['customer' => $customerID],
            ['stripe_version' => $stripe_version]
        );
        $response = ["status"=>1,"ephemeralKeySecret"=>$createEphemeralKey->secret];
    }catch(Exception $e){
        $messages=$e->getMessage();
        $response = ["status"=>0,"message"=>$messages];
    }
    return $response;
}
    
    public function createTransfer($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET'));
            
            $createTransfer = $stripe->transfers->create([ 
        	  'amount' => (int) round(100 * $payload['amount']),
        	  'currency' => env('STRIPE_CURRENCY'),
        	  'destination' => $payload['accountID'],
        	]);
			
            $response = ["status" => 1, 'transferID'=> $createTransfer->id];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function createReversal($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET'));
            
			$createReversal = $stripe->transfers->createReversal(
              $payload['transferID'],
              ['amount' => 100 * $payload['amount']]
            );
            $response = ["status" => 1];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function createRefund($payload)
    {
        try{
            $stripe = new \Stripe\StripeClient(env('STRIPE_SECRET'));
            
			$createRefund = $stripe->refunds->create([
              'payment_intent' => $payload['paymentIntentID'],    
              'amount' => (int) round(100 * $payload['amount'])
            ]);

            $response = ["status" => 1];
        }catch (ApiErrorException $e) {
            $response = ['status'=>0, 'message' => $e->getMessage()];
        }
        return $response;
    }
    
    public function createCardSetupIntent(string $customerId): array
{
    $setupIntent = $this->stripe->setupIntents->create([
        'customer' => $customerId,
        'payment_method_types' => ['card'],
        'usage' => 'off_session',
    ]);

    return [
        'setup_intent_id' => $setupIntent->id,
        'client_secret' => $setupIntent->client_secret,
    ];
}

    public function listCards(string $customerId): array
    {
        $customer = $this->stripe->customers->retrieve($customerId, []);
    
        $paymentMethods = $this->stripe->paymentMethods->all([
            'customer' => $customerId,
            'type' => 'card',
        ]);
    
        $defaultId = $customer->invoice_settings->default_payment_method ?? null;
    
        $cards = [];
    
        foreach ($paymentMethods->data as $pm) {
            $cards[] = [
                'payment_method_id' => $pm->id,
                'brand' => $pm->card->brand,
                'last_four' => $pm->card->last4,
                'expiry_month' => $pm->card->exp_month,
                'expiry_year' => $pm->card->exp_year,
                'is_default' => $pm->id === $defaultId,
            ];
        }
    
        return $cards;
    }

    public function setDefaultCard(string $customerId, string $paymentMethodId): void
    {
        $this->stripe->customers->update($customerId, [
            'invoice_settings' => [
                'default_payment_method' => $paymentMethodId,
            ],
        ]);
    }
    
    public function detachCard(string $paymentMethodId, string $customerId): void
    {
        $paymentMethod = $this->stripe->paymentMethods->retrieve($paymentMethodId, []);
    
        // ownership check so a user can't detach someone else's card by guessing an id
        if (($paymentMethod->customer ?? null) !== $customerId) {
            throw new \Exception(__('messages.cardNotFound'));
        }
    
        $this->stripe->paymentMethods->detach($paymentMethodId);
    }
    
   public function chargeSavedPaymentMethod(
        $user,
        string $paymentMethodId,
        int $amountInCents,
        int $tokens
    ): array {
        $this->stripe->customers->retrievePaymentMethod(
            $user->stripe_customer_id,
            $paymentMethodId,
            []
        );

        $paymentIntent = $this->stripe->paymentIntents->create([
            'amount' => $amountInCents,
            'currency' => config('services.stripe.currency', 'usd'),
            'customer' => $user->stripe_customer_id,
            'payment_method' => $paymentMethodId,
            'automatic_payment_methods' => [
                'enabled' => true,
                'allow_redirects' => 'never',
            ],
            'confirm' => true,
            'metadata' => [
                'type' => 'token_purchase',
                'user_id' => (string) $user->id,
                'tokens' => (string) $tokens,
            ],
        ]);

        return [
            'payment_intent_id' => $paymentIntent->id,
            'client_secret' => $paymentIntent->client_secret,
            'status' => $paymentIntent->status,
            'amount_received' => $paymentIntent->amount_received,
            'currency' => $paymentIntent->currency,
        ];
    }
    
}
