<?php

namespace App\Http\Controllers;

use App\Models\Visitor;
use App\Models\StaffMember;
use App\Services\BusinessCardOcrService;
use App\Services\LanRelay\LanRelayEventRecorder;
use App\Services\TeamsNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use App\Models\Group;

class OtherVisitorController extends Controller
{
    protected $teamsNotification;

    public function __construct(TeamsNotificationService $teamsNotification)
    {
        $this->teamsNotification = $teamsNotification;
    }
    // 訪問者情報入力画面
    public function create(): Response
    {
        return Inertia::render('OtherVisitor/Create');
    }

    // 名刺の読み取り（Gemini）。画面は結果を入力欄に入れるだけで、失敗しても手入力で続ける。
    // 画像はここでは保存しない（受付の確定時に部署選択から送られた分だけを保存する）。
    public function readBusinessCard(Request $request, BusinessCardOcrService $ocr): JsonResponse
    {
        $validator = validator($request->all(), [
            // 画面は長辺 1600px・JPEG 0.85 に縮めて送る（数百KB）。それより大きいものは受けない
            'business_card_image' => 'required|file|mimes:jpg,jpeg,png,webp|max:' . self::OCR_MAX_KB,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'reason' => 'invalid_image',
                'fields' => (object) [],
            ], 422);
        }

        $file = $request->file('business_card_image');
        $mime = $file->getMimeType() ?: 'image/jpeg';

        return response()->json($ocr->read((string) file_get_contents($file->getRealPath()), $mime));
    }

    private const OCR_MAX_KB = 3072;

    // 名刺画像を部署選択から保存までの間だけ預けるセッションのキーと置き場所
    private const CARD_SESSION_KEY = 'other_visitor.business_card_path';
    private const CARD_TMP_DIR = 'business_cards/tmp';

    // 部署選択画面
    public function selectDepartment(Request $request): Response
    {
        $validated = $request->validate([
            'company_name' => 'required|string|max:255',
            'visitor_name' => 'required|string|max:255',
            'number_of_people' => 'required|integer|min:1',
            'purpose' => 'required|string',
        ]);

        // 名刺画像はファイルのまま画面へ渡せない（{} になり、確定時に検証で弾かれて 405 になっていた）ので、
        // 一時保存してパスをセッションに預け、保存（store）のときに取り出す。
        // 名刺が読めなくても受付自体は止めない。
        $this->forgetPendingCard($request);
        $hasCard = $this->holdPendingCard($request, $request->file('business_card_image'));

        // 部署一覧を取得
        $groups = $this->getGroups();

        return Inertia::render('OtherVisitor/SelectDepartment', [
            'visitorData' => $validated,
            'hasBusinessCard' => $hasCard,
            'departments' => $groups,
        ]);
    }

    // 訪問者情報の保存
    public function store(Request $request)
    {
        $validated = $request->validate([
            'company_name' => 'required|string|max:255',
            'visitor_name' => 'required|string|max:255',
            'number_of_people' => 'required|integer|min:1',
            'purpose' => 'required|string',
            'group_id' => 'required|integer',
        ]);

        // 名刺画像の保存（部署選択の時に預けたもの）
        $businessCardPath = $this->takePendingCard($request);

        // 訪問者情報を保存
        $visitor = Visitor::create([
            'company_name' => $validated['company_name'],
            'visitor_name' => $validated['visitor_name'],
            'number_of_people' => $validated['number_of_people'],
            'purpose' => $validated['purpose'],
            'group_id' => $validated['group_id'],
            'staff_member_id' => null, // その他の訪問者は特定のスタッフメンバーを持たない
            'business_card_image' => $businessCardPath,
            'visitor_type' => 'other',
            'check_in_time' => now(),
        ]);

        // 受付横断連携：来客イベントを1件記録（Teams送信より前。ディスプレイに会社名・来訪者名・人数を出す）
        app(LanRelayEventRecorder::class)->recordWalkIn(
            $request,
            $validated['company_name'],
            $validated['group_id'],
            $validated['visitor_name'],
            $validated['number_of_people']
        );

        // 選択部署へTeams通知を送信
        $this->teamsNotification->notifyDepartmentVisitor($visitor->toArray(), $validated['group_id']);

        // 選択された部署の情報を取得
        $group = Group::find($validated['group_id']);

        return Inertia::render('OtherVisitor/Complete', [
            'visitorInfo' => $visitor,
            'groupInfo' => $group,
        ]);
    }

    // 名刺画像を一時保存してセッションに預ける。預けられたら true
    private function holdPendingCard(Request $request, $file): bool
    {
        if (!$file instanceof UploadedFile) {
            return false;
        }

        $isImage = $file->isValid()
            && in_array(strtolower((string) $file->guessExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic'], true)
            && $file->getSize() <= 5 * 1024 * 1024;

        if (!$isImage) {
            Log::warning('アポなし受付: 名刺画像を受け取れなかったため名刺なしで進めます', [
                'upload_error' => $file->getError(),
                'size' => $file->getSize(),
            ]);
            return false;
        }

        $path = $file->store(self::CARD_TMP_DIR, 'public');
        if (!$path) {
            return false;
        }

        $request->session()->put(self::CARD_SESSION_KEY, $path);
        return true;
    }

    // 預けた名刺画像を本保存して、そのパスを返す（なければ null）
    private function takePendingCard(Request $request): ?string
    {
        $tmpPath = $request->session()->pull(self::CARD_SESSION_KEY);
        if (!is_string($tmpPath) || !str_starts_with($tmpPath, self::CARD_TMP_DIR . '/')) {
            return null;
        }

        $disk = Storage::disk('public');
        if (!$disk->exists($tmpPath)) {
            return null;
        }

        $path = 'business_cards/' . basename($tmpPath);
        return $disk->move($tmpPath, $path) ? $path : null;
    }

    // 前回預けたまま使われなかった名刺画像を片付ける
    private function forgetPendingCard(Request $request): void
    {
        $tmpPath = $request->session()->pull(self::CARD_SESSION_KEY);
        if (is_string($tmpPath) && str_starts_with($tmpPath, self::CARD_TMP_DIR . '/')) {
            Storage::disk('public')->delete($tmpPath);
        }
    }

    // 部署一覧を取得
    private function getGroups(): array
    {
        // TODO: 実際のデータベースから取得

        $groups = Group::select('id', 'name')->where('phone_number', "!=" , null )->get();

        return $groups->toArray();

        // return [
        //     ['id' => 1, 'name' => '営業部'],
        //     ['id' => 2, 'name' => '総務部'],
        //     ['id' => 3, 'name' => '経理部'],
        //     ['id' => 4, 'name' => '人事部'],
        //     ['id' => 5, 'name' => '開発部'],
        //     ['id' => 6, 'name' => 'マーケティング部'],
        // ];
    }

}

