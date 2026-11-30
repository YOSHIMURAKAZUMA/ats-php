<?php

namespace Tests\Feature\Authorization;

use App\Enums\CandidacyStatus;
use App\Enums\UserRole;
use App\Models\Candidacy;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ルートのミドルウェア(auth・role)による入口の制限(REQ-012・権限マトリクス)
 *
 * 許可された役割は「403 にならない」ことだけを確かめる。
 * 画面の表示内容や登録処理は、機能ごとのテストで確かめる
 */
class RouteAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 役割で制限されているルートの一覧
     * [HTTPメソッド, ルート名, ルートのパラメータ, 許可する役割]
     */
    private const ROUTES = [
        // 求人票(採用担当者・管理者)
        ['GET', 'job-postings.index', null, [UserRole::Recruiter, UserRole::Admin]],
        ['GET', 'job-postings.create', null, [UserRole::Recruiter, UserRole::Admin]],
        ['POST', 'job-postings.store', null, [UserRole::Recruiter, UserRole::Admin]],
        ['GET', 'job-postings.edit', 'job_posting', [UserRole::Recruiter, UserRole::Admin]],
        ['PUT', 'job-postings.update', 'job_posting', [UserRole::Recruiter, UserRole::Admin]],
        ['PATCH', 'job-postings.updateStatus', 'job_posting', [UserRole::Recruiter, UserRole::Admin]],

        // ユーザー管理(管理者のみ)
        ['GET', 'users.index', null, [UserRole::Admin]],
        ['GET', 'users.create', null, [UserRole::Admin]],
        ['POST', 'users.store', null, [UserRole::Admin]],
        ['GET', 'users.edit', 'user', [UserRole::Admin]],
        ['PUT', 'users.update', 'user', [UserRole::Admin]],
        ['PATCH', 'users.deactivate', 'user', [UserRole::Admin]],
        ['PATCH', 'users.activate', 'user', [UserRole::Admin]],

        // 応募者一覧・詳細・履歴書(面接官・採用担当者・管理者)
        ['GET', 'candidacies.index', null, [UserRole::Interviewer, UserRole::Recruiter, UserRole::Admin]],
        ['GET', 'candidacies.show', 'candidacy', [UserRole::Interviewer, UserRole::Recruiter, UserRole::Admin]],
        ['GET', 'candidacies.resume', 'candidacy', [UserRole::Interviewer, UserRole::Recruiter, UserRole::Admin]],

        // 選考ステータス変更・面接官アサイン(採用担当者・管理者)
        ['PATCH', 'candidacies.update-status', 'candidacy', [UserRole::Recruiter, UserRole::Admin]],
        ['PUT', 'candidacies.interviewers', 'candidacy', [UserRole::Recruiter, UserRole::Admin]],

        // 面接評価(面接官のみ)
        ['GET', 'candidacies.evaluations.create', 'candidacy', [UserRole::Interviewer]],
        ['POST', 'candidacies.evaluations.store', 'candidacy', [UserRole::Interviewer]],
    ];

    private User $admin;

    private User $recruiter;

    private User $interviewer;

    private User $targetUser;

    private JobPosting $jobPosting;

    private Candidacy $candidacy;

    /**
     * 各テストの前に、共通のデータを用意する
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->recruiter = User::factory()->recruiter()->create();
        $this->interviewer = User::factory()->interviewer()->create();

        // ユーザー管理のルートで操作する相手(管理者自身ではない別のユーザー)
        $this->targetUser = User::factory()->interviewer()->create();

        $this->jobPosting = JobPosting::factory()->create();

        // 面接官が Policy で止められないよう、一次面接中で、その面接官が担当している応募を使う
        $this->candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($this->interviewer, 1)
            ->create();
    }

    #[DataProvider('roleAccessProvider')]
    public function test_route_access_is_restricted_by_role(
        string $method,
        string $routeName,
        ?string $parameter,
        UserRole $role,
        bool $allowed,
    ): void {
        $response = $this->actingAs($this->userFor($role))
            ->call($method, $this->urlFor($routeName, $parameter));

        if ($allowed) {
            $this->assertNotSame(403, $response->status(), "{$role->name} は {$routeName} に入れるはず");
            $this->assertLessThan(500, $response->status(), "{$routeName} でサーバーエラーが発生");
        } else {
            $response->assertForbidden();
        }
    }

    /**
     * ROUTES の各ルートと、3つの役割の全組み合わせ(20 × 3 = 60通り)
     *
     * @return array<string, array{string, string, ?string, UserRole, bool}>
     */
    public static function roleAccessProvider(): array
    {
        $cases = [];

        foreach (self::ROUTES as [$method, $routeName, $parameter, $allowedRoles]) {
            foreach (UserRole::cases() as $role) {
                $label = $routeName.' as '.strtolower($role->name);
                $cases[$label] = [$method, $routeName, $parameter, $role, in_array($role, $allowedRoles, true)];
            }
        }

        return $cases;
    }

    #[DataProvider('routeProvider')]
    public function test_guest_is_redirected_to_login(string $method, string $routeName, ?string $parameter): void
    {
        $response = $this->call($method, $this->urlFor($routeName, $parameter));

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{string, string, ?string}>
     */
    public static function routeProvider(): array
    {
        $cases = [];

        foreach (self::ROUTES as [$method, $routeName, $parameter]) {
            $cases[$routeName] = [$method, $routeName, $parameter];
        }

        return $cases;
    }

    /**
     * 兼務の場合、優先順位の低い役割(面接官)のルートにも入れる(和集合)
     */
    public function test_user_with_multiple_roles_can_access_route_for_lower_priority_role(): void
    {
        // 優先順位の低い役割から登録する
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
     * 兼務の場合、優先順位の高い役割(採用担当者)のルートにも入れる(和集合)
     */
    public function test_user_with_multiple_roles_can_access_route_for_higher_priority_role(): void
    {
        // 優先順位の低い役割から登録する(「最初に登録された役割」で判定していれば失敗する)
        $user = User::factory()->withRoles(UserRole::Interviewer, UserRole::Recruiter)->create();

        $this->actingAs($user)
            ->get(route('job-postings.index'))
            ->assertOk();
    }

    private function userFor(UserRole $role): User
    {
        return match ($role) {
            UserRole::Admin => $this->admin,
            UserRole::Recruiter => $this->recruiter,
            UserRole::Interviewer => $this->interviewer,
        };
    }

    private function urlFor(string $routeName, ?string $parameter): string
    {
        return match ($parameter) {
            null => route($routeName),
            'job_posting' => route($routeName, $this->jobPosting),
            'user' => route($routeName, $this->targetUser),
            'candidacy' => route($routeName, $this->candidacy->id),
        };
    }
}
