<?php

namespace App\Modules\Store\Support;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\Request;

/**
 * Someone who orders in a retail shop without an account. Anyone can type any email address, so a guest is never matched
 * to a customer we already have: only the browser that placed the order gets its guest record back.
 */
final class GuestCustomer
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'guest' => ['required', 'array'],
            // The name is repeated in the emails we send, so it can't carry a link.
            'guest.name' => ['required', 'string', 'max:120', 'not_regex:~https?:|www\.|[<>/]~i'],
            'guest.email' => ['required', 'email', 'max:190'],
            'guest.phone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'guest.name.required' => 'Enter your name.', 'guest.name.not_regex' => 'Enter your name without links or symbols.',
            'guest.email.required' => 'Enter your email address.', 'guest.email.email' => 'Enter a valid email address.',
            'guest.phone.required' => 'Enter your phone number.', 'guest.phone.regex' => 'Enter a valid phone number.',
        ];
    }

    /** @param  array{name: string, email: string, phone: string}  $details */
    public static function profile(Request $request, Company $company, array $details): CustomerProfile
    {
        $contact = ['name' => trim($details['name']), 'contact_name' => trim($details['name']), 'phone' => trim($details['phone'])];

        if ($customer = self::fromSession($request, $company, $details['email'])) {
            $customer->update($contact);
        } else {
            $customer = (new Customer($contact + ['type' => 'individual']))->forceFill(['guest_email' => mb_strtolower($details['email'])]);
            $customer->save();
            $customer->profiles()->create(['company_id' => $company->id, 'code' => CustomerProfile::nextCode($company->id), 'status' => 'active', 'notes' => 'Ordered as a guest on the online shop.']);
        }

        return CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $customer->id)->with('customer')->firstOrFail();
    }

    public static function remember(Request $request, Company $company, Customer $customer): void
    {
        $request->session()->put(self::key($company), $customer->id);
    }

    public static function forget(Request $request, Company $company): void
    {
        $request->session()->forget(self::key($company));
    }

    /** The guest who ordered earlier in this browser with this email, unless they have become a regular customer since. */
    public static function fromSession(Request $request, Company $company, string $email): ?Customer
    {
        $id = $request->session()->get(self::key($company));

        return $id ? Customer::query()->whereKey($id)->where('guest_email', mb_strtolower($email))
            ->whereHas('profiles', fn ($q) => $q->where('company_id', $company->id))->first() : null;
    }

    private static function key(Company $company): string
    {
        return "store_guest.{$company->id}";
    }
}
