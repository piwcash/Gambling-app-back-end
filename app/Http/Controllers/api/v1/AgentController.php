<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AgentController extends Controller
{
    public function addNote(Request $request)
    {
        $user = parent::decryptToken();

        $validated = $this->validateRequest($request, [
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:10000',
            'reminder_at' => 'nullable|date_format:Y-m-d\TH:i:sP',
        ]);

        if (!empty($validated['reminder_at'])) {
            $validated['reminder_at'] = Carbon::parse($validated['reminder_at'])->utc();
        }

        $note = $this->AgentNote::create([
            'user_id' => $user->id,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'reminder_at' => $validated['reminder_at'] ?? null,
        ]);

        return $this->sendResponse([
            'status' => 200,
            'message' => 'Note added successfully.',
            'data' => $note,
        ]);
    }

    public function getNotes(Request $request)
    {
        $user = parent::decryptToken();

        $validated = $this->validateRequest($request, [
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $notes = $this->AgentNote::where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return $this->sendResponse([
            'status' => 200,
            'message' => 'Notes fetched successfully.',
            'data' => $notes,
        ]);
    }

    public function deleteNote(Request $request, int $id)
    {
        $user = parent::decryptToken();

        $note = $this->AgentNote::where('user_id', $user->id)->find($id);

        if (!$note) {
            return $this->sendResponse([
                'status' => 404,
                'message' => 'Note not found.',
            ]);
        }

        $note->delete();

        return $this->sendResponse([
            'status' => 200,
            'message' => 'Note deleted successfully.',
        ]);
    }
}
