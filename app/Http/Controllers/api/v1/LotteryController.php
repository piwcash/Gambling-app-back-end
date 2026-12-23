<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use App\Services\USLotteryService;
use Illuminate\Http\Request;

class LotteryController extends Controller
{
    public function latest(Request $request, USLotteryService $lottery)
    {
        $validated = $this->validateRequest($request, [
            'game' => 'required|string|max:100',
        ]);

        try {
            return $this->sendResponse([
                'status' => 200,
                'message' => 'Latest lottery result fetched successfully.',
                'data' => $lottery->latest($validated['game']),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return $this->sendResponse([
                'status' => 503,
                'message' => 'Lottery results are temporarily unavailable.',
            ]);
        }
    }
}