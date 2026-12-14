<?php

namespace App\Modules\Tickets\Support;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Modules\Tickets\Models\Ticket;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\View;

final class TicketScope
{
    public function __construct(private readonly CompanyContext $context, private readonly ItTeam $it) {}

    /**
     * Melihat seluruh tiket (tim IT, leader IT, HRD/GA) atau hanya tiket yang ia ajukan sendiri.
     * Izin dibaca lintas perusahaan karena tim IT melayani seluruh grup.
     */
    public function isStaff(User $user): bool
    {
        return $this->it->isMember($user) || $this->it->can($user, 'tickets.export');
    }

    /** Tiket di perusahaan aktif saja. @return Builder<Ticket> */
    public function visible(User $user): Builder
    {
        return Ticket::query()->when(! $this->isStaff($user), fn ($q) => $q->where('requester_id', $user->getKey()));
    }

    /**
     * Dashboard lintas perusahaan. Tim IT melihat tiket seluruh grup; selain itu hanya perusahaan tempat
     * pengguna terdaftar, dan di perusahaan tempat ia bukan staf hanya tiket yang ia ajukan sendiri.
     *
     * @return Builder<Ticket>
     */
    public function visibleAcross(User $user): Builder
    {
        $query = Ticket::withoutGlobalScopes();

        if ($this->it->isMember($user)) {
            return $query->whereIn('company_id', Company::query()->where('active', true)->select('id'));
        }

        $own = $this->it->companyIds($user);

        return $this->isStaff($user)
            ? $query->whereIn('company_id', $own)
            : $query->whereIn('company_id', $own)->where('requester_id', $user->getKey());
    }

    /**
     * Pasang konteks perusahaan pemilik tiket (hanya untuk request ini) supaya tiket perusahaan mana pun
     * bisa dibuka tanpa ganti perusahaan. Tim IT boleh masuk ke seluruh grup; pengguna lain hanya ke
     * perusahaan tempat ia terdaftar. Hak atas tiket itu sendiri tetap diperiksa policy sesudahnya.
     */
    public function enter(User $user, int $ticketId): Ticket
    {
        $row = $this->context->unscoped(fn () => Ticket::query()->whereKey($ticketId)->first(['id', 'company_id']));

        abort_if($row === null, 404);
        abort_unless($this->it->isMember($user) || in_array((int) $row->company_id, $this->it->companyIds($user), true), 404);

        $company = Company::query()->findOrFail($row->company_id);
        $this->context->set($company);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        View::share('activeCompany', $company);

        return Ticket::query()->with(['requester:id,name,phone', 'visitBranch', 'events.user:id,name'])->findOrFail($ticketId);
    }
}
