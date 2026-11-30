<?php

namespace Tests\Feature\Evaluation;

use App\Enums\CandidacyStatus;
use App\Models\Candidacy;
use App\Models\User;
use App\Services\EvaluationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 面接評価の保存(REQ-009・設計書「入力チェック定義」StoreEvaluationRequest)
 *
 * - 担当の面接官が評価を保存できる。同じラウンドの評価を送り直すと上書きされる(1件のまま)
 * - 評価するラウンドは選考の現在ステータスから決まる。画面を開いたあとでステータスが変わった場合は保存しない
 * - スコア(1〜5)・所感(任意・1000文字以内)の境界値
 * - 画面(FormRequest)を通さずに Service を呼んでも、ラウンドの食い違いは拒否する
 *
 * 誰が入力できるかは EvaluationAccessTest、所感を誰が見られるかは BlindEvaluationTest で確かめる
 */
class EvaluationStoreTest extends TestCase
{
    use RefreshDatabase;

    private User $interviewer;

    private Candidacy $candidacy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->interviewer = User::factory()->interviewer()->create();
        $this->candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($this->interviewer, 1)
            ->create();
    }

    public function test_assigned_interviewer_can_store_evaluation(): void
    {
        $this->submit(['score' => 4, 'comment' => '論理的に説明できていた'])
            ->assertRedirect(route('candidacies.show', $this->candidacy->id))
            ->assertSessionHas('status', fn (string $message) => str_contains($message, '保存しました'));

        $this->assertDatabaseHas('interview_evaluations', [
            'candidacy_id' => $this->candidacy->id,
            'interviewer_id' => $this->interviewer->id,
            'round' => 1,
            'score' => 4,
            'comment' => '論理的に説明できていた',
        ]);
    }

    /**
     * 同じラウンドの評価を送り直すと、新しく増えずに上書きされる
     */
    public function test_resubmission_overwrites_existing_evaluation(): void
    {
        $this->submit(['score' => 3, 'comment' => '初回の評価']);
        $this->submit(['score' => 5, 'comment' => '修正後の評価']);

        $this->assertDatabaseCount('interview_evaluations', 1);
        $this->assertDatabaseHas('interview_evaluations', [
            'interviewer_id' => $this->interviewer->id,
            'score' => 5,
            'comment' => '修正後の評価',
        ]);
    }

    /**
     * 一次面接の画面を開いている間に二次面接へ進んだ場合、一次面接の評価として保存しない
     */
    public function test_evaluation_for_round_other_than_current_is_rejected(): void
    {
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($this->interviewer, 1)
            ->withInterviewer($this->interviewer, 2)
            ->create();

        $this->actingAs($this->interviewer)
            ->from(route('candidacies.evaluations.create', $candidacy->id))
            ->post(route('candidacies.evaluations.store', $candidacy->id), [
                'round' => 1,
                'score' => 4,
                'comment' => '一次面接の画面から送信',
            ])
            ->assertSessionHasErrors([
                'round' => '選考ステータスが変更されたため、評価を保存できませんでした。画面を開き直してください。',
            ]);

        $this->assertDatabaseCount('interview_evaluations', 0);
    }

    #[DataProvider('scoreProvider')]
    public function test_score_must_be_between_1_and_5(int $score, bool $valid): void
    {
        $response = $this->submit(['score' => $score]);

        if ($valid) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseCount('interview_evaluations', 1);
        } else {
            $response->assertSessionHasErrors(['score' => '評価スコアは1~5の範囲で入力してください']);
            $this->assertDatabaseCount('interview_evaluations', 0);
        }
    }

    /**
     * 範囲の両端(1・5)と、そのすぐ外側(0・6)
     *
     * @return array<string, array{int, bool}>
     */
    public static function scoreProvider(): array
    {
        return [
            'below minimum (0)' => [0, false],
            'minimum (1)' => [1, true],
            'maximum (5)' => [5, true],
            'above maximum (6)' => [6, false],
        ];
    }

    #[DataProvider('commentProvider')]
    public function test_comment_is_optional_and_up_to_1000_characters(?string $comment, bool $valid): void
    {
        $response = $this->submit(['comment' => $comment]);

        if ($valid) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseCount('interview_evaluations', 1);
        } else {
            $response->assertSessionHasErrors(['comment' => '所感は1000文字以内で入力してください']);
            $this->assertDatabaseCount('interview_evaluations', 0);
        }
    }

    /**
     * 日本語(全角)で数える。1文字が3バイトでも、文字数で判定されることを確かめる
     *
     * @return array<string, array{?string, bool}>
     */
    public static function commentProvider(): array
    {
        return [
            'empty' => [null, true],
            '1000 characters' => [str_repeat('あ', 1000), true],
            '1001 characters' => [str_repeat('あ', 1001), false],
        ];
    }

    /**
     * 画面(FormRequest)を通さない呼び出しでも、Service がラウンドの食い違いを拒否する(二重の防御)
     */
    public function test_service_rejects_round_different_from_current_status(): void
    {
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($this->interviewer, 2)
            ->create();

        try {
            app(EvaluationService::class)->store($candidacy, $this->interviewer->id, 1, 4, null);
            $this->fail('ラウンドが食い違っているのに ValidationException が投げられなかった');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('round', $e->errors());
        }

        $this->assertDatabaseCount('interview_evaluations', 0);
    }

    /**
     * 一次面接の評価を送信する。指定しなかった項目は、正しい値で補う
     *
     * @param  array<string, mixed>  $overrides
     */
    private function submit(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->interviewer)
            ->from(route('candidacies.evaluations.create', $this->candidacy->id))
            ->post(route('candidacies.evaluations.store', $this->candidacy->id), array_merge([
                'round' => 1,
                'score' => 3,
                'comment' => null,
            ], $overrides));
    }
}
