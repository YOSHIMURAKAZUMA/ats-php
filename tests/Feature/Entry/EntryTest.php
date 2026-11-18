<?php

namespace Tests\Feature\Entry;

use App\Enums\CandidacyStatus;
use App\Enums\JobPostingStatus;
use App\Models\Candidacy;
use App\Models\JobPosting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 応募エントリー(REQ-004・REQ-015/016・設計書「入力チェック定義」StoreEntryRequest)
 *
 * - 公開中の求人に応募すると、応募者・応募・履歴書が保存される。初期ステータスは書類選考中
 * - 下書き・募集終了の求人には応募できない(フォーム・送信とも 404。何も保存されない)
 * - 同じ求人 × 同じメールアドレスの応募は重複として拒否する(大文字・小文字の違いも同じとみなす)
 *   別の求人であれば、同じメールアドレスで応募できる
 */
class EntryTest extends TestCase
{
    use RefreshDatabase;

    private JobPosting $jobPosting;

    protected function setUp(): void
    {
        parent::setUp();

        // 履歴書の保存先を、テスト用の一時的なディスクに差し替える
        Storage::fake('local');

        $this->jobPosting = JobPosting::factory()->published()->create();
    }

    public function test_entry_is_saved_with_screening_status(): void
    {
        $this->submit()
            ->assertRedirect(route('public.entries.complete', $this->jobPosting->id));

        $this->assertDatabaseHas('candidates', [
            'name' => '山田 太郎',
            'email' => 'taro@example.com',
            'phone' => '090-1234-5678',
        ]);

        $candidacy = Candidacy::first();
        $this->assertSame($this->jobPosting->id, $candidacy->job_posting_id);
        $this->assertSame(CandidacyStatus::Screening, $candidacy->status);
        Storage::disk('local')->assertExists($candidacy->resume_path);
    }

    /**
     * 公開中でない求人には、フォームを開くことも送信することもできない
     */
    #[DataProvider('unpublishedStatusProvider')]
    public function test_cannot_apply_to_unpublished_job_posting(JobPostingStatus $status): void
    {
        $jobPosting = JobPosting::factory()->create(['status' => $status]);

        $this->get(route('public.entries.create', $jobPosting->id))->assertNotFound();
        $this->submit([], $jobPosting)->assertNotFound();

        $this->assertDatabaseCount('candidacies', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    /**
     * @return array<string, array{JobPostingStatus}>
     */
    public static function unpublishedStatusProvider(): array
    {
        return [
            'draft' => [JobPostingStatus::Draft],
            'closed' => [JobPostingStatus::Closed],
        ];
    }

    public function test_duplicate_entry_to_same_job_posting_is_rejected(): void
    {
        $this->submit();

        $this->submit()
            ->assertSessionHasErrors(['email' => '既にこの求人へ応募済みです']);

        $this->assertDatabaseCount('candidacies', 1);
    }

    /**
     * メールアドレスの大文字・小文字が違っても、同じ人の重複応募とみなす
     */
    public function test_duplicate_check_ignores_email_case(): void
    {
        $this->submit(['email' => 'taro@example.com']);

        $this->submit(['email' => 'Taro@Example.COM'])
            ->assertSessionHasErrors(['email' => '既にこの求人へ応募済みです']);

        $this->assertDatabaseCount('candidacies', 1);
    }

    public function test_same_email_can_apply_to_another_job_posting(): void
    {
        $anotherJobPosting = JobPosting::factory()->published()->create();

        $this->submit();
        $this->submit([], $anotherJobPosting)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('public.entries.complete', $anotherJobPosting->id));

        $this->assertDatabaseCount('candidacies', 2);
    }

    /**
     * 応募フォームから送信する。指定しなかった項目は、正しい値で補う
     *
     * @param  array<string, mixed>  $overrides
     */
    private function submit(array $overrides = [], ?JobPosting $jobPosting = null): TestResponse
    {
        $jobPosting ??= $this->jobPosting;

        return $this->from(route('public.entries.create', $jobPosting->id))
            ->post(route('public.entries.store', $jobPosting->id), array_merge([
                'name' => '山田 太郎',
                'email' => 'taro@example.com',
                'phone' => '090-1234-5678',
                'resume' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
            ], $overrides));
    }
}
