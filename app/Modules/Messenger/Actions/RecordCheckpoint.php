<?php

namespace App\Modules\Messenger\Actions;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerEvent;
use App\Modules\Messenger\Models\MessengerStop;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerRuleException;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Support\PhotoProcessor;
use App\Modules\Visits\Support\VisitRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Checkpoint messenger: tiba, selesai, gagal, dan kembali ke kantor. Lokasi wajib; foto tidak.
 * Aman dikirim ulang (uuid dari perangkat) dan boleh dikirim terlambat setelah offline (occurred_at dari perangkat).
 */
final class RecordCheckpoint
{
    public const TYPES = ['arrive', 'finish', 'fail', 'return'];

    /** Waktu perangkat lebih lama dari ini dianggap tak masuk akal, dan dipakai waktu server. */
    private const MAX_OFFLINE_HOURS = 72;

    public function __construct(private readonly PhotoProcessor $photos, private readonly Notifier $notifier) {}

    /**
     * @param  array{type: string, uuid: string, stop_id?: mixed, occurred_at?: mixed, lat?: mixed, lng?: mixed, accuracy_m?: mixed, receiver_name?: ?string, reason?: ?string, note?: ?string, reschedule_at?: mixed, signature?: ?string}  $data
     * @return array{duplicate: bool, task: MessengerTask}
     *
     * @throws MessengerRuleException
     */
    public function handle(MessengerTask $task, User $user, array $data, ?UploadedFile $photo = null): array
    {
        if ((int) $task->assignee_id !== (int) $user->getKey()) {
            throw new MessengerRuleException('Tugas ini bukan milik Anda.');
        }

        if (! in_array($data['type'], self::TYPES, true)) {
            throw new MessengerRuleException('Jenis checkpoint tidak dikenal.');
        }

        if (! is_numeric($data['lat'] ?? null) || ! is_numeric($data['lng'] ?? null) || abs((float) $data['lat']) > 90 || abs((float) $data['lng']) > 180) {
            throw new MessengerRuleException('Aktifkan lokasi (GPS) dulu. Checkpoint butuh lokasi Anda.', 'lat');
        }

        $uuid = (string) $data['uuid'];

        if (MessengerEvent::query()->where('uuid', $uuid)->exists()) {
            return ['duplicate' => true, 'task' => $task->fresh(['stops'])];
        }

        $now = CarbonImmutable::now();
        $at = $this->occurredAt($data['occurred_at'] ?? null, $now);

        $result = DB::transaction(function () use ($task, $user, $data, $photo, $uuid, $now, $at): MessengerTask {
            $fresh = MessengerTask::query()->with('stops')->lockForUpdate()->findOrFail($task->getKey());

            if (! in_array($fresh->status, ['assigned', 'in_progress'], true)) {
                throw new MessengerRuleException($fresh->status === 'cancelled' ? 'Tugas ini dibatalkan.' : 'Tugas ini sudah selesai.');
            }

            $stop = null;

            if ($data['type'] !== 'return') {
                $stop = $fresh->stops->firstWhere('id', (int) ($data['stop_id'] ?? 0));

                if ($stop === null) {
                    throw new MessengerRuleException('Tujuan tidak ditemukan pada tugas ini.', 'stop_id');
                }
            }

            $geo = ['lat' => round((float) $data['lat'], 7), 'lng' => round((float) $data['lng'], 7), 'accuracy' => isset($data['accuracy_m']) && is_numeric($data['accuracy_m']) ? (int) round((float) $data['accuracy_m']) : null];

            match ($data['type']) {
                'arrive' => $this->arrive($fresh, $stop, $at, $geo),
                'finish' => $this->finish($fresh, $stop, $at, $geo, $data, $photo),
                'fail' => $this->fail($fresh, $user, $stop, $at, $geo, $data),
                'return' => $this->back($fresh, $at, $geo),
            };

            MessengerEvent::query()->create([
                'task_id' => $fresh->getKey(), 'stop_id' => $stop?->getKey(), 'user_id' => $user->getKey(), 'uuid' => $uuid, 'type' => $data['type'],
                'occurred_at' => $at, 'synced_at' => $now, 'offline' => $at->diffInSeconds($now, true) > 120,
                'lat' => $geo['lat'], 'lng' => $geo['lng'], 'accuracy_m' => $geo['accuracy'],
            ]);

            return $fresh->load('stops');
        });

        $this->notify($result, $user, $data['type'], $result->stops->firstWhere('id', (int) ($data['stop_id'] ?? 0)));

        return ['duplicate' => false, 'task' => $result];
    }

