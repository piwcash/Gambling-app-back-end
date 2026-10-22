<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\AuthTrait;
use Stripe\Webhook;
use Illuminate\Support\Str;
use App\Services\StripeService;
use Illuminate\Support\Facades\DB;



class UserController extends Controller
{
    use AuthTrait;

    // Convenience fee charged on token cash-outs.
    private const CASH_OUT_FEE_PERCENT = 5;
    
    public function updateProfile(Request $request)
{
    try{
        $user = parent::decryptToken();
        $userId = $user->id;
        
        if($request->hasFile('profile_photo')){
            if($user->profile_photo && file_exists(storage_path('app/public/uploads/profile_pictures/' . $user->profile_photo))){
                $this->unlinkFile('profile_pictures', $user->profile_photo);
            }
        
        $uploadResponse = $this->uploadSingleFile('profile_photo', 'profile_pictures', $request);
        
        if($uploadResponse['success'] == 1){
            $photo = $uploadResponse['fileName'];
        }else{
            $photo = '';
        }
        }else{
            $photo = $user->profile_photo;
        }
        
        $user->update([
            'full_name' => $request->full_name ?? $user->full_name,
            'profile_photo' => $photo,
            'country'      => $request->country ?? $user->country
            ]);
        
        $response = [
            "status" =>parent::statusCode("success"),
            "message"=>__("messages.profileupdate"),
            "data"=>$user
            ];
        
    }catch(\Exception $e){
        $response = [
            "status" =>parent::statusCode("error"),
            "message"=>$e->getMessage()
            ];
    }
    
    return parent::sendResponse($response);
}
    
