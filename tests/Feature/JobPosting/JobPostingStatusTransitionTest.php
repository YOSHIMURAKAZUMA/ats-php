<?php

namespace Tests\Feature\JobPosting;

use App\Enums\JobPostingStatus;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 求人票ステータスの状態遷移(REQ-001/003・設計書「状態遷移定義」求人票ステータス)
 *
 * - 登録直後のステータスは下書き
 * - 3ステータス × 3ステータスの全組み合わせ(9通り)を確かめる
 *   - 許可された遷移(3通り):ステータスが変わる
 *   - それ以外(6通り。下書き → 募集終了の直行・同じステータス・募集終了からの遷移):拒否され、エラーを表示する
 * - ステータスにない値は受け付けない
 */
class JobPostingStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 設計書「状態遷移定義」で許可されている求人票ステータスの遷移
     *
     * 実装(JobPostingService::ALLOWED_TRANSITIONS)を参照せず、設計書から書き写して持つ
     */
    private const ALLOWED = [
        [JobPostingStatus::Draft, JobPostingStatus::Published],
        [JobPostingStatus::Published, JobPostingStatus::Closed],
        [JobPostingStatus::Published, JobPostingStatus::Draft],
    ];

    private User $recruiter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recruiter = User::factory()->recruiter()->create();
    }

    public function test_job_posting_is_draft_right_after_creation(): void
    {
        $this->actingAs($this->recruiter)
            ->post(route('job-postings.store'), [
                'title' => 'バックエンドエンジニア',
                'description' => 'PHP / Laravel を用いた自社サービスの開発',
            ])
            ->assertRedirect(route('job-postings.index'));

        $this->assertDatabaseHas('job_postings', [
            'title' => 'バックエンドエンジニア',
            'status' => JobPostingStatus::Draft->value,
            'created_by' => $this->recruiter->id,
        ]);
    }

    #[DataProvider('allowedTransitionProvider')]
    public function test_allowed_transition_changes_status(JobPostingStatus $from, JobPostingStatus $to): void
    {
        $jobPosting = JobPosting::factory()->create(['status' => $from]);

        $response = $this->actingAs($this->recruiter)
            ->patch(route('job-postings.updateStatus', $jobPosting), [
                'status' => $to->value,
            ]);

        $response->assertRedirect(route('job-postings.index'));
        $response->assertSessionHasNoErrors();
        $this->assertSame($to, $jobPosting->fresh()->status);
    }

    /**
     * @return array<string, array{JobPostingStatus, JobPostingStatus}>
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
    public function test_disallowed_transition_is_rejected(JobPostingStatus $from, JobPostingStatus $to): void
    {
        $jobPosting = JobPosting::factory()->create(['status' => $from]);

        $response = $this->actingAs($this->recruiter)
            ->from(route('job-postings.index'))
            ->patch(route('job-postings.updateStatus', $jobPosting), [
                'status' => $to->value,
            ]);

        $response->assertRedirect(route('job-postings.index'));
        $response->assertSessionHasErrors([
            'status' => "「{$from->label()}」から「{$to->label()}」への変更はできません。",
        ]);
        $this->assertSame($from, $jobPosting->fresh()->status);
    }

    /**
     * 全組み合わせ(9通り)から、許可された3通りを除いたもの
     *
     * @return array<string, array{JobPostingStatus, JobPostingStatus}>
     */
    public static function disallowedTransitionProvider(): array
    {
        $cases = [];

        foreach (JobPostingStatus::cases() as $from) {
            foreach (JobPostingStatus::cases() as $to) {
                if (in_array([$from, $to], self::ALLOWED, true)) {
                    continue;
                }

                $cases[$from->name.' to '.$to->name] = [$from, $to];
            }
        }

        return $cases;
    }

    public function test_status_value_not_defined_is_rejected(): void
    {
        $jobPosting = JobPosting::factory()->published()->create();

        $response = $this->actingAs($this->recruiter)
            ->from(route('job-postings.index'))
            ->patch(route('job-postings.updateStatus', $jobPosting), [
                'status' => 9,
            ]);

        $response->assertSessionHasErrors('status');
        $this->assertSame(JobPostingStatus::Published, $jobPosting->fresh()->status);
    }
}
