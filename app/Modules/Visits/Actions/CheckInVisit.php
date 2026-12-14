<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Models\GpsLog;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\Geo;
use App\Modules\Visits\Support\IntegrityEvaluator;
use App\Modules\Visits\Support\OfflineTime;
use App\Modules\Visits\Support\PhotoProcessor;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\FlagRule;
use App\Support\Enums\VisitReview;
use App\Support\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Check-in di lokasi customer. Server yang menghitung jarak; di luar radius ditolak.
 * Kejanggalan lain (akurasi, jam, foto lama, perpindahan mustahil) tidak memblokir
 * tetapi menandai kunjungan untuk direview supervisor.
 */
final class CheckInVisit
{
    public function __construct(private readonly PhotoProcessor $photos, private readonly IntegrityEvaluator $integrity, private readonly Notifier $notifier) {}

    /**
     * @param  array{lat: float, lng: float, accuracy_m?: ?int, client_time?: mixed, device_id?: ?string, ip?: ?string, user_agent?: ?string}  $gps
     *
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $user, array $gps, ?UploadedFile $photo = null): Visit
    {
        $now = OfflineTime::resolve($gps);
        $visit->loadMissing('customer');
        $customer = $visit->customer;

        if ((int) $visit->user_id !== (int) $user->getKey()) {
            throw new VisitRuleException('Kunjungan ini bukan milik Anda.');
        }

        if (! $visit->canCheckIn()) {
            throw new VisitRuleException($visit->status === VisitStatus::Planned ? 'Jadwal belum disetujui.' : 'Kunjungan ini tidak bisa di-check-in.');
        }

        if (! $visit->scheduled_at->isSameDay($now)) {
            throw new VisitRuleException('Check-in hanya bisa dilakukan pada tanggal jadwal ('.$visit->scheduled_at->translatedFormat('j F Y').').');
        }

        if ($customer->lat === null || $customer->lng === null) {
            throw new VisitRuleException('Lokasi customer belum diketahui. Ajukan koreksi lokasi dulu agar check-in bisa diverifikasi.');
        }

        $busy = Visit::query()->where('user_id', $user->getKey())->where('status', VisitStatus::InProgress)->exists();

        if ($busy) {
            throw new VisitRuleException('Selesaikan dulu kunjungan yang sedang berlangsung (check-out).');
        }

        $distance = (int) round(Geo::distanceM($gps['lat'], $gps['lng'], (float) $customer->lat, (float) $customer->lng));
        $radius = (int) config('crm.visits.radius_m');
        $accuracy = isset($gps['accuracy_m']) ? (int) round($gps['accuracy_m']) : null;

        $base = [
            'visit_id' => $visit->getKey(),
            'user_id' => $user->getKey(),
            'kind' => 'in',
            'lat' => $gps['lat'],
            'lng' => $gps['lng'],
            'accuracy_m' => $accuracy,
            'distance_m' => $distance,
            'device_id' => $gps['device_id'] ?? null,
            'ip' => $gps['ip'] ?? null,
            'user_agent' => isset($gps['user_agent']) ? Str::limit($gps['user_agent'], 250, '') : null,
            'client_time' => filled($gps['client_time'] ?? null) ? CarbonImmutable::parse($gps['client_time']) : null,
            'server_time' => $now,
        ];

        if ($distance > $radius) {
            // Percobaan yang ditolak tetap tercatat sebagai bukti, di luar transaksi lain.
            (new GpsLog($base + ['accepted' => false]))->save();

            throw new VisitRuleException("Anda berada {$distance} m dari lokasi customer (batas {$radius} m). Datangi lokasi lalu coba lagi.");
        }

        // Foto opsional (hanya dari kamera); lokasi yang wajib. Tanpa foto tidak ada yang disimpan atau diperiksa.
        $processed = $photo ? $this->photos->process($photo, $this->watermark($user, $visit, $gps, $accuracy, $now)) : ['jpeg' => null, 'taken_at' => null];
        $path = $photo ? sprintf('visit-photos/%d/%d/in-%s.jpg', $visit->company_id, $visit->getKey(), Str::uuid()) : null;

        $previous = GpsLog::query()
            ->where('user_id', $user->getKey())->where('kind', 'in')->where('accepted', true)
            ->where('visit_id', '!=', $visit->getKey())
            ->where('server_time', '>=', $now->subDay())
            ->latest('server_time')->first();

        $flags = $this->integrity->checkIn([
            'lat' => $gps['lat'], 'lng' => $gps['lng'], 'accuracy_m' => $accuracy,
            'client_time' => $base['client_time'], 'at' => $now, 'photo_taken_at' => $processed['taken_at'],
        ], $previous ? ['lat' => $previous->lat, 'lng' => $previous->lng, 'at' => $previous->server_time] : null);

        if (OfflineTime::wasOffline($gps)) {
            $flags[] = ['rule' => FlagRule::OfflineSync, 'detail' => 'Check-in tercatat '.$now->setTimezone(config('app.timezone'))->format('d/m H:i').' di perangkat dan baru terkirim '.CarbonImmutable::now()->setTimezone(config('app.timezone'))->format('d/m H:i').'.'];
        }

        $path && Storage::disk('local')->put($path, $processed['jpeg']);

        try {
            $result = DB::transaction(function () use ($visit, $base, $path, $now, $flags): Visit {
                (new GpsLog($base + ['accepted' => true, 'photo_path' => $path]))->save();

                foreach ($flags as $flag) {
                    $visit->flags()->create(['rule' => $flag['rule'], 'detail' => $flag['detail']]);
                }

                $visit->forceFill([
                    'status' => VisitStatus::InProgress,
                    'checked_in_at' => $now,
                    'review' => $flags === [] ? $visit->review : VisitReview::Pending,
                ])->save();

                return $visit;
            });

            if ($flags !== []) {
                $this->notifier->send($this->notifier->approvers('visits.approve', $visit->branch_id), 'visit_review', 'Kunjungan perlu direview', $user->name.' · '.$customer->name.' · '.count($flags).' temuan', '/visits/'.$visit->getKey(), $user->getKey());
            }

            return $result;
        } catch (\Throwable $e) {
            $path && Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $gps
     */
    private function watermark(User $user, Visit $visit, array $gps, ?int $accuracy, CarbonImmutable $now): string
    {
        $acc = $accuracy === null ? '' : " +/-{$accuracy}m";

        return implode("\n", [
            Str::ascii($visit->customer->name).' | '.Str::ascii($user->name),
            $now->format('Y-m-d H:i:s T').sprintf(' | %.6f, %.6f', $gps['lat'], $gps['lng']).$acc,
        ]);
    }
}
