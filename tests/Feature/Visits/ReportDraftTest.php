<?php

namespace Tests\Feature\Visits;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class ReportDraftTest extends VisitTestCase
{
    private $customer;

    private const NOTES = 'Ketemu Pak Hendra manajer logistik, minta tarif FCL 40ft ke Surabaya dan penawaran resmi. Masih terikat kontrak forwarder lain sampai Desember.';

    private function aiReply(array $payload): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]];
    }

    private function started(): array
    {
        $sales = $this->sales();
        $this->customer = $this->customerFor($sales);
        $visit = $this->visitFor($sales, $this->customer);
        $this->checkIn($sales, $visit)->assertOk();

        return [$sales, $visit];
    }

    public function test_draft_is_sanitised_and_only_notes_and_purpose_are_sent_to_gemini(): void
    {
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->aiReply([
            'outcome' => 'need_follow_up', 'services' => ['ocean_fcl', 'bukan_layanan'], 'summary' => 'Bertemu manajer logistik <b>Hendra</b>.',
            'obstacles' => 'Terikat kontrak sampai Desember.', 'wants_quotation' => true, 'needs_special_rate' => 'false',
        ]))]);
        [$sales, $visit] = $this->started();

        $this->actingAs($sales)->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])
            ->assertOk()
            ->assertJsonPath('draft.outcome', 'need_follow_up')
            ->assertJsonPath('draft.services', ['ocean_fcl'])
            ->assertJsonPath('draft.summary', 'Bertemu manajer logistik Hendra.')
            ->assertJsonPath('draft.wants_quotation', true)
            ->assertJsonPath('draft.needs_special_rate', false);

        Http::assertSent(function ($request) {
            $body = json_encode($request->data());

            return $request->hasHeader('x-goog-api-key', 'test-key')
                && str_contains($request->url(), 'models/gemini-test:generateContent')
                && str_contains($body, 'Pak Hendra')
                && ! str_contains($body, $this->customer->name)
                && $request['generationConfig']['responseMimeType'] === 'application/json';
        });
    }

    public function test_invalid_outcome_and_fenced_json_are_handled(): void
    {
        config(['services.gemini.key' => 'k']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n{\"outcome\":\"ngawur\",\"services\":[],\"summary\":\"Ringkas.\"}\n```"]]]]]])]);
        [$sales, $visit] = $this->started();

        $this->actingAs($sales)->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])
            ->assertOk()->assertJsonPath('draft.outcome', null)->assertJsonPath('draft.summary', 'Ringkas.');
    }

    public function test_disabled_without_key_and_failures_do_not_break_the_form(): void
    {
        [$sales, $visit] = $this->started();
        $this->actingAs($sales);

        config(['services.gemini.key' => null]);
        $this->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertStatus(503);
        $this->get(route('visits.check-out', $visit))->assertOk()->assertDontSee('Susun laporan dengan AI');

        config(['services.gemini.key' => 'k']);
        $this->get(route('visits.check-out', $visit))->assertOk()->assertSee('Susun laporan dengan AI');

        Http::fake(['*' => Http::response('', 500)]);
        $this->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertStatus(502)->assertJsonPath('message', 'Layanan AI sedang tidak tersedia. Isi laporan secara manual.');

        Http::fake(['*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']])]);
        $this->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertStatus(502);
    }

    public function test_validation_ownership_and_daily_quota(): void
    {
        config(['services.gemini.key' => 'k', 'services.gemini.daily_limit' => 2]);
        Http::fake(['*' => Http::response($this->aiReply(['outcome' => 'interested', 'services' => [], 'summary' => 'Ok.']))]);
        [$sales, $visit] = $this->started();

        $this->actingAs($sales)->postJson(route('visits.report-draft', $visit), ['notes' => 'pendek'])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->actingAs($this->sales())->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertForbidden();

        RateLimiter::clear('ai-visit-draft:'.$sales->id);
        $this->actingAs($sales);
        $this->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertOk();
        $this->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertOk();
        $this->postJson(route('visits.report-draft', $visit), ['notes' => self::NOTES])->assertStatus(429);
        Http::assertSentCount(2);
    }
}
