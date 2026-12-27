<?php

namespace App\Modules\Store\Mail;

use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Organization\Models\Company;
use App\Support\Mail\CompanyMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

class NewProductsMail extends CompanyMail implements ShouldQueue
{
    /**
     * @param  list<array{name: string, category: string, image: ?string, price: ?string, url: string}>  $products
     * @param  int  $more  new products left out of the list
     */
    public function __construct(private readonly CustomerAccount $account, private readonly array $products, private readonly int $more = 0)
    {
        $this->afterCommit();
    }

    protected function company(): Company
    {
        return $this->account->loadMissing('company')->company;
    }

    protected function subjectLine(): string
    {
        $first = $this->products[0]['name'];
        $others = count($this->products) + $this->more - 1;

        return "New at {$this->company()->name}: {$first}".($others > 0 ? " and {$others} more" : '');
    }

    protected function heading(): string
    {
        return 'New in our store';
    }

    protected function template(): string
    {
        return 'products';
    }

    protected function data(): array
    {
        return ['name' => $this->account->name, 'products' => $this->products, 'more' => $this->more, 'unsubscribeUrl' => self::unsubscribeUrl($this->account)];
    }

    /** Mail apps show their own unsubscribe button with these (RFC 8058). */
    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.self::unsubscribeUrl($this->account).'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    /** Works without signing in. The signature covers the path only, so it holds behind a tunnel or proxy too. */
    public static function unsubscribeUrl(CustomerAccount $account): string
    {
        return url(URL::signedRoute('emails.unsubscribe', ['account' => $account->id ?? 0], absolute: false));
    }
}
