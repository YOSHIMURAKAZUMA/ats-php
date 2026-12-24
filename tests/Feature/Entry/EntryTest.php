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
     * 履歴書は PDF のみ(拡張子と MIME タイプの両方を検証)・5MB 以内(REQ-004・非機能要件)
     */
    #[DataProvider('resumeProvider')]
    public function test_resume_must_be_pdf_within_5mb(
        string $fileName,
        int $kilobytes,
        string $mimeType,
        ?string $expectedError,
    ): void {
        $response = $this->submit([
            'resume' => UploadedFile::fake()->create($fileName, $kilobytes, $mimeType),
        ]);

        if ($expectedError === null) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseCount('candidacies', 1);
        } else {
            $response->assertSessionHasErrors(['resume' => $expectedError]);
            $this->assertDatabaseCount('candidacies', 0);
            $this->assertEmpty(Storage::disk('local')->allFiles());
        }
    }

    /**
     * [ファイル名, サイズ(KB), MIME タイプ(中身の種類), 期待するエラー(null なら受け付ける)]
     *
     * @return array<string, array{string, int, string, ?string}>
     */
    public static function resumeProvider(): array
    {
        $notPdf = '履歴書はPDF形式でアップロードしてください';

        return [
            'pdf' => ['resume.pdf', 100, 'application/pdf', null],
            'pdf of exactly 5MB (5120KB)' => ['resume.pdf', 5120, 'application/pdf', null],
            'pdf over 5MB (5121KB)' => ['resume.pdf', 5121, 'application/pdf', '履歴書は5MB以内でアップロードしてください'],
            'docx' => ['resume.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $notPdf],
            'pdf extension with png content' => ['resume.pdf', 100, 'image/png', $notPdf],
            'exe extension with pdf content' => ['resume.exe', 100, 'application/pdf', $notPdf],
        ];
    }

    /**
     * PHP のアップロード上限(10MB)を超えた履歴書は、PHP が受け取らずに「アップロード失敗」になる。
     * そのときも日本語のメッセージを表示する
     */
    public function test_resume_over_php_upload_limit_shows_message(): void
    {
        // PHP が上限を超えたファイルを受け取らなかったときと同じ状態のファイルを作る
        // - error: UPLOAD_ERR_INI_SIZE … upload_max_filesize を超えたので受け取らなかった、という意味のエラー番号
        // - test: true … テスト用のファイルとして扱う(本当にアップロードされたファイルかの確認をしない)
        // PHP は中身を捨てるので、ファイルは空の一時ファイルでよい
        $resume = new UploadedFile(
            path: tempnam(sys_get_temp_dir(), 'resume'),
            originalName: 'resume.pdf',
            mimeType: 'application/pdf',
            error: UPLOAD_ERR_INI_SIZE,
            test: true,
        );

        $this->submit(['resume' => $resume])
            ->assertSessionHasErrors(['resume' => '履歴書のアップロードに失敗しました。5MB以内のPDFを選んでください']);

        $this->assertDatabaseCount('candidacies', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    #[DataProvider('fieldProvider')]
    public function test_entry_fields_are_validated(array $overrides, ?array $expectedErrors): void
    {
        $response = $this->submit($overrides);

        if ($expectedErrors === null) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseCount('candidacies', 1);
        } else {
            $response->assertSessionHasErrors($expectedErrors);
            $this->assertDatabaseCount('candidacies', 0);
        }
    }

    /**
     * [送信する値(指定しない項目は正しい値), 期待するエラー(null なら受け付ける)]
     *
     * @return array<string, array{array<string, mixed>, ?array<string, string>}>
     */
    public static function fieldProvider(): array
    {
        $phoneFormat = '電話番号は数字とハイフンのみで入力してください';

        return [
            // 履歴書
            'resume missing' => [['resume' => null], ['resume' => '履歴書(PDF)は必須です']],

            // 氏名:必須・100文字以内
            'name empty' => [['name' => ''], ['name' => '氏名は必須です']],
            'name of 100 characters' => [['name' => str_repeat('あ', 100)], null],
            'name of 101 characters' => [['name' => str_repeat('あ', 101)], ['name' => '氏名は100文字以内で入力してください']],

            // メールアドレス:必須・形式・255文字以内
            'email empty' => [['email' => ''], ['email' => 'メールアドレスは必須です']],
            'email without at mark' => [['email' => 'taro.example.com'], ['email' => '有効なメールアドレスを入力してください']],
            'email of 256 characters' => [
                ['email' => str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 59).'.com'],
                ['email' => 'メールアドレスは255文字以内で入力してください'],
            ],

            // 電話番号:任意・20文字以内・数字とハイフンのみ
            'phone empty' => [['phone' => ''], null],
            'phone of digits only' => [['phone' => '09012345678'], null],
            'phone with spaces' => [['phone' => '090 1234 5678'], ['phone' => $phoneFormat]],
            'phone with full-width digits' => [['phone' => '０９０-１２３４-５６７８'], ['phone' => $phoneFormat]],
            'phone of 20 characters' => [['phone' => str_repeat('0', 20)], null],
            'phone of 21 characters' => [['phone' => str_repeat('0', 21)], ['phone' => '電話番号は20文字以内で入力してください']],
        ];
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
