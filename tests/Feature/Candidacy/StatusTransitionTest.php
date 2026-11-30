<?php

namespace Tests\Feature\Candidacy;

use App\Enums\CandidacyStatus;
use App\Models\Candidacy;
use App\Models\User;
use App\Services\CandidacyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 選考ステータスの状態遷移(REQ-006/007・設計書「状態遷移定義」)
 *
 * 7ステータス × 7ステータスの全組み合わせ(49通り)を確かめる
 * - 許可された遷移(8通り):ステータスが変わり、変更履歴が記録される
 * - それ以外(41通り。飛び越し・逆戻り・同じステータス・終端からの遷移):拒否され、何も変わらない
 * - 画面(FormRequest)を通さずに Service を呼んでも、定義外の遷移は拒否される
 *
 * 通知(送信する/しない)の扱いは NotificationTest で確かめる
 */
class StatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 設計書「状態遷移定義」で許可されている遷移
     *
     * 実装(CandidacyService::ALLOWED_TRANSITIONS)を参照せず、設計書から書き写して持つ
     */
    private const ALLOWED = [
        [CandidacyStatus::Screening, CandidacyStatus::FirstInterview],
        [CandidacyStatus::Screening, CandidacyStatus::Rejected],
        [CandidacyStatus::FirstInterview, CandidacyStatus::SecondInterview],
        [CandidacyStatus::FirstInterview, CandidacyStatus::Rejected],
        [CandidacyStatus::SecondInterview, CandidacyStatus::Offer],
        [CandidacyStatus::SecondInterview, CandidacyStatus::Rejected],
        [CandidacyStatus::Offer, CandidacyStatus::OfferAccepted],
        [CandidacyStatus::Offer, CandidacyStatus::OfferDeclined],
    ];

    private User $recruiter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recruiter = User::factory()->recruiter()->create();
    }

    #[DataProvider('allowedTransitionProvider')]
    public function test_allowed_transition_changes_status_and_records_history(
        CandidacyStatus $from,
        CandidacyStatus $to,
    ): void {
        $candidacy = Candidacy::factory()->withStatus($from)->create();

        $response = $this->actingAs($this->recruiter)
            ->patch(route('candidacies.update-status', $candidacy->id), [
                'status' => $to->value,
                'send_notification' => 0,
            ]);

        $response->assertRedirect(route('candidacies.show', $candidacy->id));
        $response->assertSessionHasNoErrors();

        $this->assertSame($to, $candidacy->fresh()->status);
        $this->assertDatabaseHas('candidacy_status_histories', [
            'candidacy_id' => $candidacy->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'changed_by' => $this->recruiter->id,
        ]);
    }

    /**
     * @return array<string, array{CandidacyStatus, CandidacyStatus}>
     */
    public static function allowedTransitionProvider(): array
    {
        $cases = [];

        foreach (self::ALLOWED as [$from, $to]) {
            $cases[$from->name.' to '.$to->name] = [$from, $to];
        }

        return $cases;
    }

    #[DataProvider('disallowedTransitionProvider')]
    public function test_disallowed_transition_is_rejected(CandidacyStatus $from, CandidacyStatus $to): void
    {
        $candidacy = Candidacy::factory()->withStatus($from)->create();

        $response = $this->actingAs($this->recruiter)
            ->from(route('candidacies.show', $candidacy->id))
            ->patch(route('candidacies.update-status', $candidacy->id), [
                'status' => $to->value,
                'send_notification' => 0,
            ]);

        $response->assertRedirect(route('candidacies.show', $candidacy->id));
        $response->assertSessionHasErrors(['status' => 'そのステータスへは変更できません']);

        $this->assertSame($from, $candidacy->fresh()->status);
        $this->assertDatabaseCount('candidacy_status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /**
     * 全組み合わせ(49通り)から、許可された8通りを除いたもの
     *
     * @return array<string, array{CandidacyStatus, CandidacyStatus}>
     */
    public static function disallowedTransitionProvider(): array
    {
        $cases = [];

        foreach (CandidacyStatus::cases() as $from) {
            foreach (CandidacyStatus::cases() as $to) {
                if (in_array([$from, $to], self::ALLOWED, true)) {
                    continue;
                }

                $cases[$from->name.' to '.$to->name] = [$from, $to];
            }
        }

        return $cases;
    }

    /**
     * 画面(FormRequest)を通さない呼び出しでも、Service が定義外の遷移を拒否する(二重の防御)
     */
    public function test_service_rejects_disallowed_transition_without_form_request(): void
    {
        $candidacy = Candidacy::factory()->withStatus(CandidacyStatus::Screening)->create();

        try {
            app(CandidacyService::class)->changeStatus(
                $candidacy,
                CandidacyStatus::Offer,
                $this->recruiter,
                false,
            );
            $this->fail('定義外の遷移なのに ValidationException が投げられなかった');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(CandidacyStatus::Screening, $candidacy->fresh()->status);
        $this->assertDatabaseCount('candidacy_status_histories', 0);
    }
}
