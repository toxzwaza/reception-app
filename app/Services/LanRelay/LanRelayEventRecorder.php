<?php

namespace App\Services\LanRelay;

use App\Models\Appointment;
use App\Models\Group;
use App\Models\LanRelayEvent;
use App\Models\ReceptionTerminal;
use App\Models\ScheduleEvent;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 来客イベントの記録（受付横断連携 §6.2）。
 *
 * 受付の4経路（QR・受付番号・本日の予定・アポなし・面接）で、受付データ保存の直後・
 * Teams送信の前に1回だけ呼ぶ。通知設定の有無とは無関係に1操作=1件を記録する。
 * 記録に失敗しても受付本体は止めない（例外はログに残して null を返す）。
 *
 * ディスプレイに出す文字（message）は「ラベル：値」を「／」でつないだ1行（buildMessage）。
 *   アポあり：ご来客（アポイントあり）予定：{予定名}／担当：{担当者}／場所：{場所}
 *   アポなし：ご来客（アポイントなし）会社：{会社名}／名前：{来訪者名}／人数：{N}名
 *   面接　　：面接の方がご来社されました
 * 事務所ディスプレイの js/app.js（parseVisitorMessage）がこの書式で分解する。変えるときは両方を直す。
 */
class LanRelayEventRecorder
{
    /** 端末番号を受け取るリクエストのキー（ボディ or クエリ）とヘッダ */
    public const INPUT_KEY = 'terminal';
    public const HEADER = 'X-Reception-Terminal';

    /** 既定カメラを保存する Setting のキー */
    public const DEFAULT_CAMERA_SETTING = 'lan_relay_default_camera';

    public const CHIME_VOLUME_SETTING = 'lan_relay_chime_volume';

    /** 管理画面からのテスト送信で表示文字の先頭に付ける印 */
    public const TEST_PREFIX = '【テスト】';

    /** 表示文字の項目の区切り（値に含まれる「／」は半角の「/」に置き換える） */
    public const SEPARATOR = '／';

    /** 面接の表示文字 */
    public const INTERVIEW_MESSAGE = '面接の方がご来社されました';

    /** 60文字に収まらないとき、項目をこの文字数（＋「…」）までは縮めてよい */
    private const MIN_FIELD_LENGTH = 6;

    /** 番号なし（未設定・不正値）の端末をまとめて扱う単位 */
    private const NO_TERMINAL_KEY = 'none';

    /**
     * アポイントあり（QR・受付番号）：予定名＝アポイントの用件、担当＝担当者、
     * 場所＝このアポイントにひも付く予定（本日分を優先）の施設名
     */
    public function recordAppointment(Request $request, $appointmentId): ?LanRelayEvent
    {
        return $this->record($request, LanRelayEvent::TYPE_APPOINTMENT, function () use ($appointmentId) {
            $appointment = Appointment::with('staffMember')->find($appointmentId);
            $schedule = $appointment
                ? ScheduleEvent::with('facility')
                    ->where('appointment_id', $appointment->id)
                    ->orderByRaw('CASE WHEN date = ? THEN 0 ELSE 1 END', [now()->toDateString()])
                    ->orderByDesc('date')
                    ->first()
                : null;

            return [
                'title' => self::clean($appointment->purpose ?? null) ?: ($schedule ? self::scheduleSubject($schedule) : null),
                'staff' => $appointment->staffMember->name ?? null,
                'place' => $schedule->facility->name ?? null,
                'company' => $appointment->company_name ?? null,
            ];
        });
    }

    /**
     * アポイントあり（本日の予定から到着通知）：予定名＝予定の件名（主催者名の括弧を外す）、
     * 場所＝施設（会議室）名、担当＝ひも付くアポイントの担当者。無ければ主催者・参加者のうち
     * 社員（users のメールで引けた人）の名前。主催者名（会議室名になることがある）はそのまま使わない
     */
    public function recordScheduleArrival(Request $request, ScheduleEvent $scheduleEvent): ?LanRelayEvent
    {
        return $this->record($request, LanRelayEvent::TYPE_APPOINTMENT, function () use ($scheduleEvent) {
            $appointment = $scheduleEvent->appointment_id
                ? Appointment::with('staffMember')->find($scheduleEvent->appointment_id)
                : null;

            return [
                'title' => self::scheduleSubject($scheduleEvent),
                'staff' => ($appointment->staffMember->name ?? null) ?: self::internalAttendeeNames($scheduleEvent),
                'place' => $scheduleEvent->facility->name ?? null,
                'company' => $appointment->company_name ?? null,
            ];
        });
    }

