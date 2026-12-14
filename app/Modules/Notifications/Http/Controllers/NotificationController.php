<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\NotificationMute;
use App\Modules\Notifications\Support\NotificationTypes;
use App\Modules\Tickets\Support\ItTeam;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Kotak masuk notifikasi milik pengguna sendiri, dibatasi perusahaan aktif.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ItTeam $it) {}

    public function index(Request $request): View
    {
        $groups = collect(NotificationTypes::ALL)->groupBy('group', preserveKeys: true)->map(fn ($types) => $types->keys()->all());
        $valid = $request->validate(['tab' => ['nullable', 'in:all,unread'], 'cat' => ['nullable', 'in:'.$groups->keys()->implode(',')]]);
        $tab = $valid['tab'] ?? 'all';
        $cat = $valid['cat'] ?? null;
        $query = $this->query($request)
            ->when($tab === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($cat, fn ($q, $c) => $q->whereIn('data->type', $groups[$c]));

        return view('notifications.index', [
            'cat' => $cat,
            'categories' => $groups->keys()->all(),
            'notifications' => $query->latest()->paginate(25)->withQueryString(),
            'tab' => $tab,
            'unread' => $this->query($request)->whereNull('read_at')->count(),
        ]);
    }

    /** Untuk ikon lonceng: jumlah belum dibaca dan beberapa terbaru. */
    public function summary(Request $request): JsonResponse
    {
        $latest = $this->query($request)->latest()->limit(6)->get()->map(fn (DatabaseNotification $n) => [
            'id' => $n->id,
            'title' => $n->data['title'] ?? '',
            'body' => $n->data['body'] ?? null,
            'read' => $n->read_at !== null,
            'time' => $n->created_at->diffForHumans(),
        ]);

        return response()->json([
            'unread' => $this->query($request)->whereNull('read_at')->count(),
            'latest' => $latest,
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Tandai dibaca lalu buka tujuannya. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $this->query($request)->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return redirect($url && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : route('notifications.index'));
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $this->query($request)->whereKey($id)->firstOrFail()->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->query($request)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai dibaca.');
    }

    /**
     * @return Builder<DatabaseNotification>
     */
    private function query(Request $request)
    {
        $user = $request->user();

        // Tim IT melayani seluruh grup: notifikasi tiket tetap terlihat walau perusahaan aktifnya lain.
        $ticketTypes = array_values(array_filter(array_keys(NotificationTypes::ALL), fn (string $t) => str_starts_with($t, 'ticket_')));

        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->where(fn ($q) => $q->where('data->company_id', $this->context->id())
                ->when($this->it->isMember($user), fn ($w) => $w->orWhereIn('data->type', $ticketTypes)));
    }

    public function settings(Request $request): View
    {
        abort_unless($request->user()->can('notifications.view'), 403);

        $muted = NotificationMute::query()->where('user_id', $request->user()->getKey())->pluck('type')->flip();

        return view('notifications.settings', [
            'groups' => collect(NotificationTypes::ALL)->map(fn ($t, $key) => $t + ['key' => $key, 'enabled' => ! $muted->has($key) || ! NotificationTypes::mutable($key)])->groupBy('group'),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('notifications.view'), 403);

        $data = $request->validate(['enabled' => ['nullable', 'array'], 'enabled.*' => ['string']]);
        $enabled = collect($data['enabled'] ?? []);
        $userId = $request->user()->getKey();

        DB::transaction(function () use ($enabled, $userId): void {
            NotificationMute::query()->where('user_id', $userId)->delete();

            foreach (array_keys(NotificationTypes::ALL) as $type) {
                if (NotificationTypes::mutable($type) && ! $enabled->contains($type)) {
                    NotificationMute::query()->create(['user_id' => $userId, 'type' => $type]);
                }
            }
        });

        return redirect()->route('notifications.settings')->with('status', 'Aturan notifikasi disimpan.');
    }
}
