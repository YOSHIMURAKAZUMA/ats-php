<?php

namespace Tests\Feature\Authorization;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ヘッダーのナビゲーションの出し分け(設計書 技術スタック「ロール別ルーティング/リダイレクト制御方針」)
 *
 * 保持する役割で使える画面のリンクだけを表示する。
 * 表示の条件は、ルートの role ミドルウェア(RouteAccessTest)の許可する役割とそろえる
 */
class NavigationLinkTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [ユーザーの役割, 求人票一覧, 応募者一覧, ユーザー管理]
     */
    public static function navigationProvider(): array
    {
        return [
            'admin' => [[UserRole::Admin], true, true, true],
            'recruiter' => [[UserRole::Recruiter], true, true, false],
            'interviewer' => [[UserRole::Interviewer], false, true, false],
            'recruiter and interviewer' => [[UserRole::Recruiter, UserRole::Interviewer], true, true, false],
        ];
    }

    #[DataProvider('navigationProvider')]
    public function test_navigation_shows_only_links_user_can_access(
        array $roles,
        bool $showsJobPostings,
        bool $showsCandidacies,
        bool $showsUsers,
    ): void {
        // 準備
        $user = User::factory()->withRoles(...$roles)->create();

        // 実行(すべての役割が開ける応募者一覧で、共通レイアウトのヘッダーを確かめる)
        $response = $this->actingAs($user)->get(route('candidacies.index'));

        // 確認
        $response->assertOk();
        $this->assertNavigationLink($response, 'job-postings.index', $showsJobPostings);
        $this->assertNavigationLink($response, 'candidacies.index', $showsCandidacies);
        $this->assertNavigationLink($response, 'users.index', $showsUsers);
    }

    /**
     * リンク先の URL(href 属性)で、リンクの有無を確かめる
     */
    private function assertNavigationLink(TestResponse $response, string $routeName, bool $visible): void
    {
        $href = 'href="'.route($routeName).'"';

        if ($visible) {
            $response->assertSee($href, false);
        } else {
            $response->assertDontSee($href, false);
        }
    }
}