    /**
     * アポイントなし：入力された会社名・来訪者名・人数で記録（staff_name 列には選択部署名を残す）
     */
    public function recordWalkIn(Request $request, ?string $companyName, $groupId, ?string $visitorName = null, $numberOfPeople = null): ?LanRelayEvent
    {
        return $this->record($request, LanRelayEvent::TYPE_WALK_IN, function () use ($companyName, $groupId, $visitorName, $numberOfPeople) {
            return [
                'company' => $companyName,
                'visitor' => $visitorName,
                'people' => $numberOfPeople,
                'staff' => Group::find($groupId)->name ?? null,
            ];
        });
    }

    /**
     * 面接：会社名・氏名とも記録しない
     */
    public function recordInterview(Request $request): ?LanRelayEvent
    {
        return $this->record($request, LanRelayEvent::TYPE_INTERVIEW, fn () => []);
    }

    /**
     * 管理画面からのテスト送信：表示文字の先頭に【テスト】を付けて記録する。
     * 頻度制限・面接2分抑止は掛けない（端末が無効なら実際の受付と同じく抑止）。Teams には送らない。
     *
     * @param  array{title?:?string,staff?:?string,place?:?string,company?:?string,visitor?:?string,people?:int|string|null}  $fields
     */
    public function recordTest(string $type, ?int $terminal, array $fields): LanRelayEvent
    {
        $registered = $terminal === null
            ? null
            : ReceptionTerminal::where('number', $terminal)->first();

        return $this->create(
            [
                'type' => $type,
                'terminal' => $terminal,
                'camera' => $registered !== null ? $registered->camera_src : self::defaultCamera(),
                'message' => self::buildMessage($type, $fields, self::TEST_PREFIX),
            ] + self::nameColumns($type, $fields),
            $registered !== null && !$registered->enabled ? LanRelayEvent::REASON_TERMINAL_DISABLED : null
        );
    }

    /**
     * リクエストから端末番号（1〜99）を取り出す。未設定・不正な値は null。
     */
    public static function terminalFromRequest(Request $request): ?int
    {
        $raw = $request->input(self::INPUT_KEY, $request->header(self::HEADER));
        if (is_int($raw)) {
            $raw = (string) $raw;
        }
        if (!is_string($raw) || !preg_match('/^[0-9]{1,2}$/', $raw)) {
            return null;
        }
        $number = (int) $raw;

        return ($number >= 1 && $number <= 99) ? $number : null;
    }

    /**
     * チャイム音量（0〜100）。管理画面で保存した値、無ければ config の値
     */
    public static function chimeVolume(): int
    {
        try {
            $saved = Setting::get(self::CHIME_VOLUME_SETTING);
        } catch (\Throwable $e) {
            $saved = null;
        }
        $volume = is_numeric($saved) ? (int) $saved : (int) config('lan_relay.chime_volume', 60);

        return max(0, min(100, $volume));
    }

    /**
     * 既定カメラ（管理画面の設定 → config の順。許可リスト外なら config 値）
     */
    public static function defaultCamera(): string
    {
        $configured = (string) config('lan_relay.default_camera', 'nvr3');
        try {
            $saved = Setting::get(self::DEFAULT_CAMERA_SETTING);
        } catch (\Throwable $e) {
            $saved = null;
        }

        return (is_string($saved) && array_key_exists($saved, config('lan_relay.cameras', [])))
            ? $saved
            : $configured;
    }

