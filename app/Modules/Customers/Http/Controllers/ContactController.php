<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Http\Requests\ContactRequest;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ContactController extends Controller
{
    public function store(ContactRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $contact = new Contact($request->safe()->only(['name', 'job_title', 'phone_e164', 'whatsapp_e164', 'email', 'is_primary']));
        $contact->customer_id = $customer->getKey();
        $contact->consent_source = 'manual';
        $contact->save();

        return redirect()->to(route('customers.show', $customer).'#pic')->with('status', 'PIC ditambahkan.');
    }

    public function update(ContactRequest $request, Customer $customer, Contact $contact): RedirectResponse
    {
        Gate::authorize('update', $customer);
        abort_unless($contact->customer_id === $customer->getKey(), 404);

        $contact->fill($request->safe()->only(['name', 'job_title', 'phone_e164', 'whatsapp_e164', 'email', 'is_primary']));
        $contact->active = $request->boolean('active', true);
        $contact->save();

        return redirect()->to(route('customers.show', $customer).'#pic')->with('status', 'PIC diperbarui.');
    }

    public function destroy(Customer $customer, Contact $contact): RedirectResponse
    {
        Gate::authorize('update', $customer);
        abort_unless($contact->customer_id === $customer->getKey(), 404);

        DB::transaction(function () use ($customer, $contact): void {
            $wasPrimary = $contact->is_primary;
            $contact->delete();

            if ($wasPrimary) {
                Contact::query()->where('customer_id', $customer->getKey())->orderBy('id')->first()
                    ?->forceFill(['is_primary' => true])->save();
            }
        });

        return redirect()->to(route('customers.show', $customer).'#pic')->with('status', 'PIC dihapus.');
    }
}
