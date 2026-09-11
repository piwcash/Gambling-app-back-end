<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $title,
        public string $message,
        public ?int $adminId = null
    ) {
    }

    public function handle(): void
    {
        User::select('id', 'device_type', 'device_token', 'is_notification')
            ->chunkById(200, function ($users) {
                $now = now();

                $rows = $users->map(function ($user) use ($now) {
                    return [
                        'sender_id' => null,
                        'receiver_id' => $user->id,
                        'type' => 'admin_broadcast',
                        'title' => $this->title,
                        'message' => $this->message,
                        'data' => json_encode([
                            'admin_id' => $this->adminId,
                        ]),
                        'is_read' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                })->all();

                Notification::insert($rows);

                foreach ($users as $user) {
                    if (
                        !$user->is_notification ||
                        empty($user->device_token)
                    ) {
                        continue;
                    }

                    $this->sendPush($user);
                }
            });
    }

    private function sendPush($user): void
    {
        try {
            $serviceAccountPath = storage_path('app/public/firebase/firebase.json');

            if (!file_exists($serviceAccountPath)) {
                Log::warning('Firebase service file not found.');
                return;
            }

            $serviceAccount = json_decode(
                file_get_contents($serviceAccountPath),
                true
            );

            $clientEmail = $serviceAccount['client_email'];
            $privateKey = $serviceAccount['private_key'];
            $projectId = $serviceAccount['project_id'];

            $jwt = JWT::encode([
                'iss' => $clientEmail,
                'sub' => $clientEmail,
                'aud' => 'https://fcm.googleapis.com/',
                'iat' => time(),
                'exp' => time() + 3600,
            ], $privateKey, 'RS256');

            $payload = [
                'title' => $this->title,
                'message' => $this->message,
                'receiver_id' => (string) $user->id,
                'type' => 'admin_broadcast',
            ];

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $jwt,
                'Content-Type' => 'application/json',
            ])->post(
                "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
                [
                    'message' => [
                        'token' => $user->device_token,
                        'notification' => [
                            'title' => $this->title,
                            'body' => $this->message,
                        ],
                        'data' => $payload,
                    ],
                ]
            );

            if (!$response->successful()) {
                Log::warning('Admin notification push failed.', [
                    'user_id' => $user->id,
                    'response' => $response->body(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Admin notification push error.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