    private function occurredAt(mixed $raw, CarbonImmutable $now): CarbonImmutable
    {
        if (! filled($raw)) {
            return $now;
        }

        try {
            $at = CarbonImmutable::parse($raw);
        } catch (\Throwable) {
            return $now;
        }

        // Perangkat mengirim ISO UTC ("...Z"); simpan dalam zona waktu aplikasi seperti waktu server.
        return $at->gt($now->addMinutes(5)) || $at->lt($now->subHours(self::MAX_OFFLINE_HOURS)) ? $now : $at->setTimezone(config('app.timezone'));
    }

    /** @param array{lat: float, lng: float, accuracy: ?int} $geo */
    private function arrive(MessengerTask $task, MessengerStop $stop, CarbonImmutable $at, array $geo): void
    {
        if ($stop->status !== 'pending') {
            throw new MessengerRuleException('Tujuan ini sudah ditandai tiba atau selesai.');
        }

        $stop->forceFill(['status' => 'arrived', 'arrived_at' => $at, 'arrived_lat' => $geo['lat'], 'arrived_lng' => $geo['lng'], 'arrived_accuracy_m' => $geo['accuracy']])->save();
        $task->forceFill(['status' => 'in_progress', 'started_at' => $task->started_at ?? $at])->save();
    }

    /** @param array{lat: float, lng: float, accuracy: ?int} $geo */
    private function finish(MessengerTask $task, MessengerStop $stop, CarbonImmutable $at, array $geo, array $data, ?UploadedFile $photo): void
    {
        if ($stop->status !== 'arrived') {
            throw new MessengerRuleException($stop->status === 'pending' ? 'Tandai Tiba dulu sebelum menyelesaikan tujuan ini.' : 'Tujuan ini sudah ditutup.');
        }

        $rules = $task->proofRules();
        $receiver = trim((string) ($data['receiver_name'] ?? ''));
        $signature = $this->storeSignature($task, $data['signature'] ?? null);

        if ($rules['receiver'] && $receiver === '') {
            throw new MessengerRuleException('Isi nama penerima.', 'receiver_name');
        }

        if ($rules['signature'] && $signature === null) {
            throw new MessengerRuleException('Tanda tangan penerima diperlukan untuk tugas ini.', 'signature');
        }

        $photoPath = $photo ? $this->storePhoto($task, $stop, $photo, $geo, $at) : null;

        $stop->forceFill([
            'status' => 'done', 'finished_at' => $at, 'finished_lat' => $geo['lat'], 'finished_lng' => $geo['lng'], 'finished_accuracy_m' => $geo['accuracy'],
            'receiver_name' => $receiver !== '' ? mb_substr($receiver, 0, 120) : null, 'photo_path' => $photoPath, 'signature_path' => $signature,
            'note' => filled($data['note'] ?? null) ? mb_substr((string) $data['note'], 0, 500) : $stop->note,
            'proof_incomplete' => $rules['photo'] && $photoPath === null,
        ])->save();
    }

    /** @param array{lat: float, lng: float, accuracy: ?int} $geo */
    private function fail(MessengerTask $task, User $user, MessengerStop $stop, CarbonImmutable $at, array $geo, array $data): void
    {
        if (! in_array($stop->status, ['pending', 'arrived'], true)) {
            throw new MessengerRuleException('Tujuan ini sudah ditutup.');
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw new MessengerRuleException('Tulis alasan gagal (mis. penerima tidak ada, kantor tutup).', 'reason');
        }

        $stop->forceFill([
            'status' => 'failed', 'arrived_at' => $stop->arrived_at ?? $at, 'arrived_lat' => $stop->arrived_lat ?? $geo['lat'], 'arrived_lng' => $stop->arrived_lng ?? $geo['lng'],
            'finished_at' => $at, 'finished_lat' => $geo['lat'], 'finished_lng' => $geo['lng'], 'finished_accuracy_m' => $geo['accuracy'],
            'fail_reason' => mb_substr($reason, 0, 255), 'note' => filled($data['note'] ?? null) ? mb_substr((string) $data['note'], 0, 500) : $stop->note,
        ])->save();
        $task->forceFill(['status' => 'in_progress', 'started_at' => $task->started_at ?? $at])->save();

        if (filled($data['reschedule_at'] ?? null)) {
            $this->reschedule($task, $user, $stop, CarbonImmutable::parse($data['reschedule_at']));
        }
    }

