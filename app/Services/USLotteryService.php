<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class USLotteryService
{
    public function latest(string $game): array
    {
        $response = Http::timeout(15)->acceptJson()->withHeaders([
                'x-api-key' => config('services.us_lottery.api_key'),
            ])
            ->get(
                config('services.us_lottery.base_url') . '/lotteries/latest',
                ['game' => $game]
            );

        $response->throw();

        return $response->json();
    }
}