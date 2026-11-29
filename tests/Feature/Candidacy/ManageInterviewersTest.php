<?php

namespace Tests\Feature\Candidacy;

use App\Enums\CandidacyStatus;
use App\Models\Candidacy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 面接官アサイン(REQ-008・設計書「入力チェック定義」ManageInterviewersRequest)
 *
 * - 対象ラウンドのアサインを、送られたリストで入れ替える(1ラウンドに複数名可。ほかのラウンドは変わらない)
 * - ラウンドは1・2のみ。面接官は1名以上・存在するユーザー・重複なし
 * - 面接官の役割を持たない人は追加できない
 * - 新たに追加する人は有効なユーザーでなければならない。
 *   そのラウンドにアサイン済みの人は、後から無効化されていてもそのまま残せる
 */
class ManageInterviewersTest extends TestCase
{
    use RefreshDatabase;

    private User $recruiter;

    private User $interviewerA;

    private User $interviewerB;

    /** 一次面接中。面接官Aが一次面接の担当 */
    private Candidacy $candidacy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recruiter = User::factory()->recruiter()->create();
        $this->interviewerA = User::factory()->interviewer()->create();
        $this->interviewerB = User::factory()->interviewer()->create();

        $this->candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::FirstInterview)
            ->withInterviewer($this->interviewerA, 1)
            ->create();
    }

    // ---------------------------------------------------------------
    // 保存(洗い替え)
    // ---------------------------------------------------------------

    public function test_assignment_is_replaced_with_submitted_list(): void
    {
        $this->manage(['interviewer_ids' => [$this->interviewerB->id]])
            ->assertRedirect(route('candidacies.show', $this->candidacy->id))
            ->assertSessionHas('status', fn (string $message) => str_contains($message, '更新しました'));

        $this->assertEqualsCanonicalizing([$this->interviewerB->id], $this->assignedIds($this->candidacy, 1));
    }

    public function test_multiple_interviewers_can_be_assigned_to_one_round(): void
    {
        $this->manage(['interviewer_ids' => [$this->interviewerA->id, $this->interviewerB->id]])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$this->interviewerA->id, $this->interviewerB->id],
            $this->assignedIds($this->candidacy, 1),
        );
    }

    /**
     * 二次面接のアサインを変えても、一次面接のアサイン(過去の担当)は変わらない
     */
    public function test_assignment_of_previous_round_is_kept(): void
    {
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($this->interviewerA, 1)
            ->withInterviewer($this->interviewerA, 2)
            ->create();

        $this->manage(['round' => 2, 'interviewer_ids' => [$this->interviewerB->id]], $candidacy)
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$this->interviewerB->id], $this->assignedIds($candidacy, 2));
        $this->assertEqualsCanonicalizing([$this->interviewerA->id], $this->assignedIds($candidacy, 1));
    }

    // ---------------------------------------------------------------
    // 項目ごとの入力チェック
    // ---------------------------------------------------------------

    #[DataProvider('invalidInputProvider')]
    public function test_invalid_input_is_rejected(array $overrides, array $expectedErrors): void
    {
        $this->manage($overrides)
            ->assertSessionHasErrors($expectedErrors);

        // アサインは変わらない(面接官Aのまま)
        $this->assertEqualsCanonicalizing([$this->interviewerA->id], $this->assignedIds($this->candidacy, 1));
    }

    /**
     * [送信する値(指定しない項目は正しい値), 期待するエラー]
     *
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidInputProvider(): array
    {
        $required = '面接官を1名以上選択してください';

        return [
            'round not sent' => [['round' => null], ['round' => '対象の面接を指定してください']],
            'round 3 (not defined)' => [['round' => 3], ['round' => '対象の面接の指定が正しくありません']],
            'interviewer_ids not sent' => [['interviewer_ids' => null], ['interviewer_ids' => $required]],
            'interviewer_ids empty' => [['interviewer_ids' => []], ['interviewer_ids' => $required]],
            'user does not exist' => [['interviewer_ids' => [999999]], ['interviewer_ids.0' => '指定されたユーザーが存在しません']],
            'not integer' => [['interviewer_ids' => ['abc']], ['interviewer_ids.0' => '面接官の指定が正しくありません']],
        ];
    }

    /**
     * 同じ面接官を2回指定できない(ID が必要なため DataProvider とは別に書く)
     */
    public function test_duplicated_interviewer_is_rejected(): void
    {
        $this->manage(['interviewer_ids' => [$this->interviewerB->id, $this->interviewerB->id]])
            ->assertSessionHasErrors(['interviewer_ids.1' => '同じ面接官が重複して指定されています']);

        $this->assertEqualsCanonicalizing([$this->interviewerA->id], $this->assignedIds($this->candidacy, 1));
    }

    // ---------------------------------------------------------------
    // 面接官の役割・有効なユーザー(after() のチェック)
    // ---------------------------------------------------------------

    public function test_user_without_interviewer_role_cannot_be_assigned(): void
    {
        $recruiterOnly = User::factory()->recruiter()->create();

        $this->manage(['interviewer_ids' => [$this->interviewerA->id, $recruiterOnly->id]])
            ->assertSessionHasErrors(['interviewer_ids' => '指定されたユーザーの中に面接官でない人が含まれています']);

        $this->assertEqualsCanonicalizing([$this->interviewerA->id], $this->assignedIds($this->candidacy, 1));
    }

    public function test_inactive_user_cannot_be_newly_assigned(): void
    {
        $inactive = User::factory()->interviewer()->inactive()->create(['name' => '無効 三郎']);

        $this->manage(['interviewer_ids' => [$this->interviewerA->id, $inactive->id]])
            ->assertSessionHasErrors('interviewer_ids');

        $message = session('errors')->first('interviewer_ids');
        $this->assertStringContainsString('無効化されたユーザーは面接官に追加できません', $message);
        $this->assertStringContainsString('無効 三郎', $message);

        $this->assertEqualsCanonicalizing([$this->interviewerA->id], $this->assignedIds($this->candidacy, 1));
    }

    /**
     * 面接官を無効化しても、アサインは外れずに残る(REQ-013:無効化後もデータは保持する)
     * 応募者詳細には、無効なユーザーであることがわかる形で渡される
     */
    public function test_assignment_remains_after_interviewer_is_deactivated(): void
    {
        $admin = User::factory()->admin()->create();

        // 管理者がユーザー管理から無効化する(アサインの操作はしない)
        $this->actingAs($admin)
            ->patch(route('users.deactivate', $this->interviewerA))
            ->assertRedirect(route('users.index'));

        $this->assertEqualsCanonicalizing([$this->interviewerA->id], $this->assignedIds($this->candidacy, 1));

        $assigned = $this->actingAs($this->recruiter)
            ->get(route('candidacies.show', $this->candidacy->id))
            ->viewData('assignedInterviewers');

        $this->assertSame([
            ['id' => $this->interviewerA->id, 'name' => $this->interviewerA->name, 'isActive' => false],
        ], $assigned);
    }

    /**
     * アサイン済みの人が後から無効化されても、担当の変更時に一緒に送り直せる
     *
     * 洗い替えのため、面接官Bを追加すると、画面は今の担当(無効化されたA)も一緒に送信する。
     * A を理由に拒否されると、A を外さない限り B を追加できなくなる
     */
    public function test_already_assigned_inactive_interviewer_can_be_resubmitted_when_updating_assignment(): void
    {
        $this->deactivate($this->interviewerA);

        $this->manage(['interviewer_ids' => [$this->interviewerA->id, $this->interviewerB->id]])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$this->interviewerA->id, $this->interviewerB->id],
            $this->assignedIds($this->candidacy, 1),
        );
    }

    /**
     * 別のラウンドにアサイン済みでも、このラウンドには「新たに追加」になるので、無効なら追加できない
     */
    public function test_inactive_user_assigned_to_other_round_cannot_be_added_to_this_round(): void
    {
        $candidacy = Candidacy::factory()
            ->withStatus(CandidacyStatus::SecondInterview)
            ->withInterviewer($this->interviewerA, 1)
            ->withInterviewer($this->interviewerB, 2)
            ->create();
        $this->deactivate($this->interviewerA);

        $this->manage(['round' => 2, 'interviewer_ids' => [$this->interviewerA->id, $this->interviewerB->id]], $candidacy)
            ->assertSessionHasErrors('interviewer_ids');

        $this->assertEqualsCanonicalizing([$this->interviewerB->id], $this->assignedIds($candidacy, 2));
    }

    /**
     * 応募者詳細の面接官アサインから送信する。指定しなかった項目は、正しい値で補う
     *
     * @param  array<string, mixed>  $overrides
     */
    private function manage(array $overrides = [], ?Candidacy $candidacy = null): TestResponse
    {
        $candidacy ??= $this->candidacy;

        return $this->actingAs($this->recruiter)
            ->from(route('candidacies.show', $candidacy->id))
            ->put(route('candidacies.interviewers', $candidacy->id), array_merge([
                'round' => 1,
                'interviewer_ids' => [$this->interviewerB->id],
            ], $overrides));
    }

    /**
     * 指定したラウンドにアサインされている面接官の ID(DB から読み直す)
     *
     * @return array<int>
     */
    private function assignedIds(Candidacy $candidacy, int $round): array
    {
        return $candidacy->interviewers()
            ->wherePivot('round', $round)
            ->pluck('users.id')
            ->all();
    }

    /**
     * アサインしたあとで無効化する(is_active は $fillable にないため、プロパティに代入して保存する)
     */
    private function deactivate(User $user): void
    {
        $user->is_active = false;
        $user->save();
    }
}
