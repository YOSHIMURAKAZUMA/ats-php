<?php

namespace Tests\Feature\Authorization;

use App\Enums\CandidacyStatus;
use App\Enums\UserRole;
use App\Models\Candidacy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 応募(選考)の閲覧権限(権限マトリクス:面接官は担当分のみ)
 *
 * - 応募者詳細(SCR-05):面接官は担当している応募だけ見られる。採用担当者・管理者・兼務は全件
 * - 応募者一覧(SCR-04):面接官のみの人は担当分だけ表示。採用担当者・管理者を兼ねていれば全件
 * - 履歴書(REQ-017):詳細と同じ条件で配信する。ファイルがなければ 404
 */
class CandidacyAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $interviewer;

    /** 面接官が担当している応募 */
    private Candidacy $assignedCandidacy;

    /** 誰も担当していない応募 */
    private Candidacy $unassignedCandidacy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->interviewer = User::factory()->interviewer()->create();

        $this->assignedCandidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($this->interviewer, 1)
            ->create();

        $this->unassignedCandidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->create();
    }

    // ---------------------------------------------------------------
    // 応募者詳細(SCR-05)
    // ---------------------------------------------------------------

    public function test_interviewer_can_view_assigned_candidacy(): void
    {
        $this->actingAs($this->interviewer)
            ->get(route('candidacies.show', $this->assignedCandidacy->id))
            ->assertOk();
    }

    public function test_interviewer_cannot_view_unassigned_candidacy(): void
    {
        $this->actingAs($this->interviewer)
            ->get(route('candidacies.show', $this->unassignedCandidacy->id))
            ->assertForbidden();
    }

    /**
     * 過去のラウンドの担当でも閲覧できる(担当=いずれかのラウンドでアサインされている)
     */
    public function test_interviewer_can_view_candidacy_assigned_in_previous_round(): void
    {
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($this->interviewer, 1)
            ->create();

        $this->actingAs($this->interviewer)
            ->get(route('candidacies.show', $candidacy->id))
            ->assertOk();
    }

    /**
     * 採用担当者・管理者は、担当がいない応募も閲覧できる。
     * 面接官を兼ねていても同じ(和集合)
     *
     * @param  array<UserRole>  $roles
     */
    #[DataProvider('managerRolesProvider')]
    public function test_manager_can_view_unassigned_candidacy(array $roles): void
    {
        $user = User::factory()->withRoles(...$roles)->create();

        $this->actingAs($user)
            ->get(route('candidacies.show', $this->unassignedCandidacy->id))
            ->assertOk();
    }

    /**
     * @return array<string, array{array<UserRole>}>
     */
    public static function managerRolesProvider(): array
    {
        return [
            'recruiter' => [[UserRole::Recruiter]],
            'admin' => [[UserRole::Admin]],
            'interviewer and recruiter' => [[UserRole::Interviewer, UserRole::Recruiter]],
        ];
    }

    public function test_viewing_nonexistent_candidacy_returns_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('candidacies.show', 999999))
            ->assertNotFound();
    }

    // ---------------------------------------------------------------
    // 応募者一覧(SCR-04)
    // ---------------------------------------------------------------

    public function test_interviewer_sees_only_assigned_candidacies_in_list(): void
    {
        $response = $this->actingAs($this->interviewer)->get(route('candidacies.index'));

        $response->assertOk();
        $this->assertSame([$this->assignedCandidacy->id], $this->boardCandidacyIds($response));
    }

    /**
     * 面接官を兼ねていても、採用担当者なら全件(和集合)
     */
    public function test_interviewer_who_is_also_recruiter_sees_all_candidacies_in_list(): void
    {
        $user = User::factory()->withRoles(UserRole::Interviewer, UserRole::Recruiter)->create();

        $response = $this->actingAs($user)->get(route('candidacies.index'));

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            [$this->assignedCandidacy->id, $this->unassignedCandidacy->id],
            $this->boardCandidacyIds($response),
        );
    }

    // ---------------------------------------------------------------
    // 履歴書(REQ-017)
    // ---------------------------------------------------------------

    public function test_assigned_interviewer_can_view_resume(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put($this->assignedCandidacy->resume_path, '%PDF-1.4 dummy');

        $this->actingAs($this->interviewer)
            ->get(route('candidacies.resume', $this->assignedCandidacy->id))
            ->assertOk();
    }

    /**
     * ファイルが存在していても、担当外の面接官には配信しない
     */
    public function test_unassigned_interviewer_cannot_view_resume(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put($this->unassignedCandidacy->resume_path, '%PDF-1.4 dummy');

        $this->actingAs($this->interviewer)
            ->get(route('candidacies.resume', $this->unassignedCandidacy->id))
            ->assertForbidden();
    }

    public function test_missing_resume_file_returns_404(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('candidacies.resume', $this->assignedCandidacy->id))
            ->assertNotFound();
    }

    /**
     * 応募者一覧の画面に渡された応募のIDを取り出す
     *
     * @return array<int>
     */
    private function boardCandidacyIds($response): array
    {
        return collect($response->viewData('board')['candidacies'])->pluck('id')->all();
    }
}
