<?php

namespace Tests\Feature\Candidacy;

use App\Enums\CandidacyStatus;
use App\Enums\NotificationSendStatus;
use App\Models\Candidacy;
use App\Models\Notification as NotificationRecord;
use App\Models\User;
use App\Notifications\CandidacyStatusChangedNotification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * 選考ステータス変更時のメール通知(REQ-011・設計書 テーブル定義書 notifications)
 *
 * ステータス変更1回につき、通知レコードを1件記録する(送信の有無・成否に関わらず)
 * - 送信する:応募者宛てに、変更者を CC に入れて、変更後のステータスの内容で送る → sent
 * - 送信しない:メールは送らない → skipped
 * - 送信に失敗:ステータス変更は取り消さず、エラーをログに出す → failed
 * - skipped の通知は、送信処理に渡しても送らない(再送時の安全装置)
 */
class StatusChangeNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $recruiter;

    private Candidacy $candidacy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recruiter = User::factory()->recruiter()->create();
        $this->candidacy = Candidacy::factory()->withStatus(CandidacyStatus::Screening)->create();
    }

    public function test_notification_is_sent_to_candidate_with_cc_to_changer(): void
    {
        Notification::fake();

        $this->changeStatus(sendNotification: true)
            ->assertSessionHas('status', fn (string $message) => str_contains($message, '送信しました'));

        Notification::assertSentOnDemand(
            CandidacyStatusChangedNotification::class,
            function (CandidacyStatusChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable) {
                $candidate = $this->candidacy->candidate;
                $mail = $notification->toMail($notifiable);

                return $notifiable->routes['mail'] === [$candidate->email => $candidate->name]
                    && $mail->cc === [[$this->recruiter->email, null]]
                    && $mail->viewData['statusLabel'] === CandidacyStatus::FirstInterview->label();
            },
        );

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'candidacy_id' => $this->candidacy->id,
            'candidacy_status_history_id' => $this->candidacy->statusHistories()->first()->id,
            'send_status' => NotificationSendStatus::Sent->value,
            'cc_email' => $this->recruiter->email,
        ]);
        $this->assertNotNull(NotificationRecord::first()->sent_at);
    }

    public function test_notification_is_recorded_as_skipped_when_not_requested(): void
    {
        Notification::fake();

        $this->changeStatus(sendNotification: false)
            ->assertSessionHas('status', fn (string $message) => str_contains($message, '送信していません'));

        Notification::assertNothingSent();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'candidacy_id' => $this->candidacy->id,
            'send_status' => NotificationSendStatus::Skipped->value,
            'cc_email' => null,
        ]);
        $this->assertNull(NotificationRecord::first()->sent_at);
    }

    /**
     * 送信に失敗しても、ステータス変更は取り消されない
     */
    public function test_send_failure_is_recorded_without_rolling_back_status_change(): void
    {
        Log::spy();
        Notification::shouldReceive('route')
            ->andThrow(new RuntimeException('メールサーバーに接続できません'));

        $this->changeStatus(sendNotification: true)
            ->assertSessionHas('status', fn (string $message) => str_contains($message, '送信に失敗しました'));

        $this->assertSame(CandidacyStatus::FirstInterview, $this->candidacy->fresh()->status);
        $this->assertDatabaseCount('candidacy_status_histories', 1);

        $this->assertDatabaseHas('notifications', [
            'candidacy_id' => $this->candidacy->id,
            'send_status' => NotificationSendStatus::Failed->value,
            'cc_email' => $this->recruiter->email,
        ]);
        $this->assertNull(NotificationRecord::first()->sent_at);

        Log::shouldHaveReceived('error')->once();
    }

    /**
     * 送信しないを選んだ通知は、送信処理に渡しても送らない(誤って再送しないための安全装置)
     */
    public function test_skipped_notification_cannot_be_sent(): void
    {
        $this->changeStatus(sendNotification: false);

        $this->expectException(LogicException::class);

        app(NotificationService::class)->send(NotificationRecord::first());
    }

    /**
     * 書類選考中 → 一次面接 に変更する
     */
    private function changeStatus(bool $sendNotification): TestResponse
    {
        return $this->actingAs($this->recruiter)
            ->patch(route('candidacies.update-status', $this->candidacy->id), [
                'status' => CandidacyStatus::FirstInterview->value,
                'send_notification' => $sendNotification ? 1 : 0,
            ]);
    }
}
