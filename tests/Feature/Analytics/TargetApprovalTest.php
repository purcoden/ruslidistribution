<?php

namespace Tests\Feature\Analytics;

use App\Modules\Analytics\Models\Target;
use App\Modules\Analytics\Models\TargetPeriod;
use App\Support\Enums\Role;
use Spatie\Permission\PermissionRegistrar;

class TargetApprovalTest extends AnalyticsTestCase
{
    private const MONTH = '2026-12';

    private function fill(array $sales, int $v = 10): void
    {
        $this->inCompany('BGT', function () use ($sales, $v): void {
            foreach ($sales as $s) {
                foreach (['revenue', 'new_customers', 'visits', 'quotations'] as $metric) {
                    Target::query()->updateOrCreate(['user_id' => $s->id, 'month' => self::MONTH.'-01', 'metric' => $metric], ['value' => $v]);
                }
            }
        });
    }

    private function periodStatus(): string
    {
        return $this->inCompany('BGT', fn () => TargetPeriod::forMonth(self::MONTH.'-01')->status);
    }

    private function submit()
    {
        return $this->post(route('targets.submit'), ['month' => self::MONTH]);
    }

    public function test_submit_needs_complete_targets_for_every_sales(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->fill([$a]);
        $manager = $this->manager();

        $this->actingAs($manager);
        $this->submit()->assertSessionHasErrors('month');
        $this->assertSame('draft', $this->periodStatus());

        $this->fill([$b]);
        $this->submit()->assertSessionHas('status', 'Target diajukan untuk persetujuan.');
        $this->assertSame('submitted', $this->periodStatus());
        $this->submit()->assertSessionHasErrors('month');
    }

    public function test_approvers_are_notified_and_can_approve_or_return_with_a_reason(): void
    {
        $sales = $this->sales();
        $this->fill([$sales]);
        $submitter = $this->supervisorWithUpdate();
        $approver = $this->manager();

        $this->actingAs($submitter);
        $this->submit()->assertSessionHas('status');
        $this->assertSame(1, $approver->notifications()->get()->where('data.type', 'target_approval')->count());

        $this->actingAs($approver)->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'return'])->assertSessionHasErrors('note');
        $this->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'return', 'note' => 'Terlalu tinggi'])->assertSessionHas('status', 'Target dikembalikan ke pengaju.');
        $this->assertSame('returned', $this->periodStatus());
        $this->assertSame(1, $submitter->notifications()->get()->where('data.type', 'target_decision')->count());

        $this->actingAs($submitter);
        $this->submit()->assertSessionHas('status');
        $this->actingAs($approver)->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'approve'])->assertSessionHas('status', 'Target disetujui dan dikunci.');
        $this->assertSame('approved', $this->periodStatus());

        $this->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'approve'])->assertSessionHasErrors('month');
    }

    private function supervisorWithUpdate()
    {
        return $this->manager('JKT');
    }

    public function test_only_approvers_can_decide_and_sales_cannot_submit(): void
    {
        $sales = $this->sales();
        $this->fill([$sales]);

        $this->actingAs($sales)->post(route('targets.submit'), ['month' => self::MONTH])->assertForbidden();
        $this->actingAs($this->supervisor())->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'approve'])->assertForbidden();
        $this->actingAs($sales)->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->manager())->post(route('targets.decide'), ['month' => self::MONTH, 'decision' => 'approve'])->assertSessionHasErrors('month');   // belum diajukan
    }

    public function test_submitted_and_approved_targets_are_locked_for_non_approvers_but_not_for_managers(): void
    {
        $sales = $this->sales();
        $this->fill([$sales]);
        $branchManager = $this->manager('JKT');
        $this->inCompany('BGT', fn () => TargetPeriod::query()->create(['month' => self::MONTH.'-01', 'status' => 'submitted']));
        $payload = ['month' => self::MONTH, 'targets' => [$sales->id => ['visits' => '99']]];

        // Manager cabang punya izin approve: tetap boleh mengubah.
        $this->actingAs($branchManager)->put(route('targets.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(99, $this->inCompany('BGT', fn () => Target::query()->where('user_id', $sales->id)->where('metric', 'visits')->value('value')));

        // Pengguna dengan izin ubah tetapi tanpa approve terkunci.
        $editor = $this->userWith(['BGT' => [Role::Manager, 'JKT']]);
        // Cabut izin approve dari role Manager: sekarang ia hanya bisa mengubah, tidak menyetujui.
        $this->inCompany('BGT', fn () => \Spatie\Permission\Models\Role::query()->where('name', 'manager')->where('company_id', $this->company('BGT')->id)->first()->revokePermissionTo('targets.approve'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $editor = $editor->fresh();
        foreach (['put' => route('targets.update'), 'post' => route('targets.copy')] as $method => $url) {
            $this->actingAs($editor)->{$method}($url, $payload)->assertSessionHasErrors('month');
        }
        $this->post(route('targets.distribute'), ['month' => self::MONTH, 'metric' => 'visits', 'total' => '10', 'mode' => 'even'])->assertSessionHasErrors('month');
        $this->assertSame(99, $this->inCompany('BGT', fn () => Target::query()->where('user_id', $sales->id)->where('metric', 'visits')->value('value')));
    }

    public function test_sales_only_see_targets_after_approval(): void
    {
        $sales = $this->sales();
        $this->fill([$sales], 777);

        $page = $this->actingAs($sales)->get(route('targets.index', ['month' => self::MONTH]))->assertOk();
        $page->assertSee('belum disetujui', false)->assertViewHas('targets', []);

        $this->inCompany('BGT', fn () => TargetPeriod::query()->create(['month' => self::MONTH.'-01', 'status' => 'approved']));
        $this->get(route('targets.index', ['month' => self::MONTH]))->assertOk()->assertViewHas('targets', fn ($t) => ($t[$sales->id]['visits'] ?? null) === 777)->assertSee('Disetujui');
    }

    public function test_page_shows_status_checklist_and_decision_form(): void
    {
        $sales = $this->sales();
        $this->fill([$sales]);
        $manager = $this->manager();

        $this->actingAs($manager)->get(route('targets.index', ['month' => self::MONTH]))->assertOk()
            ->assertSee('Ajukan untuk persetujuan')->assertSee('Kelengkapan')->assertSee('1 dari 1 sales terisi');

        $this->post(route('targets.submit'), ['month' => self::MONTH]);
        $this->get(route('targets.index', ['month' => self::MONTH]))->assertSee('Menunggu persetujuan')->assertSee('Kembalikan')->assertDontSee('Ajukan untuk persetujuan');
    }

    public function test_existing_targets_are_backfilled_as_approved_by_the_migration(): void
    {
        $sales = $this->sales();
        $this->fill([$sales]);
        $this->assertSame(0, $this->inCompany('BGT', fn () => TargetPeriod::query()->count()));

        (include database_path('migrations/2026_11_14_002600_backfill_target_periods.php'))->up();

        $this->assertSame('approved', $this->periodStatus());
    }
}
