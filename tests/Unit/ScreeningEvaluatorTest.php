<?php

namespace Tests\Unit;

use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Support\ScreeningEvaluator;
use Tests\TestCase;

class ScreeningEvaluatorTest extends TestCase
{
    private function job(array $attrs = []): JobPosting
    {
        return new JobPosting($attrs + [
            'screening_mode' => 'rules', 'must_have' => ['customs|bea cukai', 'excel', 'sap'], 'nice_to_have' => ['bahasa inggris'],
            'questions' => [
                ['key' => 'qexp', 'label' => 'Pengalaman', 'type' => 'number', 'required' => true, 'knockout' => ['min' => 2, 'max' => 10]],
                ['key' => 'qsiap', 'label' => 'Siap ditempatkan', 'type' => 'yes_no', 'required' => true, 'knockout' => ['answer' => 'yes']],
                ['key' => 'qkota', 'label' => 'Domisili', 'type' => 'choice', 'required' => true, 'options' => ['Jakarta', 'Bekasi', 'Bogor'], 'knockout' => ['accept' => ['Jakarta', 'Bekasi']]],
                ['key' => 'qcatatan', 'label' => 'Catatan', 'type' => 'text', 'required' => false, 'knockout' => null],
            ],
        ]);
    }

    private function eval(JobPosting $job, array $answers, ?string $cv, bool $imported = false): array
    {
        return (new ScreeningEvaluator)->evaluate($job, $answers, $cv, $imported);
    }

    public function test_knockout_reports_each_failed_rule_with_a_reason(): void
    {
        $r = $this->eval($this->job(), ['qexp' => '1', 'qsiap' => 'no', 'qkota' => 'Bogor'], 'customs excel sap bahasa inggris');

        $this->assertTrue($r['knockout_failed']);
        $this->assertCount(3, $r['reasons']);
        $this->assertStringContainsString('syarat 2 sampai 10', $r['reasons'][0]);
        $this->assertStringContainsString('dibutuhkan Ya', $r['reasons'][1]);
        $this->assertStringContainsString('diterima: Jakarta, Bekasi', $r['reasons'][2]);
    }

    public function test_passing_answers_and_full_keyword_match_scores_100(): void
    {
        $r = $this->eval($this->job(), ['qexp' => '3', 'qsiap' => 'yes', 'qkota' => 'Jakarta'], "Pengalaman Bea Cukai, mahir Excel dan SAP.\nBahasa Inggris aktif.");

        $this->assertFalse($r['knockout_failed']);
        $this->assertSame(100, $r['score']);
        $this->assertSame(['customs|bea cukai', 'excel', 'sap'], $r['breakdown']['must']['matched']);
    }

    public function test_partial_match_uses_weights_60_25_15(): void
    {
        // syarat wajib 1/3 (60 x 0,333 = 20), nilai tambah 0/1 (0), jawaban 3/3 (15): 35 dari 100
        $r = $this->eval($this->job(), ['qexp' => '3', 'qsiap' => 'yes', 'qkota' => 'Jakarta'], 'Berpengalaman dengan SAP.');

        $this->assertSame(35, $r['score']);
        $this->assertSame(['excel'], array_slice($r['breakdown']['must']['missing'], 1, 1));
    }

    public function test_score_without_questions_redistributes_weights(): void
    {
        // wajib 1/2 (30) + tambah 1/1 (25) dari bobot 85: 65
        $job = $this->job(['questions' => [], 'must_have' => ['excel', 'sap']]);
        $r = $this->eval($job, [], 'Excel dan bahasa inggris.');

        $this->assertSame(65, $r['score']);
    }

    public function test_keywords_respect_word_boundaries_and_ignore_case_and_accents(): void
    {
        $job = $this->job(['questions' => [], 'must_have' => ['java', 'pengalaman'], 'nice_to_have' => []]);

        $r = $this->eval($job, [], 'Menguasai JavaScript. PENGALAMAN kerja 5 tahun.');

        $this->assertSame(['pengalaman'], $r['breakdown']['must']['matched']);
        $this->assertSame(['java'], $r['breakdown']['must']['missing']);
    }

    public function test_unreadable_cv_skips_keywords_and_flags_it(): void
    {
        $r = $this->eval($this->job(), ['qexp' => '3', 'qsiap' => 'yes', 'qkota' => 'Jakarta'], null);

        $this->assertTrue($r['breakdown']['cv_unreadable']);
        $this->assertSame(100, $r['score']);                      // hanya komponen jawaban yang dinilai
        $this->assertSame([], $r['breakdown']['must']['matched']);

        $none = $this->eval($this->job(['questions' => []]), [], null);
        $this->assertNull($none['score']);
    }

    public function test_imported_applicants_are_never_failed_for_unanswered_questions(): void
    {
        $r = $this->eval($this->job(), [], 'Excel dan SAP, customs.', true);

        $this->assertFalse($r['knockout_failed']);
        $this->assertSame(0, $r['breakdown']['answers']['total']);
        $this->assertNotNull($r['score']);
    }

    public function test_mode_off_does_nothing(): void
    {
        $r = $this->eval($this->job(['screening_mode' => 'off']), ['qexp' => '0'], 'apa saja');

        $this->assertFalse($r['knockout_failed']);
        $this->assertNull($r['score']);
    }
}
