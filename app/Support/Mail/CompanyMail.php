<?php

namespace App\Support\Mail;

use App\Modules\Organization\Models\Company;
use App\Modules\Store\Support\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Email;

/**
 * An email from one of the companies, in the shops' layout (resources/views/mail/store): logo, coloured heading, table, footer.
 */
abstract class CompanyMail extends Mailable
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 120;

    /** Heading colour and logo per shop. */
    private const LOOKS = [
        Shop::FOOD => ['colour' => '#3d7b1b', 'logo' => 'ana-food.png', 'width' => 126],
        Shop::FURNITURE => ['colour' => '#8a5530', 'logo' => 'ana-furniture.png', 'width' => 142],
        Shop::GROCERY => ['colour' => '#1a50b0', 'logo' => 'ana-shop.png', 'width' => 118],
    ];

    abstract protected function company(): Company;

    abstract protected function subjectLine(): string;

    abstract protected function heading(): string;

    abstract protected function template(): string;

    /** @return array<string, mixed> */
    abstract protected function data(): array;

    public function envelope(): Envelope
    {
        $company = $this->company();

        return new Envelope(
            from: new Address(config('mail.from.address'), $company->name),
            replyTo: $company->email ? [new Address($company->email, $company->name)] : [],
            subject: $this->subjectLine(),
            // A plain text version for apps that don't show HTML, and for spam filters.
            using: [fn (Email $message) => $message->text(self::plain((string) $message->getHtmlBody()))],
        );
    }

    public function content(): Content
    {
        $company = $this->company();
        $shop = Shop::forCompany($company->code);

        return new Content(view: 'mail.store.'.$this->template(), with: $this->data() + [
            'company' => $company, 'shop' => $shop, 'heading' => $this->heading(), 'look' => self::LOOKS[$shop] ?? ['colour' => '#334155', 'logo' => null, 'width' => 0],
            'shopUrl' => $shop ? Shop::route('app', [], $shop) : null, 'unsubscribeUrl' => null,
        ]);
    }

    private static function plain(string $html): string
    {
        $text = preg_replace(['/<(head|style)\b.*?<\/\1>/is', '/<a\b[^>]*href="([^"]+)"[^>]*>(?!\s*<img)(.*?)<\/a>/is', '/<br\s*\/?>|<\/(p|h1|h2|tr|table)>/i', '/<\/t[dh]>/i'], ['', '$2 ($1)', "\n", '  '], str_replace("\n", ' ', $html));

        return trim(preg_replace(['/[ \t]+/', '/ *\n */', '/\n{3,}/'], [' ', "\n", "\n\n"], html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    protected function shopLink(string $hash = ''): ?string
    {
        $shop = Shop::forCompany($this->company()->code);

        return $shop ? Shop::route('app', [], $shop).($hash ? "#{$hash}" : '') : null;
    }
}