    public function contactUs(Request $request)
{
    $rules = [
        'message' => 'required|string',
        'subject' => 'nullable|string|max:255',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $name = $user->full_name ;
        $name = $name !== '' ? $name : null;

        $this->ContactUs::create([
            'name'         => $name,
            'email'        => $user->email ?? null,
            'phone_number' => $user->phone_number ?? null,
            'subject'      => $validated['subject'] ?? null,
            'message'      => $validated['message'],
        ]);

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.contactRequestSubmitted"),
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function getSelfProfile()
{
    try {
        $user = parent::decryptToken();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.profileFetched"),
            "data"    => $user,
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function addFavoriteTeam(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
        'team_ids'   => 'required|array|min:1|max:2',
        'team_ids.*' => 'required|distinct|exists:teams,id',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();
        $fixture = $this->Fixture::find($validated['fixture_id']);

        $fixtureTeamIds = [
            $fixture->home_team_id,
            $fixture->away_team_id,
        ];

        if (!empty(array_diff($validated['team_ids'], $fixtureTeamIds))) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.teamNotInFixture"),
            ];

            return parent::sendResponse($response);
        }

        foreach ($validated['team_ids'] as $teamId) {
            $this->UserFavoriteTeam::firstOrCreate([
                'user_id'    => $user->id,
                'fixture_id' => $validated['fixture_id'],
                'team_id'    => $teamId,
            ]);
        }

        $favorites = $this->UserFavoriteTeam::with([
                'team:id,name,short_code,image_path',
            ])
            ->where('user_id', $user->id)
            ->where('fixture_id', $validated['fixture_id'])
            ->whereIn('team_id', $validated['team_ids'])
            ->get();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.teamAddedToFavorite"),
            "data"    => $favorites,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function removeFavoriteTeam(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $favorites = $this->UserFavoriteTeam::where('user_id', $user->id)
            ->where('fixture_id', $validated['fixture_id']);

        if (!$favorites->exists()) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.favoriteTeamNotFound"),
            ]);
        }

        $deletedCount = $favorites->delete();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.teamRemovedFromFavorite"),
            "data"    => [
                "fixture_id"   => $validated['fixture_id'],
                "deleted_count" => $deletedCount,
            ],
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function myFavoriteTeams(Request $request)
{
    // $rules = [
    //     'fixture_id' => 'required|exists:fixtures,id',
    // ];

    // $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $favorites = $this->UserFavoriteTeam::with([
                'team:id,name,short_code,image_path',
            ])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.favoriteTeamsFetched"),
            "data"    => $favorites,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function getNotifications()
{
    try {
        $user = parent::decryptToken();

        $this->Notification::where('receiver_id', $user->id)
            ->where('is_read', 0)
            ->update([
                'is_read' => 1,
                'read_at' => now(),
            ]);

        $notifications = $this->Notification::with([
                'sender:id,full_name,profile_photo',
                
            ])
            ->where('receiver_id', $user->id)
            ->latest()
            ->get();

        $response = [
            "status" => parent::statusCode("success"),
            "message" => __("messages.notificationsFetched"),
            "data" => $notifications,
        ];
    } catch (\Exception $e) {
        $response = [
            "status" => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function addCard(Request $request)
{
    try {
        $user = parent::decryptToken();
        $stripe = app(StripeService::class);

        if (!$user->stripe_customer_id) {
            $user->stripe_customer_id = $stripe->createCustomerForUser($user);
            $user->save();
        }

        $setupIntent = $stripe->createCardSetupIntent($user->stripe_customer_id);
        $ephemeralKey = StripeService::createEphermalKey($user->stripe_customer_id);

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => __('messages.setupIntentCreated'),
            'data' => [
                'setup_intent_client_secret' => $setupIntent['client_secret'],
                'ephemeral_key_secret' => $ephemeralKey['ephemeralKeySecret'],
                'customer_id' => $user->stripe_customer_id,
            ],
        ]);
    } catch (\Throwable $e) {
        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function getCards()
{
    try {
        $user = parent::decryptToken();

        if (!$user->stripe_customer_id) {
            return parent::sendResponse([
                'status' => parent::statusCode('success'),
                'message' => __('messages.cardsFetched'),
                'data' => [],
            ]);
        }

        $cards = app(StripeService::class)->listCards($user->stripe_customer_id);

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => __('messages.cardsFetched'),
            'data' => $cards,
        ]);
    } catch (\Throwable $e) {
        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function setDefaultCard(Request $request)
{
    $validated = $this->validateRequest($request, [
        'payment_method_id' => 'required',
    ]);

    try {
        $user = parent::decryptToken();

        app(StripeService::class)->setDefaultCard(
            $user->stripe_customer_id,
            $validated['payment_method_id']
        );

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => __('messages.cardUpdated'),
        ]);
    } catch (\Throwable $e) {
        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function deleteCard($paymentMethodId)
{
    try {
        $user = parent::decryptToken();

        app(StripeService::class)->detachCard(
            $paymentMethodId,
            $user->stripe_customer_id
        );

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => __('messages.cardDeleted'),
        ]);
    } catch (\Throwable $e) {
        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function withdrawTokens(Request $request)
{
    $validated = $this->validateRequest($request, [
        'amount' => 'required|numeric|min:10',
    ]);

    $withdrawal = null;

    try {
        $user = parent::decryptToken();

        $connected = DB::table('connected_accounts')
            ->where('user_id', $user->id)
            ->first();

        if (
            !$connected ||
            !$connected->details_submitted ||
            !$connected->payouts_enabled
        ) {
            throw new \Exception(
                __('messages.stripeAccountNotReady')
            );
        }

        $amount = (float) $validated['amount'];
        $amountInCents = (int) round($amount * 100);

        // $1 = 10 tokens
        $tokensRequired = (int) round($amount * 10);

        // Cash-out convenience fee.
        $cashOutFeePercent = self::CASH_OUT_FEE_PERCENT;

        $adminFeeInCents = (int) round(
            $amountInCents * ($cashOutFeePercent / 100)
        );

        $transferAmountInCents =
            $amountInCents - $adminFeeInCents;

        $withdrawal = DB::transaction(function () use (
            $user,
            $amountInCents,
            $tokensRequired,
            $adminFeeInCents,
            $transferAmountInCents,
            $cashOutFeePercent
        ) {
            $lockedUser = $this->User
                ->where('id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $balanceBefore = (int) (
                $lockedUser->tokens ?? 0
            );

            if ($balanceBefore < $tokensRequired) {
                throw new \Exception(
                    __('messages.insufficientTokens')
                );
            }

            $balanceAfter =
                $balanceBefore - $tokensRequired;

            // Keep tokens stored as string.
            $lockedUser->tokens = (string) $balanceAfter;
            $lockedUser->save();

            $reference = (string) Str::uuid();

            $transactionId = DB::table('transactions')
                ->insertGetId([
                    'user_id' => $lockedUser->id,
                    'reference' => $reference,
                    'type' => 'withdraw',
                    'amount_in_cents' => $amountInCents,
                    'currency' => config(
                        'services.stripe.currency',
                        'usd'
                    ),
                    'token_amount' => $tokensRequired,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'status' => 'pending',
                    'metadata' => json_encode([
                        'admin_fee_in_cents' =>
                            $adminFeeInCents,
                        'transfer_amount_in_cents' =>
                            $transferAmountInCents,
                        'admin_fee_percent' =>
                            $cashOutFeePercent,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            return [
                'transaction_id' => $transactionId,
                'reference' => $reference,
                'balance_after' => $balanceAfter,
            ];
        }, 3);

        try {
            $transfer = app(StripeService::class)
                ->createWithdrawalTransfer(
                    $connected->stripe_account_id,
                    $transferAmountInCents,
                    [
                        'reference' =>
                            $withdrawal['reference'],
                        'user_id' => (string) $user->id,
                        'type' => 'withdraw',
                    ]
                );
        } catch (\Throwable $e) {

            DB::transaction(function () use (
                $withdrawal,
                $e
            ) {
                $transaction = DB::table('transactions')
                    ->where(
                        'id',
                        $withdrawal['transaction_id']
                    )
                    ->lockForUpdate()
                    ->first();

                if (
                    !$transaction ||
                    $transaction->status !== 'pending'
                ) {
                    return;
                }

                $lockedUser = $this->User
                    ->where('id', $transaction->user_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedUser->tokens = (string) (
                    (int) $lockedUser->tokens +
                    (int) $transaction->token_amount
                );

                $lockedUser->save();

                DB::table('transactions')
                    ->where('id', $transaction->id)
                    ->update([
                        'status' => 'failed',
                        'failure_reason' =>
                            $e->getMessage(),
                        'updated_at' => now(),
                    ]);
            });

            throw $e;
        }

        DB::table('transactions')
            ->where('id', $withdrawal['transaction_id'])
            ->update([
                'provider_transaction_id' =>
                    $transfer['transfer_id'],
                'updated_at' => now(),
            ]);

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __(
                'messages.withdrawalSubmitted'
            ),
            'data' => [
                'transaction_id' =>
                    $withdrawal['transaction_id'],
                'transaction_reference' =>
                    $withdrawal['reference'],
                'transfer_id' => $transfer['transfer_id'],
                'status' => 'pending',
                'amount' => $amount,
                'currency' => strtoupper(config(
                    'services.stripe.currency',
                    'usd'
                )),
                'admin_fee_percent' =>
                    self::CASH_OUT_FEE_PERCENT,
                'admin_fee' => $adminFeeInCents / 100,
                'amount_transferred' =>
                    $transferAmountInCents / 100,
                'tokens_deducted' => $tokensRequired,
                'token_balance' =>
                    $withdrawal['balance_after'],
                'date_time' => now()->toDateTimeString(),
                'processing_time' => '1-3 business days',
            ],
        ];
    } catch (\Throwable $e) {
        $response = [
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

// public function paymentWebhook(Request $request)
// {
//     $payload = $request->getContent();
//     $signature = $request->header('Stripe-Signature');
//     $eventData = json_decode($payload, true);
//     $isThinEvent = ($eventData['object'] ?? null) === 'v2.core.event';

//     $secrets = [
//         config('services.stripe.webhook_secret'), 
//         config('services.stripe.connect_webhook_secret'),  // connected account events (v2 thin)
//     ];

//     $verified = false;
//     foreach ($secrets as $secret) {
//         if (empty($secret)) {
//             continue;
//         }

//         try {
//             if ($isThinEvent) {
//                 (new \Stripe\StripeClient(config('services.stripe.secret_key')))
//                     ->parseEventNotification($payload, $signature, trim($secret));
//             } else {
//                 \Stripe\Webhook::constructEvent($payload, $signature, trim($secret));
//             }
//             $verified = true;
//             break;
//         } catch (\Exception $e) {
//             continue;
//         }
//     }

//     if (!$verified) {
//         \Log::warning('Stripe webhook signature verification failed');
//         return response('Invalid signature', 400);
//     }

//     switch ($eventData['type'] ?? null) {
//         // connected account events
//         case 'v2.core.account[configuration.recipient].capability_status_updated':
//         case 'v2.core.account[requirements].updated':
//             $stripeAccountId = data_get($eventData, 'related_object.id');
//             if (!$stripeAccountId) {
//                 break;
//             }

//             $stripeAccount = \Illuminate\Support\Facades\Http::withToken(config('services.stripe.secret_key'))
//                 ->withHeaders(['Stripe-Version' => config('services.stripe.api_version')])
//                 ->get("https://api.stripe.com/v2/core/accounts/{$stripeAccountId}", [
//                     'include' => ['configuration.recipient', 'requirements'],
//                 ]);

//             if ($stripeAccount->failed()) {
//                 return response('Unable to retrieve Stripe account', 500);
//             }

//             $isFullyVerified = $stripeAccount->json('configuration.recipient.capabilities.stripe_balance.stripe_transfers.status') === 'active'
//                 && empty($stripeAccount->json('requirements.entries'));

//             $connected = \DB::table('connected_accounts')->where('stripe_account_id', $stripeAccountId)->first();
//             if (!$connected) {
//                 return response('Connected account not found', 404);
//             }

//             \DB::table('connected_accounts')->where('id', $connected->id)->update([
//                 'details_submitted' => $isFullyVerified,
//                 'updated_at' => now(),
//             ]);

//             if ($isFullyVerified) {
//                 \DB::table('users')->where('id', $connected->user_id)->where('step', '<', '3')->update([
//                     'step' => '3',
//                     'updated_at' => now(),
//                 ]);
//             }
//             break;

//         // payment events — add your success/paid handling here
//         case 'payment_intent.succeeded':
//         case 'checkout.session.completed':
//             // ...
//             break;
//     }

//     return response('Webhook handled', 200);
// }

public function paymentWebhook(Request $request)
{
    $payload = $request->getContent();
    $signature = $request->header('Stripe-Signature');
    $event = json_decode($payload, true);

    if (!$event) {
        return response('Invalid payload', 400);
    }

    $isV2 = ($event['object'] ?? null) === 'v2.core.event';
    $verified = false;

    $secrets = array_filter([
        config('services.stripe.webhook_secret'),
        config('services.stripe.connect_webhook_secret'),
    ]);

    foreach ($secrets as $secret) {
        try {
            if ($isV2) {
                (new \Stripe\StripeClient(
                    config('services.stripe.secret_key')
                ))->parseEventNotification(
                    $payload,
                    $signature,
                    $secret
                );
            } else {
                \Stripe\Webhook::constructEvent(
                    $payload,
                    $signature,
                    $secret
                );
            }

            $verified = true;
            break;
        } catch (\Throwable $e) {
            // Try the next webhook secret.
        }
    }

    if (!$verified) {
        return response('Invalid signature', 400);
    }

    $type = $event['type'] ?? null;

    if ($type === 'payment_intent.succeeded') {
        $paymentIntent = data_get($event, 'data.object', []);

        if (data_get($paymentIntent, 'metadata.type') !== 'token_purchase') {
            return response('Payment ignored', 200);
        }

        DB::transaction(function () use ($paymentIntent) {
            $transaction = DB::table('transactions')
                ->where('provider_transaction_id', data_get($paymentIntent, 'id'))
                ->where('type', 'token_purchase')
                ->lockForUpdate()
                ->first();

            if (!$transaction || $transaction->status !== 'pending') {
                return;
            }

            $user = DB::table('users')
                ->where('id', $transaction->user_id)
                ->lockForUpdate()
                ->first();

            if (!$user) {
                return;
            }

            $balanceBefore = (int) ($user->tokens ?? 0);
            $balanceAfter = $balanceBefore + (int) $transaction->token_amount;

            DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'tokens' => (string) $balanceAfter,
                    'updated_at' => now(),
                ]);

            DB::table('transactions')
                ->where('id', $transaction->id)
                ->update([
                    'status' => 'completed',
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        return response('Token purchase completed', 200);
    }

    /*
     * Withdrawal transfer created successfully.
     */
    if ($type === 'transfer.created') {
        $transfer = data_get($event, 'data.object', []);
        $transferId = data_get($transfer, 'id');
        $reference = data_get(
            $transfer,
            'metadata.reference'
        );

        if ($transferId && $reference) {
            \DB::table('transactions')
                ->where('reference', $reference)
                ->where('type', 'withdraw')
                ->where('status', 'pending')
                ->update([
                    'status' => 'completed',
                    'provider_transaction_id' =>
                        $transferId,
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        return response(
            'Transfer completed',
            200
        );
    }

    /*
     * Withdrawal transfer reversed.
     */
    if ($type === 'transfer.reversed') {
        $transfer = data_get($event, 'data.object', []);
        $transferId = data_get($transfer, 'id');
        $reference = data_get(
            $transfer,
            'metadata.reference'
        );

        $fullyReversed = (bool) data_get(
            $transfer,
            'reversed',
            false
        );

        if (!$reference || !$fullyReversed) {
            return response(
                'Transfer reversal ignored',
                200
            );
        }

        \DB::transaction(function () use (
            $reference,
            $transferId
        ) {
            $transaction = \DB::table('transactions')
                ->where('reference', $reference)
                ->where('type', 'withdraw')
                ->lockForUpdate()
                ->first();

            if (
                !$transaction ||
                $transaction->status === 'failed'
            ) {
                return;
            }

            $user = \DB::table('users')
                ->where('id', $transaction->user_id)
                ->lockForUpdate()
                ->first();

            if (!$user) {
                return;
            }

            // Restore withdrawn tokens.
            \DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'tokens' => (string) (
                        (int) ($user->tokens ?? 0) +
                        (int) $transaction->token_amount
                    ),
                    'updated_at' => now(),
                ]);

            \DB::table('transactions')
                ->where('id', $transaction->id)
                ->update([
                    'status' => 'failed',
                    'provider_transaction_id' =>
                        $transferId,
                    'failure_reason' =>
                        'Stripe transfer reversed.',
                    'completed_at' => null,
                    'updated_at' => now(),
                ]);
        });

        return response(
            'Transfer reversal handled',
            200
        );
    }

    /*
     * Stripe connected-account events.
     */
    $accountId = null;
    $detailsSubmitted = false;
    $chargesEnabled = false;
    $payoutsEnabled = false;
    $isFullyVerified = false;

    /*
     * Stripe V1 account update.
     */
    if ($type == 'account.updated') {
        $account = data_get(
            $event,
            'data.object',
            []
        );

        $accountId = data_get($account, 'id');

        $detailsSubmitted = (bool) data_get(
            $account,
            'details_submitted'
        );

        $chargesEnabled = (bool) data_get(
            $account,
            'charges_enabled'
        );

        $payoutsEnabled = (bool) data_get(
            $account,
            'payouts_enabled'
        );

        $isFullyVerified =
            $chargesEnabled &&
            $payoutsEnabled &&
            empty(data_get(
                $account,
                'requirements.currently_due',
                []
            )) &&
            empty(data_get(
                $account,
                'requirements.past_due',
                []
            ));
    }

    /*
     * Stripe V2 account update.
     */
    elseif (in_array($type, [
        'v2.core.account.updated',
        'v2.core.account[requirements].updated',
        'v2.core.account[configuration.merchant].capability_status_updated',
        'v2.core.account[configuration.recipient].capability_status_updated',
    ], true)) {
        $accountId = data_get(
            $event,
            'related_object.id'
        );

        $stripeAccount =
            \Illuminate\Support\Facades\Http::withToken(
                config('services.stripe.secret_key')
            )
            ->withHeaders([
                'Stripe-Version' =>
                    config('services.stripe.api_version'),
            ])
            ->get(
                "https://api.stripe.com/v2/core/accounts/{$accountId}",
                [
                    'include' => [
                        'configuration.merchant',
                        'configuration.recipient',
                        'requirements',
                    ],
                ]
            );

        if ($stripeAccount->failed()) {
            return response(
                'Unable to retrieve Stripe account',
                500
            );
        }

        $requirements = $stripeAccount->json(
            'requirements.entries'
        );

        $detailsSubmitted =
            is_array($requirements) &&
            empty($requirements);

        $chargesEnabled = $stripeAccount->json(
            'configuration.merchant.capabilities.card_payments.status'
        ) === 'active';

        $payoutsEnabled =
            $stripeAccount->json(
                'configuration.merchant.capabilities.stripe_balance.payouts.status'
            ) === 'active'
            ||
            $stripeAccount->json(
                'configuration.recipient.capabilities.stripe_balance.payouts.status'
            ) === 'active';

        $transfersEnabled = $stripeAccount->json(
            'configuration.recipient.capabilities.stripe_balance.stripe_transfers.status'
        ) === 'active';

        $isFullyVerified =
            $detailsSubmitted &&
            $chargesEnabled &&
            $payoutsEnabled &&
            $transfersEnabled;
    } else {
        return response('Webhook ignored', 200);
    }

    if (!$accountId) {
        return response('Account id missing', 400);
    }

    $connected = \DB::table('connected_accounts')
        ->where('stripe_account_id', $accountId)
        ->first();

    if (!$connected) {
        return response(
            'Connected account not found',
            404
        );
    }

    \DB::table('connected_accounts')
        ->where('id', $connected->id)
        ->update([
            'details_submitted' =>
                $detailsSubmitted,
            'charges_enabled' =>
                $chargesEnabled,
            'payouts_enabled' =>
                $payoutsEnabled,
            'updated_at' => now(),
        ]);

    if ($isFullyVerified) {
        \DB::table('users')
            ->where('id', $connected->user_id)
            ->update([
                'step' => '3',
                'updated_at' => now(),
            ]);
    }

    return response('Webhook handled', 200);
}
public function getTransactions(Request $request)
{
    try {
        $user = parent::decryptToken();

        $limit = min(
            max((int) ($request->limit ?? 20), 1),
            100
        );

        $currentTokens = DB::table('users')
                ->where('id', $user->id)
                ->value('tokens');

        $transactions = DB::table('transactions')
            ->where('user_id', $user->id)
            ->latest('id')
            ->paginate($limit);

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __('messages.transactionsFetched'),
            'data' => [
                'current_tokens' => (string) (
                    $currentTokens ?? '0'
                ),
                'transactions' => $transactions,
            ],
        ];
    } catch (\Exception $e) {
        $response = [
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function completeAgentProfile(Request $request)
{
    $validated = $this->validateRequest($request, [
        'full_name' => 'required',
        'date_of_birth' => 'required|date|before:today',
        'ssn' => 'required',
        'country' => 'required',
        'email'  => 'required',
        'profile_photo' => 'nullable',
    ]);

    try {
        $user = parent::decryptToken();
        $photo = $user->profile_photo;

        if ($request->hasFile('profile_photo')) {
            $upload = $this->uploadSingleFile(
                'profile_photo',
                'profile_pictures',
                $request
            );

            if ($upload['success'] != 1) {
                throw new \Exception($upload['message']);
            }

            $photo = $upload['fileName'];
        }

        $user->update([
            'full_name' => trim($validated['full_name']),
            'date_of_birth' => $validated['date_of_birth'],
            'ssn' => $validated['ssn'],
            'country' => strtoupper($validated['country']),
            'profile_photo' => $photo,
            'email' => $validated['email'],
            'step' => max((int) $user->step, 3),
        ]);

        $stripe = app(\App\Services\StripeService::class);

        if (!$user->stripe_customer_id) {
            $customer = $stripe->createCustomer([
                'countryCode' => '',
                'phoneNumber' => $user->phone_number ?? '',
                'fullName' => $user->full_name,
                'email' => $user->email,
            ]);

            if (($customer['status'] ?? 0) != 1) {
                throw new \Exception(
                    $customer['message'] ?? 'Unable to create Stripe customer.'
                );
            }

            $user->update([
                'stripe_customer_id' => $customer['customerID'],
            ]);
        }

        $connectedAccount = \App\Models\ConnectedAccount::where(
            'user_id',
            $user->id
        )->first();

        if (!$connectedAccount) {
            $nameParts = preg_split('/\s+/', $user->full_name, 2);

            $account = $stripe->createAccount([
                'email' => $user->email,
                'country' => $user->country,
                'firstName' => $nameParts[0] ?? '',
                'lastName' => $nameParts[1] ?? $nameParts[0] ?? '',
                'countryCode' => '',
                'phoneNumber' => $user->phone_number ?? '',
            ]);

            if (($account['status'] ?? 0) != 1) {
                throw new \Exception(
                    $account['message']
                        ?? 'Unable to create Stripe connected account.'
                );
            }

            $connectedAccount = \App\Models\ConnectedAccount::create([
                'user_id' => $user->id,
                'stripe_account_id' => $account['accountID'],
            ]);
        }

        $onboardingUrl = $stripe->createOnboardingLink(
            $connectedAccount->stripe_account_id
        );

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => __('messages.profilecreated'),
            'data' => array_merge($user->toArray(), [
                'stripe_account_id' => $connectedAccount->stripe_account_id,
                'stripe_onboarding_url' => $onboardingUrl,
            ]),
        ]);
    } catch (\Exception $e) {
        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function completeAgentAddress(Request $request)
{
    $user = parent::decryptToken();

    $user->update([
        'house_flat_number' => $request->house_flat_number,
        'street_area_locality' => $request->street_area_locality,
        'city' => $request->city,
        'state' => $request->state,
        'postal_code' => $request->postal_code,
        'country' => $request->country,
        'step' => 4,
    ]);

    return parent::sendResponse([
        'status' => parent::statusCode('success'),
        'message' => 'Address saved successfully.',
        'data' => $user,
    ]);
}

public function uploadAgentDocument(Request $request)
{
    $user = parent::decryptToken();

    $fileName = $user->document_front;

    if ($request->hasFile('document_front')) {
        $upload = $this->uploadSingleFile('document_front', 'agent_documents', $request);
        $fileName = $upload['success'] == 1 ? $upload['fileName'] : $fileName;
    }

    $user->update([
        'document_type' => $request->document_type,
        'document_front' => $fileName,
        'step' => 5,
    ]);

    return parent::sendResponse([
        'status' => parent::statusCode('success'),
        'message' => 'Document uploaded successfully.',
        'data' => $user,
    ]);
}

}