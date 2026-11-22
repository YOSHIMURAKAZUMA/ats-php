<?php

namespace Tests\Feature\User;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ユーザー登録・編集の入力チェック(REQ-013/019・設計書「入力チェック定義」StoreUserRequest / UpdateUserRequest)
 *
 * - パスワード:10〜255文字、英大文字・英小文字・数字をそれぞれ1文字以上、確認用と一致。保存時はハッシュ化する
 * - 役割:1つ以上、定義された値のみ、重複なし。複数の役割を登録できる
 * - 氏名:必須・100文字以内/メールアドレス:必須・形式・255文字以内
 * - メールアドレスは他のユーザーと重複できない(大文字・小文字の違いも重複とみなす)
 *
 * 管理者の自己締め出し防止などの業務ルールは UserManagementTest で確かめる
 */
class UserValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    // ---------------------------------------------------------------
    // 登録(StoreUserRequest)
    // ---------------------------------------------------------------

    public function test_admin_can_create_user_with_multiple_roles(): void
    {
        $this->store(['roles' => [UserRole::Recruiter->value, UserRole::Interviewer->value]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));

        $user = User::where('email', 'hanako@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertEqualsCanonicalizing(
            [UserRole::Recruiter, UserRole::Interviewer],
            $user->roles->pluck('role')->all(),
        );

        // パスワードはハッシュ化して保存する(非機能要件)
        $this->assertNotSame('Passw0rd12', $user->password);
        $this->assertTrue(Hash::check('Passw0rd12', $user->password));
    }

    #[DataProvider('passwordProvider')]
    public function test_password_rules_on_create(string $password, ?string $confirmation, ?string $expectedError): void
    {
        $response = $this->store([
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]);

        if ($expectedError === null) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('users', ['email' => 'hanako@example.com']);
        } else {
            $response->assertSessionHasErrors(['password' => $expectedError]);
            $this->assertDatabaseMissing('users', ['email' => 'hanako@example.com']);
        }
    }

    /**
     * [パスワード, 確認用(null なら同じ値), 期待するエラー(null なら受け付ける)]
     *
     * @return array<string, array{string, ?string, ?string}>
     */
    public static function passwordProvider(): array
    {
        $characterTypes = 'パスワードは英大文字・英小文字・数字をそれぞれ1文字以上含めて下さい';

        return [
            // 文字数:10〜255文字
            '10 characters' => ['Passw0rd12', null, null],
            '9 characters' => ['Passw0rd1', null, 'パスワードは10文字以上で入力して下さい'],
            '255 characters' => ['Aa1'.str_repeat('x', 252), null, null],
            '256 characters' => ['Aa1'.str_repeat('x', 253), null, 'パスワードは255文字以内で入力して下さい'],

            // 文字の種類:英大文字・英小文字・数字をそれぞれ1文字以上
            'without uppercase' => ['passw0rd12', null, $characterTypes],
            'without lowercase' => ['PASSW0RD12', null, $characterTypes],
            'without digit' => ['Passwordab', null, $characterTypes],

            // 確認用・必須
            'confirmation mismatch' => ['Passw0rd12', 'Passw0rd13', 'パスワード(確認)が一致しません'],
            'empty' => ['', '', 'パスワードは必須です'],
        ];
    }

    #[DataProvider('rolesProvider')]
    public function test_roles_rules_on_create(?array $roles, ?array $expectedErrors): void
    {
        $response = $this->store(['roles' => $roles]);

        if ($expectedErrors === null) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('users', ['email' => 'hanako@example.com']);
        } else {
            $response->assertSessionHasErrors($expectedErrors);
            $this->assertDatabaseMissing('users', ['email' => 'hanako@example.com']);
        }
    }

    /**
     * [送信する役割の値, 期待するエラー(null なら受け付ける)]
     *
     * @return array<string, array{?array<mixed>, ?array<string, string>}>
     */
    public static function rolesProvider(): array
    {
        $required = '役割を1つ以上選択して下さい';
        $invalid = '役割の指定が正しくありません';

        return [
            'one role' => [[UserRole::Recruiter->value], null],
            'all roles' => [array_map(fn (UserRole $role) => $role->value, UserRole::cases()), null],
            'not sent' => [null, ['roles' => $required]],
            'empty' => [[], ['roles' => $required]],
            'undefined value' => [[9], ['roles.0' => $invalid]],
            'not integer' => [['admin'], ['roles.0' => $invalid]],
            'duplicated' => [[UserRole::Recruiter->value, UserRole::Recruiter->value], ['roles.1' => $invalid]],
        ];
    }

    #[DataProvider('nameAndEmailProvider')]
    public function test_name_and_email_rules_on_create(array $overrides, ?array $expectedErrors): void
    {
        $response = $this->store($overrides);

        if ($expectedErrors === null) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseCount('users', 2);
        } else {
            $response->assertSessionHasErrors($expectedErrors);
            $this->assertDatabaseCount('users', 1);
        }
    }

    /**
     * [送信する値(指定しない項目は正しい値), 期待するエラー(null なら受け付ける)]
     *
     * @return array<string, array{array<string, mixed>, ?array<string, string>}>
     */
    public static function nameAndEmailProvider(): array
    {
        return [
            'name empty' => [['name' => ''], ['name' => '氏名は必須です']],
            'name of 100 characters' => [['name' => str_repeat('あ', 100)], null],
            'name of 101 characters' => [['name' => str_repeat('あ', 101)], ['name' => '氏名は100文字以内で入力して下さい']],
            'email empty' => [['email' => ''], ['email' => 'メールアドレスは必須です']],
            'email without at mark' => [['email' => 'hanako.example.com'], ['email' => 'メールアドレスの形式が正しくありません']],
            'email of 256 characters' => [
                ['email' => str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 59).'.com'],
                ['email' => 'メールアドレスは255文字以内で入力して下さい'],
            ],
        ];
    }

    public function test_email_already_used_is_rejected(): void
    {
        User::factory()->interviewer()->create(['email' => 'hanako@example.com']);

        $this->store()
            ->assertSessionHasErrors(['email' => 'このメールアドレスは既に使用されています']);

        $this->assertDatabaseCount('users', 2);
    }

    /**
     * メールアドレスの大文字・小文字が違っても、重複とみなす(2026-11-18 決定。設計書 v2.26 で追記予定)
     */
    public function test_email_duplicate_check_ignores_case(): void
    {
        User::factory()->interviewer()->create(['email' => 'hanako@example.com']);

        $this->store(['email' => 'Hanako@Example.COM'])
            ->assertSessionHasErrors(['email' => 'このメールアドレスは既に使用されています']);

        $this->assertDatabaseCount('users', 2);
    }

    /**
     * 登録画面から送信する。指定しなかった項目は、正しい値で補う
     *
     * @param  array<string, mixed>  $overrides
     */
    private function store(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->admin)
            ->from(route('users.create'))
            ->post(route('users.store'), array_merge([
                'name' => '佐藤 花子',
                'email' => 'hanako@example.com',
                'password' => 'Passw0rd12',
                'password_confirmation' => 'Passw0rd12',
                'roles' => [UserRole::Recruiter->value],
            ], $overrides));
    }
}
