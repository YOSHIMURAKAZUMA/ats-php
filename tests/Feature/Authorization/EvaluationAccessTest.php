<?php

namespace Tests\Feature\Authorization;

use App\Enums\CandidacyStatus;
use App\Enums\UserRole;
use App\Models\Candidacy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 面接評価の入力権限(REQ-009・権限マトリクス:面接評価の入力は担当分のみ)
 *
 * 面接官は、現在のラウンド(応募のステータスから決まる)の担当としてアサインされているときだけ評価を入力できる
 * - ステータスとアサインされたラウンドの組み合わせで、許可・拒否を確かめる
 * - 兼務でも、担当していなければ入力できない(閲覧と違い、採用担当者の役割では許可されない)
 * - 入力画面を開けない人は、保存のリクエストを直接送っても拒否される
 */
class EvaluationAccessTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('statusAndRoundProvider')]
    public function test_interviewer_can_evaluate_only_in_current_assigned_round(
        CandidacyStatus $status,
        int $assignedRound,
        bool $allowed,
    ): void {
        $interviewer = User::factory()->interviewer()->create();
        $candidacy = Candidacy::factory()
            ->withStatus($status)
            ->withInterviewer($interviewer, $assignedRound)
            ->create();

        $response = $this->actingAs($interviewer)
            ->get(route('candidacies.evaluations.create', $candidacy->id));

        if ($allowed) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }

    /**
     * [応募のステータス, アサインされたラウンド, 評価できるか]
     *
     * @return array<string, array{CandidacyStatus, int, bool}>
     */
    public static function statusAndRoundProvider(): array
    {
        return [
            'first interview, assigned to round 1' => [CandidacyStatus::FirstInterview, 1, true],
            'second interview, assigned to round 2' => [CandidacyStatus::SecondInterview, 2, true],
            'second interview, assigned to round 1 only' => [CandidacyStatus::SecondInterview, 1, false],
            'screening (no interview round)' => [CandidacyStatus::Screening, 1, false],
            'offer (no interview round)' => [CandidacyStatus::Offer, 2, false],
            'offer accepted (no interview round)' => [CandidacyStatus::OfferAccepted, 2, false],
            'offer declined (no interview round)' => [CandidacyStatus::OfferDeclined, 2, false],
            'rejected (no interview round)' => [CandidacyStatus::Rejected, 1, false],
        ];
    }

    public function test_unassigned_interviewer_cannot_evaluate(): void
    {
        $interviewer = User::factory()->interviewer()->create();
        $candidacy = Candidacy::factory()->withStatus(CandidacyStatus::FirstInterview)->create();

        $this->actingAs($interviewer)
            ->get(route('candidacies.evaluations.create', $candidacy->id))
            ->assertForbidden();
    }

    /**
     * 採用担当者を兼ねていても、担当していなければ評価できない
     * (閲覧は採用担当者の役割で許可されるが、評価は担当の面接官だけ)
     */
    public function test_interviewer_who_is_also_recruiter_cannot_evaluate_unassigned_candidacy(): void
    {
        $user = User::factory()->withRoles(UserRole::Interviewer, UserRole::Recruiter)->create();
        $candidacy = Candidacy::factory()->withStatus(CandidacyStatus::FirstInterview)->create();

        $this->actingAs($user)
            ->get(route('candidacies.evaluations.create', $candidacy->id))
            ->assertForbidden();
    }

    public function test_interviewer_who_is_also_recruiter_can_evaluate_assigned_candidacy(): void
    {
        $user = User::factory()->withRoles(UserRole::Interviewer, UserRole::Recruiter)->create();
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($user, 1)
            ->create();

        $this->actingAs($user)
            ->get(route('candidacies.evaluations.create', $candidacy->id))
            ->assertOk();
    }

    /**
     * 入力画面を経由せず、保存のリクエストを直接送っても拒否され、評価は保存されない
     */
    public function test_unassigned_interviewer_cannot_store_evaluation(): void
    {
        $interviewer = User::factory()->interviewer()->create();
        $candidacy = Candidacy::factory()->withStatus(CandidacyStatus::FirstInterview)->create();

        $this->actingAs($interviewer)
            ->post(route('candidacies.evaluations.store', $candidacy->id), [
                'round' => 1,
                'score' => 5,
                'comment' => '担当外からの送信',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('interview_evaluations', 0);
    }
}
