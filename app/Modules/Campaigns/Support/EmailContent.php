<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use Illuminate\Support\Facades\URL;

/**
 * Menyusun isi email sebuah campaign: blok (builder) atau Markdown lama, lengkap dengan
 * pembungkus tautan pelacak klik bila dikirim ke penerima sungguhan.
 */
final class EmailContent
{
    public function __construct(private readonly EmailBlocks $blocks, private readonly Personalizer $personalizer) {}

    /**
     * @param  array<string, string>  $values
     */
    public function html(Campaign $campaign, array $values, ?CampaignRecipient $recipient = null): string
    {
        if (filled($campaign->blocks)) {
            return $this->blocks->render($campaign->blocks, $values, $recipient ? fn (string $url) => self::trackedUrl($recipient->token, $url) : null);
        }

        return $this->personalizer->html($this->personalizer->apply((string) $campaign->body, $values));
    }

    public function preheader(Campaign $campaign, array $values): string
    {
        return $this->personalizer->apply((string) $campaign->preheader, $values);
    }

    /**
     * Tautan bertanda tangan: hanya URL yang kami tulis sendiri ke email yang bisa dialihkan (bukan open redirect).
     */
    public static function trackedUrl(string $token, string $url): string
    {
        return URL::signedRoute('track.click', ['token' => $token, 'u' => rtrim(strtr(base64_encode($url), '+/', '-_'), '=')]);
    }

    public static function decodeUrl(string $encoded): ?string
    {
        $url = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $url !== false ? EmailBlocks::safeUrl($url) : null;
    }
}