    /**
     * ディスプレイに重ねる文字（1行・60文字以内）。
     *
     *   アポあり：ご来客（アポイントあり）予定：…／担当：…／場所：…
     *   アポなし：ご来客（アポイントなし）会社：…／名前：…／人数：N名
     *   面接　　：面接の方がご来社されました
     *
     * 値が空の項目はラベルごと出さない。60文字を超えるときは
     *   アポあり：予定 → 場所 → 担当 の順、アポなし：会社 → 名前 の順に
     *   後ろを「…」にして縮める（6文字までは残す。人数は縮めない）。
     * それでも超えるときは末尾で切る。$prefix（【テスト】）も60文字に含める。
     *
     * @param  array{title?:?string,staff?:?string,place?:?string,company?:?string,visitor?:?string,people?:int|string|null}  $fields
     */
    public static function buildMessage(string $type, array $fields, string $prefix = ''): string
    {
        $max = (int) config('lan_relay.message_max_length', 60);

        if ($type === LanRelayEvent::TYPE_INTERVIEW) {
            return self::truncate($prefix . self::INTERVIEW_MESSAGE, $max);
        }

        $value = fn (string $key) => str_replace(self::SEPARATOR, '/', self::clean(isset($fields[$key]) ? (string) $fields[$key] : null));

        if ($type === LanRelayEvent::TYPE_WALK_IN) {
            $head = 'ご来客（アポイントなし）';
            $people = self::people($fields['people'] ?? null);
            // [ラベル, 値, 縮める順（null は縮めない）]
            $items = [
                ['会社', $value('company'), 1],
                ['名前', $value('visitor'), 2],
                ['人数', $people !== null ? $people . '名' : '', null],
            ];
        } else {
            $head = 'ご来客（アポイントあり）';
            $items = [
                ['予定', $value('title'), 1],
                ['担当', $value('staff'), 3],
                ['場所', $value('place'), 2],
            ];
        }
        $items = array_values(array_filter($items, fn ($item) => $item[1] !== ''));

        // $items は縮めるたびに書き換えるので、引数で受け取って組み立てる（fn は値を写して閉じ込めるため）
        $compose = fn (array $items) => $prefix . $head . implode(self::SEPARATOR, array_map(
            fn ($item) => $item[0] . '：' . $item[1],
            $items
        ));

        $order = array_keys(array_filter($items, fn ($item) => $item[2] !== null));
        usort($order, fn ($a, $b) => $items[$a][2] <=> $items[$b][2]);

        foreach ($order as $index) {
            $over = self::jsLength($compose($items)) - $max;
            if ($over <= 0) {
                break;
            }
            $text = $items[$index][1];
            $length = mb_strlen($text);
            if ($length <= self::MIN_FIELD_LENGTH) {
                continue;
            }
            // 「…」の1文字ぶんも含めて削る（絵文字などは下の while で調整）
            $keep = max(self::MIN_FIELD_LENGTH, $length - $over - 1);
            $items[$index][1] = mb_substr($text, 0, $keep) . '…';
            while (self::jsLength($compose($items)) > $max && $keep > self::MIN_FIELD_LENGTH) {
                $keep--;
                $items[$index][1] = mb_substr($text, 0, $keep) . '…';
            }
        }

        return self::truncate($compose($items), $max);
    }

    /**
     * 予定の件名。title は同期時に「件名（主催者名）」の形で保存されるので、末尾の主催者名の括弧を外す
     */
    public static function scheduleSubject(ScheduleEvent $scheduleEvent): ?string
    {
        $title = self::clean($scheduleEvent->title);
        $organizer = self::clean($scheduleEvent->organizer_name);
        $suffix = '（' . $organizer . '）';
        if ($organizer !== '' && mb_strlen($title) > mb_strlen($suffix) && str_ends_with($title, $suffix)) {
            $title = trim(mb_substr($title, 0, mb_strlen($title) - mb_strlen($suffix)));
        }

        return $title === '' ? null : $title;
    }

