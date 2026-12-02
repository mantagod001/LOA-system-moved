<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\Program;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GrammarCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_grammar_check_returns_suggested_text(): void
    {
        Http::fake([
            'api.languagetool.org/*' => Http::response([
                'matches' => [
                    [
                        'offset' => 2,
                        'length' => 5,
                        'replacements' => [['value' => 'need']],
                    ],
                ],
            ], 200),
        ]);

        $this->seed();
        $token = $this->issueFormToken();

        $this->postJson(route('student.form.grammar', $token), [
            'text' => 'I needd a leave of absence.',
        ])->assertOk()
            ->assertJson([
                'original' => 'I needd a leave of absence.',
                'suggested' => 'I need a leave of absence.',
                'changed' => true,
            ]);
    }

    public function test_grammar_check_unavailable_returns_503(): void
    {
        Http::fake([
            'api.languagetool.org/*' => Http::response('down', 500),
        ]);

        $this->seed();
        $token = $this->issueFormToken();

        $this->postJson(route('student.form.grammar', $token), [
            'text' => 'Need leave.',
        ])->assertStatus(503)
            ->assertJsonFragment(['message' => 'Grammar check is not available right now. You can still submit your own wording.']);
    }

    public function test_ai_paraphrase_returns_formal_suggested_text(): void
    {
        config(['services.gemini.key' => 'test-fake-key']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'I am requesting a leave of absence to support my family.'],
                            ],
                            'role' => 'model',
                        ],
                        'finishReason' => 'STOP',
                        'index' => 0,
                    ],
                ],
            ], 200),
        ]);

        $this->seed();
        $token = $this->issueFormToken();

        $this->postJson(route('student.form.grammar', $token), [
            'text' => 'need to work for family muna',
            'mode' => 'paraphrase',
        ])->assertOk()
            ->assertJson([
                'original' => 'need to work for family muna',
                'suggested' => 'I am requesting a leave of absence to support my family.',
                'changed' => true,
            ]);
    }

    public function test_ai_paraphrase_unavailable_returns_503(): void
    {
        config(['services.gemini.key' => 'test-fake-key']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response('fail', 500),
        ]);

        $this->seed();
        $token = $this->issueFormToken();

        $this->postJson(route('student.form.grammar', $token), [
            'text' => 'need to work for family muna',
            'mode' => 'paraphrase',
        ])->assertStatus(503)
            ->assertJsonFragment(['message' => 'AI paraphrase is not available right now. You can still submit your own wording.']);
    }

    public function test_reason_examples_and_ai_paraphrase_prompt_adapt_to_extend_and_update(): void
    {
        config(['services.gemini.key' => 'test-fake-key']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'I have recovered and am ready to resume classes earlier than scheduled.']]],
                ]],
            ], 200),
        ]);

        $this->seed();
        $dept = Department::query()->where('code', 'DCS')->firstOrFail();
        $prog = Program::query()->where('code', 'BSIT')->firstOrFail();

        [$rootTok] = LoaAccessToken::issueForEmail('ana@evsu.edu.ph', [
            'student_id' => '2021-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
        ]);
        $rootTok->update(['otp_verified' => true, 'used_at' => now()]);

        $parent = \App\Models\LoaRequest::create([
            'loa_access_token_id' => $rootTok->id,
            'student_id' => '2021-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'full_name' => 'Ana Reyes',
            'email' => 'ana@evsu.edu.ph',
            'department_id' => $dept->id,
            'program_id' => $prog->id,
            'year_level' => 'BSIT-1st',
            'start_date' => now()->subMonths(2)->toDateString(),
            'return_date' => now()->addMonths(4)->toDateString(),
            'reason' => 'Medical recovery.',
            'parent_first_name' => 'Maria',
            'parent_last_name' => 'Reyes',
            'parent_full_name' => 'Maria Reyes',
            'parent_relationship' => 'mother',
            'parent_phone' => '+639171234567',
            'status' => 'approved',
            'submitted_at' => now()->subMonths(2),
        ]);

        [$updateRec, $updateToken] = LoaAccessToken::issueForEmail('ana@evsu.edu.ph', [
            'student_id' => '2021-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
        ], '127.0.0.1', ['purpose' => 'update', 'parent_loa_id' => $parent->id]);
        $updateRec->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $updateToken))
            ->assertOk()
            ->assertSee('data-reason-purpose="update"', false)
            ->assertSeeText('Medical recovery')
            ->assertSee('resume my studies earlier', false);

        $this->postJson(route('student.form.grammar', $updateToken), [
            'text' => 'okay nako doc, gusto na mo balik sayo',
            'mode' => 'paraphrase',
            'purpose' => 'update',
        ])->assertOk();

        [$extRec, $extToken] = LoaAccessToken::issueForEmail('ana@evsu.edu.ph', [
            'student_id' => '2021-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
        ], '127.0.0.1', ['purpose' => 'extension', 'parent_loa_id' => $parent->id]);
        $extRec->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $extToken))
            ->assertOk()
            ->assertSee('data-reason-purpose="extension"', false)
            ->assertSeeText('Continued medical care')
            ->assertSee('request an extension of my approved leave', false);

        $this->postJson(route('student.form.grammar', $extToken), [
            'text' => 'kailangan pa magpa checkup isa ka bulan',
            'mode' => 'paraphrase',
            'purpose' => 'extension',
        ])->assertOk();

        Http::assertSent(function ($req) {
            $prompt = $req->data()['contents'][0]['parts'][0]['text'] ?? '';
            return str_contains($prompt, 'Early Return Update');
        });
        Http::assertSent(function ($req) {
            $prompt = $req->data()['contents'][0]['parts'][0]['text'] ?? '';
            return str_contains($prompt, 'Leave Extension');
        });
    }

    private function issueFormToken(): string
    {
        Department::query()->where('code', 'DCS')->firstOrFail();
        Program::query()->where('code', 'BSIT')->firstOrFail();

        [$record, $plain] = LoaAccessToken::issueForEmail('juan@evsu.edu.ph', [
            'student_id' => '2021-0001',
            'first_name' => 'Juan',
            'last_name' => 'Cruz',
        ]);
        $record->update(['otp_verified' => true]);

        return $plain;
    }
}