    /** Jadwalkan ulang: tujuan yang gagal disalin ke tugas baru untuk messenger yang sama. */
    private function reschedule(MessengerTask $task, User $user, MessengerStop $stop, CarbonImmutable $when): void
    {
        $child = new MessengerTask(['branch_id' => $task->branch_id, 'requested_by' => $task->requested_by, 'title' => $task->title.' (jadwal ulang)', 'kind' => $task->kind, 'priority' => $task->priority, 'notes' => $task->notes, 'proof' => $task->proof, 'due_at' => $when]);
        $child->requested_by = $task->requested_by;
        $child->forceFill(['parent_id' => $task->getKey(), 'assignee_id' => $task->assignee_id, 'assigned_by' => $task->assigned_by, 'assigned_at' => now(), 'status' => 'assigned', 'number' => $task->number.'-R'.(MessengerTask::query()->where('parent_id', $task->getKey())->count() + 1)])->save();

        (new MessengerStop(['customer_id' => $stop->customer_id, 'seq' => 1, 'name' => $stop->name, 'address' => $stop->address, 'pic_name' => $stop->pic_name, 'pic_phone' => $stop->pic_phone, 'items' => $stop->items, 'note' => 'Jadwal ulang: '.$stop->fail_reason]))->forceFill(['task_id' => $child->getKey()])->save();

        $this->notifier->send($user, 'messenger_assigned', 'Tugas dijadwalkan ulang', $child->number.' · '.$stop->name.' · '.$when->translatedFormat('j M H.i'), '/messenger/my');
        $this->notifier->send($task->requester()->first(), 'messenger_progress', 'Pengantaran dijadwalkan ulang', $stop->name.' → '.$when->translatedFormat('j M H.i').' ('.$stop->fail_reason.')', '/messenger/'.$child->getKey());
    }

    /** @param array{lat: float, lng: float, accuracy: ?int} $geo */
    private function back(MessengerTask $task, CarbonImmutable $at, array $geo): void
    {
        if (! $task->readyToReturn()) {
            throw new MessengerRuleException('Selesaikan atau tandai gagal semua tujuan dulu, baru kembali ke kantor.');
        }

        $task->forceFill(['returned_at' => $at, 'return_lat' => $geo['lat'], 'return_lng' => $geo['lng'], 'return_accuracy_m' => $geo['accuracy'], 'status' => 'completed', 'completed_at' => $at])->save();
    }

    /** @param array{lat: float, lng: float, accuracy: ?int} $geo */
    private function storePhoto(MessengerTask $task, MessengerStop $stop, UploadedFile $photo, array $geo, CarbonImmutable $at): string
    {
        try {
            $processed = $this->photos->process($photo, sprintf('%s · %s · %.5f,%.5f', $task->number, $at->setTimezone(config('app.timezone'))->format('d/m/Y H:i'), $geo['lat'], $geo['lng']));
        } catch (VisitRuleException $e) {
            throw new MessengerRuleException($e->getMessage(), 'photo');
        }

        $path = sprintf('messenger/%d/%d/stop-%d-%s.jpg', $task->company_id, $task->getKey(), $stop->getKey(), Str::uuid());
        Storage::disk('local')->put($path, $processed['jpeg']);

        return $path;
    }

    private function storeSignature(MessengerTask $task, ?string $dataUrl): ?string
    {
        if (! filled($dataUrl) || ! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            return null;
        }

        $binary = base64_decode($m[1], true);

        if ($binary === false || strlen($binary) > 400_000 || @getimagesizefromstring($binary) === false) {
            throw new MessengerRuleException('Tanda tangan tidak valid.', 'signature');
        }

        $path = sprintf('messenger/%d/%d/sign-%s.png', $task->company_id, $task->getKey(), Str::uuid());
        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    private function notify(MessengerTask $task, User $user, string $type, ?MessengerStop $stop): void
    {
        $text = match ($type) {
            'finish' => ['Dokumen diterima', $stop?->name.' · penerima '.($stop?->receiver_name ?: '—')],
            'fail' => ['Pengantaran gagal', $stop?->name.' · '.$stop?->fail_reason],
            'return' => ['Messenger sudah kembali ke kantor', $task->number.' · '.$task->title],
            default => null,
        };

        if ($text !== null) {
            $this->notifier->send($task->requester()->first(), 'messenger_progress', $text[0], $text[1], '/messenger/'.$task->getKey(), $user->getKey());
        }
    }
}
