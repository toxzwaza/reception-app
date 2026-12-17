<?php

namespace Tests\Feature;

use App\Models\Visitor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\LanRelay\LanRelayTestCase;

/**
 * アポなし受付で名刺を撮影してから送信する流れ（reception-3）。
 * SQLite メモリDB・Storage::fake・Http::fake で動かし、外へは何も出さない。
 */
class OtherVisitorBusinessCardTest extends LanRelayTestCase
{
    private int $groupId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->groupId = \App\Models\Group::create(['name' => '営業部', 'phone_number' => '000'])->id;
    }

    private function visitorInput(array $extra = []): array
    {
        return array_merge([
            'company_name' => '株式会社テスト',
            'visitor_name' => '試験 太郎',
            'number_of_people' => 1,
            'purpose' => '打ち合わせ',
        ], $extra);
    }

    /** iPad の画面（Inertia）と同じく X-Inertia を付けて部署選択へ進み、画面に渡る visitorData を返す */
    private function selectDepartment(array $input, bool $expectCard): array
    {
        $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('other-visitor.select-department'), $input);

        $response->assertOk();
        $page = $response->json();
        $this->assertSame('OtherVisitor/SelectDepartment', $page['component']);
        $this->assertSame($expectCard, $page['props']['hasBusinessCard']);
        $this->assertArrayNotHasKey('business_card_image', $page['props']['visitorData']);

        return $page['props']['visitorData'];
    }

    public function test_名刺ありで部署選択から送信できる(): void
    {
        $card = UploadedFile::fake()->image('business_card.jpg', 600, 360);

        $visitorData = $this->selectDepartment($this->visitorInput(['business_card_image' => $card]), true);

        // 画面（SelectDepartment.vue）は受け取った visitorData をそのまま送り返す
        $this->post(route('other-visitor.store'), array_merge($visitorData, [
            'group_id' => $this->groupId,
            'terminal' => 1,
        ]))->assertOk()->assertSessionHasNoErrors();

        $visitor = Visitor::firstOrFail();
        $this->assertNotNull($visitor->business_card_image);
        $this->assertStringStartsWith('business_cards/', $visitor->business_card_image);
        $this->assertStringNotContainsString('/tmp/', $visitor->business_card_image);
        Storage::disk('public')->assertExists($visitor->business_card_image);
        $this->assertSame([], Storage::disk('public')->files('business_cards/tmp'));
    }

    public function test_古い画面が名刺を空のオブジェクトで送り返しても受付できる(): void
    {
        // 修正前の画面は、部署選択で受け取った名刺（JSON にすると {}）を確定時にそのまま送り返していた。
        // それが検証で弾かれ、POST 専用の部署選択へ戻されて 405 になっていた。
        $this->post(route('other-visitor.store'), array_merge($this->visitorInput(), [
            'business_card_image' => [],
            'group_id' => $this->groupId,
        ]))->assertOk()->assertSessionHasNoErrors();

        $this->assertSame(1, Visitor::count());
    }

    public function test_名刺を撮り直さずに入力し直すと前の名刺は使わない(): void
    {
        $card = UploadedFile::fake()->image('business_card.jpg', 600, 360);
        $this->selectDepartment($this->visitorInput(['business_card_image' => $card]), true);

        // 戻って名刺なしで入力し直す
        $visitorData = $this->selectDepartment($this->visitorInput(), false);
        $this->post(route('other-visitor.store'), array_merge($visitorData, ['group_id' => $this->groupId]))->assertOk();

        $this->assertNull(Visitor::firstOrFail()->business_card_image);
        $this->assertSame([], Storage::disk('public')->allFiles('business_cards'));
    }

    public function test_画像でないファイルは名刺なしとして受付を続ける(): void
    {
        $notImage = UploadedFile::fake()->create('card.pdf', 10, 'application/pdf');
        $visitorData = $this->selectDepartment($this->visitorInput(['business_card_image' => $notImage]), false);

        $this->post(route('other-visitor.store'), array_merge($visitorData, ['group_id' => $this->groupId]))->assertOk();
        $this->assertNull(Visitor::firstOrFail()->business_card_image);
    }

    public function test_名刺なしでも送信できる(): void
    {
        $visitorData = $this->selectDepartment($this->visitorInput(), false);

        $this->post(route('other-visitor.store'), array_merge($visitorData, [
            'group_id' => $this->groupId,
        ]))->assertOk();

        $this->assertNull(Visitor::firstOrFail()->business_card_image);
    }
}
