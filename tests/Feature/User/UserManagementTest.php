<?php

namespace Tests\Feature\User;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ユーザー管理の業務ルール(REQ-013・権限マトリクス)
 *
 * - 管理者の自己締め出し防止:自分自身の無効化(403)と、自分から管理者の役割を外すこと(入力エラー)はできない
 *   ほかの管理者に対しては、どちらもできる
 * - 無効化すると、そのユーザーのセッションを削除して即時にログアウトさせる
 * - 既に無効なユーザーは、もう一度無効化できない
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    // ---------------------------------------------------------------
    // 無効化
    // ---------------------------------------------------------------

    public function test_admin_cannot_deactivate_self(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('users.deactivate', $this->admin))
            ->assertForbidden();

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_admin_can_deactivate_another_admin(): void
    {
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->patch(route('users.deactivate', $otherAdmin))
            ->assertRedirect(route('users.index'));

        $this->assertFalse($otherAdmin->fresh()->is_active);
    }

    /**
     * 無効化すると、対象ユーザーのセッションだけが削除される(REQ-013 即時ログアウト)
     */
    public function test_deactivation_deletes_sessions_of_target_user_only(): void
    {
        $target = User::factory()->interviewer()->create();
        $other = User::factory()->interviewer()->create();
        $this->insertSession($target);
        $this->insertSession($other);

        $this->actingAs($this->admin)
            ->patch(route('users.deactivate', $target));

        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
    }

    public function test_already_inactive_user_cannot_be_deactivated_again(): void
    {
        $inactive = User::factory()->interviewer()->inactive()->create();

        $response = $this->actingAs($this->admin)
            ->from(route('users.index'))
            ->patch(route('users.deactivate', $inactive));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHasErrors(['user' => "「{$inactive->name}」は既に無効化されています。"]);
    }

    // ---------------------------------------------------------------
    // 役割の変更
    // ---------------------------------------------------------------

    public function test_admin_cannot_remove_own_admin_role(): void
    {
        $response = $this->actingAs($this->admin)
            ->from(route('users.edit', $this->admin))
            ->put(route('users.update', $this->admin), $this->updatePayload($this->admin, [UserRole::Recruiter]));

        $response->assertRedirect(route('users.edit', $this->admin));
        $response->assertSessionHasErrors(['roles' => '自分自身の管理者の役割は外せません。']);
        $this->assertTrue($this->admin->fresh()->hasRole(UserRole::Admin));
    }

    /**
     * 管理者の役割を残したままなら、自分の役割を変更できる
     */
    public function test_admin_can_add_role_to_self_while_keeping_admin_role(): void
    {
        $this->actingAs($this->admin)
            ->put(route('users.update', $this->admin), $this->updatePayload($this->admin, [UserRole::Admin, UserRole::Recruiter]))
            ->assertRedirect(route('users.index'));

        $roles = $this->admin->fresh()->roles->pluck('role')->all();
        $this->assertEqualsCanonicalizing([UserRole::Admin, UserRole::Recruiter], $roles);
    }

    public function test_admin_can_remove_admin_role_from_another_admin(): void
    {
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->put(route('users.update', $otherAdmin), $this->updatePayload($otherAdmin, [UserRole::Recruiter]))
            ->assertRedirect(route('users.index'));

        $this->assertFalse($otherAdmin->fresh()->hasRole(UserRole::Admin));
    }

    /**
     * 編集画面から送る内容を作る(氏名・メールは現在のまま、パスワードは変更しない)
     *
     * @param  array<UserRole>  $roles
     * @return array<string, mixed>
     */
    private function updatePayload(User $user, array $roles): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'roles' => array_map(fn (UserRole $role) => $role->value, $roles),
        ];
    }

    /**
     * ログイン中のセッションがある状態を作る(SESSION_DRIVER=database のときに保存される行と同じ形)
     */
    private function insertSession(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
