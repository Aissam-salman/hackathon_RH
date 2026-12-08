<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** In-app notifications (the bell): polled as JSON by the header, opened through a redirect. */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse|RedirectResponse
    {
        // Opened as a page (typed URL, stale "back" target): never show raw JSON to a person.
        if (! $request->expectsJson()) {
            return redirect()->route('dashboard');
        }

        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->latest()->limit(20)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => (string) ($n->data['title'] ?? 'Notification'),
                'body' => (string) ($n->data['body'] ?? ''),
                'tone' => (string) ($n->data['tone'] ?? 'action'),
                'read' => $n->read_at !== null,
                'at' => $n->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $n = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $n->markAsRead();

        // Only follow links to this application.
        $url = (string) ($n->data['url'] ?? '');

        $root = rtrim(url('/'), '/');

        return $url === $root || str_starts_with($url, $root.'/') ? redirect()->to($url) : redirect()->route('dashboard');
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }
}