    /**
     * 予定の主催者・参加者のうち社員（users にメールがある人）の名前。
     * 主催者 → 参加者の順で、2人目以降は「ほかN名」にまとめる。会議室などは users に無いので出ない
     */
    public static function internalAttendeeNames(ScheduleEvent $scheduleEvent): ?string
    {
        $emails = [];
        foreach (array_merge([$scheduleEvent->organizer_email], (array) ($scheduleEvent->attendee_emails ?? [])) as $email) {
            if (is_string($email) && trim($email) !== '') {
                $emails[] = strtolower(trim($email));
            }
        }
        $emails = array_values(array_unique($emails));
        if ($emails === []) {
            return null;
        }

        $users = User::whereIn(DB::raw('LOWER(email)'), $emails)->get(['name', 'email']);
        $names = [];
        foreach ($emails as $email) {
            $user = $users->first(fn (User $u) => strtolower((string) $u->email) === $email);
            $name = $user ? self::clean($user->name) : '';
            if ($name !== '' && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        if ($names === []) {
            return null;
        }

        return $names[0] . (count($names) > 1 ? ' ほか' . (count($names) - 1) . '名' : '');
    }

    /**
     * @param  callable():array  $resolveFields  表示用の項目（buildMessage の $fields）
     */
    private function record(Request $request, string $type, callable $resolveFields): ?LanRelayEvent
    {
        try {
            $fields = $resolveFields();
            $terminal = self::terminalFromRequest($request);
            $terminalKey = $terminal === null ? self::NO_TERMINAL_KEY : (string) $terminal;

            $registered = $terminal === null
                ? null
                : ReceptionTerminal::where('number', $terminal)->first();

            $disabled = $registered !== null && !$registered->enabled;
            $camera = $registered !== null ? $registered->camera_src : self::defaultCamera();

            // 頻度制限：同じ端末単位で 10秒に3回まで（超えた分は記録するが抑止＝鳴らさない）
            $rateLimited = !$disabled && $this->hitRateLimit($terminalKey);

            $attributes = [
                'type' => $type,
                'terminal' => $terminal,
                'camera' => $camera,
                'message' => self::buildMessage($type, $fields),
            ] + self::nameColumns($type, $fields);

            if ($disabled) {
                return $this->create($attributes, LanRelayEvent::REASON_TERMINAL_DISABLED);
            }

            if ($type === LanRelayEvent::TYPE_INTERVIEW) {
                return $this->createInterview($attributes, $terminalKey, $rateLimited);
            }

            return $this->create($attributes, $rateLimited ? LanRelayEvent::REASON_RATE_LIMITED : null);
        } catch (\Throwable $e) {
            Log::error('来客イベントの記録に失敗しました（受付処理は継続）', [
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 管理画面の一覧用に残す列（会社名・担当者名。アポなしの staff_name は部署名。面接は残さない）
     */
    private static function nameColumns(string $type, array $fields): array
    {
        $isInterview = $type === LanRelayEvent::TYPE_INTERVIEW;

        return [
            'company_name' => $isInterview ? null : self::nullIfEmpty(isset($fields['company']) ? (string) $fields['company'] : null),
            'staff_name' => $isInterview ? null : self::nullIfEmpty(isset($fields['staff']) ? (string) $fields['staff'] : null),
        ];
    }

    /**
     * 面接：同じ端末単位で最後に鳴らした面接から2分以内なら抑止。
     * 端末単位のロック行を SELECT ... FOR UPDATE で取り、判定と記録を直列化する
     * （同時押しでも抑止しないイベントは1件だけ）。
     */
    private function createInterview(array $attributes, string $terminalKey, bool $rateLimited): LanRelayEvent
    {
        DB::table('lan_relay_cooldowns')->insertOrIgnore([
            'terminal_key' => $terminalKey,
            'last_fired_at' => null,
        ]);

        return DB::transaction(function () use ($attributes, $terminalKey, $rateLimited) {
            $lock = DB::table('lan_relay_cooldowns')
                ->where('terminal_key', $terminalKey)
                ->lockForUpdate()
                ->first();

            $now = now();
            $cooldown = (int) config('lan_relay.interview_cooldown_seconds', 120);
            $inCooldown = $lock !== null
                && $lock->last_fired_at !== null
                && $now->lt(Carbon::parse($lock->last_fired_at)->addSeconds($cooldown));

            if ($inCooldown) {
                return $this->create($attributes, LanRelayEvent::REASON_INTERVIEW_COOLDOWN, $now);
            }
            if ($rateLimited) {
                return $this->create($attributes, LanRelayEvent::REASON_RATE_LIMITED, $now);
            }

            DB::table('lan_relay_cooldowns')
                ->where('terminal_key', $terminalKey)
                ->update(['last_fired_at' => $now->format('Y-m-d H:i:s.v')]);

            return $this->create($attributes, null, $now);
        });
    }

    private function create(array $attributes, ?string $suppressReason, $occurredAt = null): LanRelayEvent
    {
        return LanRelayEvent::create($attributes + [
            'occurred_at' => $occurredAt ?? now(),
            'suppressed' => $suppressReason !== null,
            'suppress_reason' => $suppressReason,
        ]);
    }

    /**
     * 頻度制限のカウントを1つ進め、上限を超えていれば true
     */
    private function hitRateLimit(string $terminalKey): bool
    {
        $key = 'lan-relay:terminal:' . $terminalKey;
        $max = (int) config('lan_relay.rate_limit.attempts', 3);
        $decay = (int) config('lan_relay.rate_limit.decay_seconds', 10);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return true;
        }
        RateLimiter::hit($key, $decay);

        return false;
    }

    /**
     * 人数（1以上の整数）。それ以外は null（表示しない）
     */
    private static function people($value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if (is_int($value) || (is_string($value) && preg_match('/^[0-9]{1,4}$/', $value))) {
            $number = (int) $value;

            return $number >= 1 ? $number : null;
        }

        return null;
    }

    private static function clean(?string $value): string
    {
        // 改行・制御文字を空白にして前後を詰める（帯は1行表示）
        return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value) ?? '');
    }

    private static function nullIfEmpty(?string $value): ?string
    {
        $value = self::clean($value);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    /**
     * ディスプレイ側（JS）の length と同じ数え方（UTF-16 の長さ。絵文字等は2）
     */
    private static function jsLength(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /**
     * 最大文字数に切り詰める。ディスプレイ側（JS）の length でも超えないよう
     * UTF-16 の長さ（絵文字等は2）でも上限以内にする。
     */
    private static function truncate(string $text, int $max): string
    {
        $text = mb_substr($text, 0, $max);
        while ($text !== '' && self::jsLength($text) > $max) {
            $text = mb_substr($text, 0, mb_strlen($text) - 1);
        }

        return $text;
    }
}
