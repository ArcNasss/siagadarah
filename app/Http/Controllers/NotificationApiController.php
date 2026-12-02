<?php

namespace App\Http\Controllers;

use App\Models\RequestDonor;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $records = UserNotification::query()
            ->where('user_id', $request->user()->id)
            ->latest('created_at')
            ->limit(min(max($request->integer('per_page', 100), 1), 100))
            ->get();
        $requestIds = $records
            ->map(fn (UserNotification $notification): ?int => $notification->payload['ticketId'] ?? null)
            ->filter()
            ->unique()
            ->all();
        $requestDonors = RequestDonor::query()
            ->where('donor_id', $request->user()->id)
            ->whereIn('request_id', $requestIds)
            ->get()
            ->keyBy('request_id');
        $notifications = $records->map(function (UserNotification $notification) use ($requestDonors): array {
            $payload = $notification->payload ?? [];
            $requestDonor = $requestDonors->get($payload['ticketId'] ?? null);
            $state = match ($requestDonor?->status) {
                'otw' => 'locked',
                'declined' => 'cancelled',
                'opened' => $requestDonor->screening_result === 'passed'
                    ? 'screened_ok'
                    : ($requestDonor->screening_result === 'failed' ? 'screened_failed' : 'opened'),
                default => $requestDonor?->status,
            };

            return [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'payload' => array_merge($payload, ['ticketState' => $state]),
                'isRead' => $notification->read_at !== null,
                'createdAt' => $notification->created_at,
            ];
        });

        return response()->json(['data' => $notifications]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = UserNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        return response()->json(['count' => $count]);
    }

    public function markRead(Request $request, int $notification): JsonResponse
    {
        $record = UserNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($notification)
            ->firstOrFail();
        $record->update(['read_at' => now()]);

        return response()->json(['message' => 'Notifikasi ditandai dibaca.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        UserNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Semua notifikasi ditandai dibaca.']);
    }
}
