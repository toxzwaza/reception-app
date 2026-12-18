<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\LanRelay\LanRelayTestCase;

/**
 * 名刺の AI OCR（Gemini）の読み取り API（reception-1）。
 * Gemini への呼び出しは Http::fake で偽物に差し替え、外へは何も出さない。
 */
class BusinessCardOcrTest extends LanRelayTestCase
{
    private const GEMINI_URL = 'https://gemini.test/v1beta/models/*';

    protected function setUp(): void
    {
        parent::setUp();

        // 土台（LanRelayTestCase）の「どこへ送っても成功」の偽物を外し、この試験の偽物だけを効かせる。
        // 偽物を付け直すまでの間に外へ出ないよう、すぐ「何も返さない偽物」を付ける
        Http::swap(new HttpFactory());
        Http::preventStrayRequests();

        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.endpoint' => 'https://gemini.test/v1beta',
            'services.gemini.ocr_model' => 'gemini-test-model',
            'services.gemini.ocr_timeout' => 10,
        ]);
    }

    private function card(): UploadedFile
    {
        return UploadedFile::fake()->image('business_card.jpg', 1600, 900);
    }

    private function read(?UploadedFile $card = null)
    {
        return $this->postJson(route('other-visitor.business-card.read'), [
            'business_card_image' => $card ?? $this->card(),
        ]);
    }

    private function geminiReply(array $fields, array $usage = []): array
    {
        return [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => json_encode($fields, JSON_UNESCAPED_UNICODE)]]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => $usage + [
                'promptTokenCount' => 1290,
                'candidatesTokenCount' => 80,
                'totalTokenCount' => 1370,
            ],
        ];
    }

    private const SAMPLE = [
        'company_name' => '架空テスト工業株式会社',
        'person_name' => '試験 花子',
        'person_name_kana' => 'しけん はなこ',
        'department' => '営業部',
        'title' => '課長',
        'phone' => '086-000-0000',
        'email' => 'hanako@example.test',
    ];

    public function test_読み取った項目を返し_鍵はヘッダーで送る(): void
    {
        Http::fake([self::GEMINI_URL => Http::response($this->geminiReply(self::SAMPLE))]);

        $this->read()
            ->assertOk()
            ->assertJson(['ok' => true, 'reason' => null, 'fields' => self::SAMPLE]);

        Http::assertSent(function (HttpRequest $request) {
            $body = $request->data();
            $part = $body['contents'][0]['parts'][0]['inlineData'] ?? [];

            return $request->url() === 'https://gemini.test/v1beta/models/gemini-test-model:generateContent'
                && $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && !str_contains($request->url(), 'test-gemini-key')
                && $part['mimeType'] === 'image/jpeg'
                && base64_decode($part['data'], true) !== false
                && $body['generationConfig']['responseMimeType'] === 'application/json';
        });
    }

    public function test_鍵がなければ呼ばずに手入力へ戻す(): void
    {
        config(['services.gemini.api_key' => null]);
        Http::fake();

        $this->read()
            ->assertOk()
            ->assertJson(['ok' => false, 'reason' => 'not_configured', 'fields' => ['company_name' => '', 'person_name' => '']]);

        Http::assertNothingSent();
    }

    public function test_Geminiが失敗したら手入力へ戻す(): void
    {
        Http::fake([self::GEMINI_URL => Http::response(['error' => ['message' => 'internal']], 500)]);

        $this->read()->assertOk()->assertJson(['ok' => false, 'reason' => 'error', 'fields' => ['company_name' => '']]);
    }

    public function test_Geminiの回数制限なら手入力へ戻す(): void
    {
        Http::fake([self::GEMINI_URL => Http::response(['error' => ['message' => 'quota']], 429)]);

        $this->read()->assertOk()->assertJson(['ok' => false, 'reason' => 'busy']);
    }

    public function test_時間切れなら手入力へ戻す(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out after 10000 milliseconds');
        });

        $this->read()->assertOk()->assertJson(['ok' => false, 'reason' => 'timeout', 'fields' => ['person_name' => '']]);
    }

    public function test_呼び出しに時間切れ10秒を付けている(): void
    {
        config(['services.gemini.ocr_timeout' => 10]);
        // 偽物の応答関数に渡る Guzzle の options で、時間切れの設定を確かめる
        $seen = null;
        Http::fake(function (HttpRequest $request, array $options) use (&$seen) {
            $seen = $options['timeout'] ?? null;
            return Http::response($this->geminiReply(self::SAMPLE));
        });
        $this->read()->assertOk();
        $this->assertSame(10, $seen);
    }

    public function test_JSONでない応答は読み取れなかった扱い(): void
    {
        Http::fake([self::GEMINI_URL => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'これは名刺ではありません']]], 'finishReason' => 'STOP']],
        ])]);

        $this->read()->assertOk()->assertJson(['ok' => false, 'reason' => 'unreadable']);
    }

    public function test_読めなかった項目は空で返し_形のおかしい値は捨てる(): void
    {
        Http::fake([self::GEMINI_URL => Http::response($this->geminiReply([
            'company_name' => "  架空テスト工業\n株式会社 ",
            'person_name' => '',
            'person_name_kana' => null,
            'department' => ['営業部'],
            'title' => '',
            'phone' => '電話してください',
            'email' => 'not-an-email',
        ]))]);

        $this->read()->assertOk()->assertExactJson([
            'ok' => true,
            'reason' => null,
            'fields' => [
                'company_name' => '架空テスト工業 株式会社',
                'person_name' => '',
                'person_name_kana' => '',
                'department' => '',
                'title' => '',
                'phone' => '',
                'email' => '',
            ],
        ]);
    }

    public function test_全項目が空なら読み取れなかった扱い(): void
    {
        Http::fake([self::GEMINI_URL => Http::response($this->geminiReply(array_fill_keys(array_keys(self::SAMPLE), '')))]);

        $this->read()->assertOk()->assertJson(['ok' => false, 'reason' => 'unreadable']);
    }

    public function test_画像でないものや大きすぎる画像は受けない(): void
    {
        Http::fake();

        $this->read(UploadedFile::fake()->create('card.pdf', 100, 'application/pdf'))
            ->assertStatus(422)->assertJson(['ok' => false, 'reason' => 'invalid_image']);

        $this->read(UploadedFile::fake()->image('big.jpg')->size(4000))
            ->assertStatus(422)->assertJson(['ok' => false, 'reason' => 'invalid_image']);

        $this->postJson(route('other-visitor.business-card.read'), [])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_短い時間に呼びすぎると止める(): void
    {
        config(['services.gemini.ocr_per_minute' => 2]);
        Http::fake([self::GEMINI_URL => Http::response($this->geminiReply(self::SAMPLE))]);

        $this->read()->assertOk();
        $this->read()->assertOk();
        $this->read()->assertStatus(429);

        Http::assertSentCount(2);
    }

    public function test_ログに画像や読み取った個人情報を出さない(): void
    {
        $logged = [];
        Log::listen(function ($event) use (&$logged) {
            $logged[] = $event->message . ' ' . json_encode($event->context, JSON_UNESCAPED_UNICODE);
        });

        Http::fake([self::GEMINI_URL => Http::response($this->geminiReply(self::SAMPLE))]);
        $this->read()->assertOk();

        Http::fake([self::GEMINI_URL => Http::response(['error' => ['message' => '試験 花子 を含む応答']], 400)]);
        $this->read()->assertOk();

        $all = implode("\n", $logged);
        $this->assertStringContainsString('elapsed_ms', $all);
        $this->assertStringContainsString('total_tokens', $all);
        foreach (self::SAMPLE as $value) {
            $this->assertStringNotContainsString($value, $all);
        }
        $this->assertStringNotContainsString('test-gemini-key', $all);
        $this->assertStringNotContainsString('/9j/', $all); // JPEG の base64 の先頭
    }
}
