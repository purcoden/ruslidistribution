<?php

namespace Tests\Feature\Visits;

class ActionDialogTest extends VisitTestCase
{
    private const HEADER = ['X-Action-Dialog' => '1'];

    private function pending(): array
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $visit->forceFill(['approval' => 'pending'])->save();

        return [$sales, $visit];
    }

    public function test_successful_action_returns_json_with_message_and_target_and_drops_the_status_flash(): void
    {
        [, $visit] = $this->pending();

        $response = $this->actingAs($this->supervisor())->patch(route('visits.approval', $visit), ['decision' => 'approve'], self::HEADER)
            ->assertOk()->assertJson(['ok' => true, 'message' => 'Jadwal disetujui.', 'errors' => []]);

        $this->assertNotEmpty($response->json('redirect'));
        $response->assertSessionMissing('status');
        $this->assertSame('approved', $this->fresh($visit)->approval->value);
    }

    public function test_failed_action_returns_errors_and_keeps_them_flashed_for_the_target_page(): void
    {
        [, $visit] = $this->pending();

        $response = $this->actingAs($this->supervisor())->patch(route('visits.approval', $visit), ['decision' => 'reject'], self::HEADER)
            ->assertOk()->assertJson(['ok' => false, 'errors' => ['Tulis alasan penolakan.']]);

        $response->assertSessionHasErrors('note');
        $this->assertSame('pending', $this->fresh($visit)->approval->value);
    }

    public function test_requests_without_the_header_still_redirect_normally(): void
    {
        [, $visit] = $this->pending();

        $this->actingAs($this->supervisor())->patch(route('visits.approval', $visit), ['decision' => 'approve'])->assertRedirect()->assertSessionHas('status', 'Jadwal disetujui.');
    }

    public function test_expired_session_is_reported_as_a_failure_pointing_to_login(): void
    {
        [, $visit] = $this->pending();

        $this->patch(route('visits.approval', $visit), ['decision' => 'approve'], self::HEADER)
            ->assertOk()->assertJson(['ok' => false, 'message' => 'Sesi Anda berakhir. Masuk kembali untuk melanjutkan.']);
    }

    public function test_forbidden_and_missing_records_keep_their_http_status_for_the_dialog(): void
    {
        [$sales, $visit] = $this->pending();

        $this->actingAs($this->sales())->patch(route('visits.approval', $visit), ['decision' => 'approve'], self::HEADER)->assertForbidden();
        $this->patch(route('visits.approval', 999999), ['decision' => 'approve'], self::HEADER)->assertNotFound();
        $this->assertNotNull($sales);
    }

    public function test_layout_includes_the_dialog_markup_and_no_native_confirm_remains(): void
    {
        $this->actingAs($this->supervisor())->get(route('visits.index'))->assertOk()
            ->assertSee('data-crm-dialog', false)->assertSee('data-dialog="confirm"', false)->assertDontSee('confirm(', false);
    }
}
