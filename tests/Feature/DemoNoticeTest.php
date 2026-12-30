<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoNoticeTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICE = 'これはポートフォリオのデモサイトです';

    /**
     * デモ環境では、公開画面・ログイン画面・管理画面のすべてに注意書きを表示する
     */
    public function test_notice_is_shown_on_every_layout_in_demo(): void
    {
        config(['app.demo' => true]);

        $this->get(route('public.jobs.index'))->assertOk()->assertSee(self::NOTICE);
        $this->get(route('login'))->assertOk()->assertSee(self::NOTICE);

        $user = User::factory()->withRoles(UserRole::Recruiter)->create();
        $this->actingAs($user)->get(route('job-postings.index'))->assertOk()->assertSee(self::NOTICE);
    }

    /**
     * デモ環境でなければ、注意書きを表示しない
     */
    public function test_notice_is_not_shown_outside_demo(): void
    {
        config(['app.demo' => false]);

        $this->get(route('public.jobs.index'))->assertOk()->assertDontSee(self::NOTICE);
        $this->get(route('login'))->assertOk()->assertDontSee(self::NOTICE);
    }
}
