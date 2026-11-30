<?php

namespace Tests\Feature\JobPosting;

use App\Enums\JobPostingStatus;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 求人票の登録・編集の入力チェック(REQ-001/002・設計書「入力チェック定義」StoreJobPostingRequest)
 *
 * - 求人タイトル:必須・150文字以内
 * - 業務内容・応募条件:必須・4000文字以内
 * - 登録と編集で同じルールが効くことを、同じ DataProvider で確かめる
 * - 編集しても、ステータスは変わらない
 *
 * 登録直後のステータス(下書き)と作成者は JobPostingStatusTransitionTest で確かめる
 */
class JobPostingValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $recruiter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recruiter = User::factory()->recruiter()->create();
    }

    #[DataProvider('fieldProvider')]
    public function test_fields_are_validated_on_create(array $overrides, ?array $expectedErrors): void
    {
        $response = $this->actingAs($this->recruiter)
            ->from(route('job-postings.create'))
            ->post(route('job-postings.store'), array_merge($this->validInput(), $overrides));

        if ($expectedErrors === null) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseCount('job_postings', 1);
        } else {
            $response->assertSessionHasErrors($expectedErrors);
            $this->assertDatabaseCount('job_postings', 0);
        }
    }

    #[DataProvider('fieldProvider')]
    public function test_fields_are_validated_on_update(array $overrides, ?array $expectedErrors): void
    {
        $jobPosting = JobPosting::factory()->create(['title' => '元のタイトル']);

        $response = $this->actingAs($this->recruiter)
            ->from(route('job-postings.edit', $jobPosting))
            ->put(route('job-postings.update', $jobPosting), array_merge($this->validInput(), $overrides));

        if ($expectedErrors === null) {
            $response->assertSessionHasNoErrors();
        } else {
            $response->assertSessionHasErrors($expectedErrors);
            $this->assertSame('元のタイトル', $jobPosting->fresh()->title);
        }
    }

    /**
     * [送信する値(指定しない項目は正しい値), 期待するエラー(null なら受け付ける)]
     *
     * @return array<string, array{array<string, mixed>, ?array<string, string>}>
     */
    public static function fieldProvider(): array
    {
        return [
            // 求人タイトル:必須・150文字以内
            'title empty' => [['title' => ''], ['title' => '求人タイトルは必須です']],
            'title of 150 characters' => [['title' => str_repeat('あ', 150)], null],
            'title of 151 characters' => [['title' => str_repeat('あ', 151)], ['title' => '求人タイトルは150文字以内で入力して下さい']],

            // 業務内容・応募条件:必須・4000文字以内
            'description empty' => [['description' => ''], ['description' => '業務内容・応募条件は必須です']],
            'description of 4000 characters' => [['description' => str_repeat('あ', 4000)], null],
            'description of 4001 characters' => [['description' => str_repeat('あ', 4001)], ['description' => '業務内容・応募条件は4000文字以内で入力して下さい']],
        ];
    }

    /**
     * 公開中の求人票を編集しても、内容だけが変わり、ステータスは公開のまま
     */
    public function test_update_changes_content_and_keeps_status(): void
    {
        $jobPosting = JobPosting::factory()->published()->create();

        $this->actingAs($this->recruiter)
            ->put(route('job-postings.update', $jobPosting), [
                'title' => '更新後のタイトル',
                'description' => '更新後の業務内容',
            ])
            ->assertRedirect(route('job-postings.index'));

        $jobPosting->refresh();
        $this->assertSame('更新後のタイトル', $jobPosting->title);
        $this->assertSame('更新後の業務内容', $jobPosting->description);
        $this->assertSame(JobPostingStatus::Published, $jobPosting->status);
    }

    /**
     * @return array<string, string>
     */
    private function validInput(): array
    {
        return [
            'title' => 'バックエンドエンジニア',
            'description' => 'PHP / Laravel を用いた自社サービスの開発',
        ];
    }
}
