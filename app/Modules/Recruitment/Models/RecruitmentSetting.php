<?php

namespace App\Modules\Recruitment\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class RecruitmentSetting extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    public const DEFAULT_CONSENT = 'Saya menyetujui data pribadi dan CV saya diproses oleh perusahaan untuk keperluan seleksi, disimpan sesuai masa simpan yang ditetapkan, lalu dihapus. Saya dapat meminta penghapusan data kapan saja.';

    public const DEFAULT_REJECT = "Yth. {nama},\n\nTerima kasih telah melamar posisi {posisi} di {perusahaan}. Setelah mempertimbangkan dengan seksama, saat ini kami belum dapat melanjutkan proses Anda.\n\nKami menghargai minat Anda dan berharap dapat bertemu di kesempatan lain.\n\nSalam,\nTim HRD {perusahaan}";

    public const DEFAULT_INVITE = "Yth. {nama},\n\nTerima kasih telah melamar posisi {posisi} di {perusahaan}. Kami mengundang Anda untuk tahap seleksi berikutnya. Tim HRD akan segera menghubungi Anda untuk jadwalnya.\n\nSalam,\nTim HRD {perusahaan}";

    /** Pengaturan perusahaan aktif; dibuat dengan nilai bawaan saat pertama dibutuhkan. */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['retention_months' => 12, 'default_mode' => 'rules']);
    }

    public function consent(): string
    {
        return filled($this->consent_text) ? $this->consent_text : self::DEFAULT_CONSENT;
    }

    public function rejectTemplate(): string
    {
        return filled($this->reject_template) ? $this->reject_template : self::DEFAULT_REJECT;
    }

    public function inviteTemplate(): string
    {
        return filled($this->invite_template) ? $this->invite_template : self::DEFAULT_INVITE;
    }
}
