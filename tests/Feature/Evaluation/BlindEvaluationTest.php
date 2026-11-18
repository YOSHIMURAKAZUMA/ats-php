<?php

namespace Tests\Feature\Evaluation;

use App\Enums\CandidacyStatus;
use App\Enums\UserRole;
use App\Models\Candidacy;
use App\Models\InterviewEvaluation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ブラインド評価:所感コメントの閲覧(REQ-010・権限マトリクス)
 *
 * 応募者詳細(SCR-05)で、誰がどの所感を見られるかを確かめる
 * - 面接官は、担当しているラウンドの他の人の所感を、自分が同じラウンドの評価を提出するまで見られない
 *   (自分の所感と、担当していないラウンドの所感は常に見られる)
 * - 採用担当者・管理者は、すべての所感を見られる。面接官を兼ねて担当していても、未提出のまま見られる(和集合)
 * - 見られない所感は、画面に渡すデータからも HTML からも取り除かれている
 */
class BlindEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private User $interviewerA;

    private User $interviewerB;

    private Candidacy $candidacy;

    /** 面接官Bの一次面接の評価 */
    private InterviewEvaluation $evaluationByB;

    /**
     * 一次面接中の応募に面接官A・Bをアサインし、Bだけが評価を提出済みの状態にする
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->interviewerA = User::factory()->interviewer()->create();
        $this->interviewerB = User::factory()->interviewer()->create();

        $this->candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($this->interviewerA, 1)
            ->withInterviewer($this->interviewerB, 1)
            ->create();

        $this->evaluationByB = $this->createEvaluation($this->candidacy, $this->interviewerB, 1, 'COMMENT-BY-B');
    }

    public function test_interviewer_cannot_see_others_comment_before_submitting_own(): void
    {
        $response = $this->actingAs($this->interviewerA)->get(route('candidacies.show', $this->candidacy->id));

        $item = $this->displayedEvaluation($response, $this->evaluationByB);
        $this->assertFalse($item['canViewComment']);
        $this->assertNull($item['comment']);
        $this->assertSame(4, $item['score']);

        $response->assertDontSee('COMMENT-BY-B');
    }

    public function test_interviewer_can_see_others_comment_after_submitting_own(): void
    {
        $this->createEvaluation($this->candidacy, $this->interviewerA, 1, 'COMMENT-BY-A');

        $response = $this->actingAs($this->interviewerA)->get(route('candidacies.show', $this->candidacy->id));

        $item = $this->displayedEvaluation($response, $this->evaluationByB);
        $this->assertTrue($item['canViewComment']);
        $this->assertSame('COMMENT-BY-B', $item['comment']);
    }

    public function test_interviewer_can_always_see_own_comment(): void
    {
        $response = $this->actingAs($this->interviewerB)->get(route('candidacies.show', $this->candidacy->id));

        $this->assertSame('COMMENT-BY-B', $this->displayedEvaluation($response, $this->evaluationByB)['comment']);
    }

    /**
     * 別のラウンドの評価を提出しても、担当しているラウンドの他の人の所感は見られない
     */
    public function test_submitting_evaluation_of_another_round_does_not_unlock_comments(): void
    {
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($this->interviewerA, 1)
            ->withInterviewer($this->interviewerA, 2)
            ->withInterviewer($this->interviewerB, 2)
            ->create();
        $this->createEvaluation($candidacy, $this->interviewerA, 1, 'ROUND1-BY-A');
        $secondRoundByB = $this->createEvaluation($candidacy, $this->interviewerB, 2, 'ROUND2-BY-B');

        $response = $this->actingAs($this->interviewerA)->get(route('candidacies.show', $candidacy->id));

        $this->assertNull($this->displayedEvaluation($response, $secondRoundByB)['comment']);
        $response->assertDontSee('ROUND2-BY-B');
    }

    /**
     * 担当していないラウンドの所感は、自分が評価を提出していなくても見られる
     */
    public function test_interviewer_can_see_comment_of_round_not_assigned(): void
    {
        $other = User::factory()->interviewer()->create();
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($other, 1)
            ->withInterviewer($this->interviewerA, 2)
            ->create();
        $firstRound = $this->createEvaluation($candidacy, $other, 1, 'ROUND1-BY-OTHER');

        $response = $this->actingAs($this->interviewerA)->get(route('candidacies.show', $candidacy->id));

        $this->assertSame('ROUND1-BY-OTHER', $this->displayedEvaluation($response, $firstRound)['comment']);
    }

    #[DataProvider('managerRoleProvider')]
    public function test_manager_can_see_all_comments(UserRole $role): void
    {
        $user = User::factory()->withRoles($role)->create();

        $response = $this->actingAs($user)->get(route('candidacies.show', $this->candidacy->id));

        $this->assertSame('COMMENT-BY-B', $this->displayedEvaluation($response, $this->evaluationByB)['comment']);
        $response->assertSee('COMMENT-BY-B');
    }

    /**
     * 面接官を兼ねて担当していても、採用担当者・管理者の役割があれば、未提出のまますべての所感を見られる(和集合)
     */
    #[DataProvider('managerRoleProvider')]
    public function test_interviewer_who_is_also_manager_can_see_all_comments_without_submitting(UserRole $role): void
    {
        $user = User::factory()->withRoles(UserRole::Interviewer, $role)->create();
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($user, 1)
            ->withInterviewer($this->interviewerB, 1)
            ->create();
        $evaluation = $this->createEvaluation($candidacy, $this->interviewerB, 1, 'COMMENT-FOR-DUAL-ROLE');

        $response = $this->actingAs($user)->get(route('candidacies.show', $candidacy->id));

        $this->assertSame('COMMENT-FOR-DUAL-ROLE', $this->displayedEvaluation($response, $evaluation)['comment']);
    }

    /**
     * 所感をすべて見られる役割
     *
     * @return array<string, array{UserRole}>
     */
    public static function managerRoleProvider(): array
    {
        return [
            'recruiter' => [UserRole::Recruiter],
            'admin' => [UserRole::Admin],
        ];
    }

    /**
     * 評価を作る(過去に提出された事実として、Service を通さずに作る)
     */
    private function createEvaluation(Candidacy $candidacy, User $interviewer, int $round, string $comment): InterviewEvaluation
    {
        return InterviewEvaluation::create([
            'candidacy_id' => $candidacy->id,
            'interviewer_id' => $interviewer->id,
            'round' => $round,
            'score' => 4,
            'comment' => $comment,
        ]);
    }

    /**
     * 応募者詳細の画面に渡された評価一覧から、指定した評価の行を取り出す
     *
     * @return array<string, mixed>
     */
    private function displayedEvaluation(TestResponse $response, InterviewEvaluation $evaluation): array
    {
        $response->assertOk();

        return collect($response->viewData('evaluations'))->firstWhere('id', $evaluation->id);
    }
}
