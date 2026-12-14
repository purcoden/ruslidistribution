<?php

namespace App\Modules\Activity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    private const FEED_SIZE = 8;

    public function index(Request $request): View
    {
        $unreadOnly = $request->query('filter') === 'unread';
        $query = $unreadOnly ? $request->user()->unreadNotifications() : $request->user()->notifications();

        return view('notifications.index', [
            'notifications' => $query->paginate(20)->withQueryString(),
            'unreadOnly' => $unreadOnly,
            'unreadCount' => $request->user()->unreadNotifications()->count(),
            'companies' => Company::query()->pluck('name', 'id'),
        ]);
    }

    /**
     * Bell dropdown data, polled by resources/js/notifications.js.
     */
    public function feed(Request $request): JsonResponse
    {
        $companies = Company::query()->pluck('name', 'id');

        return response()->json([
            'unread' => $request->user()->unreadNotifications()->count(),
            'items' => $request->user()->notifications()->limit(self::FEED_SIZE)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? 'Notification',
                'body' => $n->data['body'] ?? '',
                'kind' => $n->data['kind'] ?? 'user',
                'company' => $companies[$n->data['company_id'] ?? 0] ?? null,
                'time' => $n->created_at->diffForHumans(short: true),
                'read' => $n->read_at !== null,
                'url' => route('notifications.open', $n->id),
            ]),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Mark one notification read and go to what it's about, switching company when it belongs to another one.
     */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $companyId = $notification->data['company_id'] ?? null;

        if ($companyId !== null && $request->user()->companies()->whereKey($companyId)->exists()) {
            $request->session()->put('company_id', (int) $companyId);
        }

        $url = $notification->data['url'] ?? null;

        $sameHost = is_string($url) && parse_url($url, PHP_URL_HOST) === $request->getHost();

        return redirect()->to($sameHost ? $url : route('notifications.index'));
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['unread' => 0])
            : back()->with('status', 'All notifications marked as read.');
    }
}
