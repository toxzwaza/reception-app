<?php

use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\AppointmentController as AdminAppointmentController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DepartmentController as AdminDepartmentController;
use App\Http\Controllers\Admin\FacilityController as AdminFacilityController;
use App\Http\Controllers\Admin\FacilityReservationController as AdminFacilityReservationController;
use App\Http\Controllers\Admin\NotificationSettingController;
use App\Http\Controllers\Admin\PickupRequestController as AdminPickupRequestController;
use App\Http\Controllers\Admin\ProjectGroupController as AdminProjectGroupController;
use App\Http\Controllers\Admin\ReceptionTerminalController as AdminReceptionTerminalController;
use App\Http\Controllers\Admin\ScreenPatternController as AdminScreenPatternController;
use App\Http\Controllers\Admin\StaffMemberController;
use App\Http\Controllers\Admin\StaffPhoneController as AdminStaffPhoneController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryPickupController;
use App\Http\Controllers\DepartmentCallController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\OtherVisitorController;
use App\Http\Controllers\PickupController;
use App\Http\Controllers\TwilioTestController;
use App\Http\Controllers\TwilioVoiceController;
use App\Http\Controllers\VisitorController;
use App\Http\Controllers\FacilityTimelineController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\TimeClockController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/facility-timeline', [FacilityTimelineController::class, 'index'])->name('facility-timeline');

// 出退勤打刻（タブレット・管理画面とは独立したパス。ログインはページ内で行う）
Route::get('/timeclock', [TimeClockController::class, 'index'])->name('timeclock');
Route::get('/timeclock/status', [TimeClockController::class, 'status'])->name('timeclock.status');

// 認証ルート
require __DIR__.'/auth.php';

// localStorage認証用ルート（APIルートに移動済み）

// 管理画面（認証必須）
Route::middleware(['localstorage.auth'])->prefix('admin')->name('admin.')->group(function () {
    // ダッシュボード
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    
    // 事前アポイント管理
    Route::resource('appointments', AdminAppointmentController::class);
    
    // 施設管理（マスタ）
    Route::resource('facilities', AdminFacilityController::class)->except(['show']);

    // 施設予約管理
    Route::resource('facility-reservations', AdminFacilityReservationController::class);
    
    // プロジェクトグループ管理
    Route::resource('project-groups', AdminProjectGroupController::class);

    // 集荷依頼管理
    Route::get('/pickup-requests/{pickupRequest}/slip', [AdminPickupRequestController::class, 'slip'])->name('pickup-requests.slip');
    Route::resource('pickup-requests', AdminPickupRequestController::class)->except(['show']);

    // 部署電話番号管理（アポなし来訪のTwilio発信先）
    Route::get('/departments', [AdminDepartmentController::class, 'index'])->name('departments.index');
    Route::post('/departments/order', [AdminDepartmentController::class, 'updateOrder'])->name('departments.order');
    Route::get('/departments/{department}/edit', [AdminDepartmentController::class, 'edit'])->name('departments.edit');
    Route::put('/departments/{department}', [AdminDepartmentController::class, 'update'])->name('departments.update');

    // 担当者呼出管理（ヨミ・個人携帯番号。受付の担当者検索呼出で使用）
    Route::get('/staff-phones', [AdminStaffPhoneController::class, 'index'])->name('staff-phones.index');
    Route::get('/staff-phones/{user}/edit', [AdminStaffPhoneController::class, 'edit'])->name('staff-phones.edit');
    Route::post('/staff-phones/{user}/toggle-search', [AdminStaffPhoneController::class, 'toggleSearch'])->name('staff-phones.toggle-search');
    Route::put('/staff-phones/{user}', [AdminStaffPhoneController::class, 'update'])->name('staff-phones.update');
    
    // 施設予約取得API
    Route::get('/facilities/{facility}/schedule', [AdminAppointmentController::class, 'getFacilitySchedule'])->name('facilities.schedule');
    
    // 部署のユーザー取得API
    Route::get('/groups/{group}/users', [AdminAppointmentController::class, 'getUsersByGroup'])->name('groups.users');
    
    // ユーザー予定取得API
    Route::post('/user-schedules', [AdminAppointmentController::class, 'getUserSchedules'])->name('user-schedules.get');

    // ログインユーザーの本日の予定取得API
    Route::get('/my-schedules', [AdminAppointmentController::class, 'getMySchedules'])->name('my-schedules.get');
    
    // 通知設定管理
    Route::resource('staff-members', StaffMemberController::class);
    // Teams 通知のテスト送信（resource より前に定義して resource の {id} に吸収されないようにする）
    Route::post('notification-settings/test-send', [NotificationSettingController::class, 'sendTest'])->name('notification-settings.test-send');
    Route::post('notification-settings/taxi', [NotificationSettingController::class, 'updateTaxi'])->name('notification-settings.taxi');
    Route::post('notification-settings/{notification_setting}/toggle', [NotificationSettingController::class, 'toggle'])->name('notification-settings.toggle');
    Route::resource('notification-settings', NotificationSettingController::class);
    
    // お知らせ管理
    Route::resource('announcements', AdminAnnouncementController::class);
    
    // 納品書・受領書管理
    Route::get('/deliveries', [DeliveryController::class, 'adminIndex'])->name('deliveries.index');
    Route::post('/deliveries', [DeliveryController::class, 'adminStore'])->name('deliveries.store');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'adminShow'])->name('deliveries.show');
    Route::delete('/deliveries/{delivery}', [DeliveryController::class, 'adminDestroy'])->name('deliveries.destroy');
    Route::post('/deliveries/{delivery}/apply-seal', [DeliveryController::class, 'applyDigitalSeal'])->name('deliveries.apply-seal');
    Route::post('/deliveries/{delivery}/rotate-image', [DeliveryController::class, 'rotateImage'])->name('deliveries.rotate-image');
    Route::post('/deliveries/{delivery}/link-order', [DeliveryController::class, 'linkOrder'])->name('deliveries.link-order');
    Route::post('/deliveries/{delivery}/unlink-order', [DeliveryController::class, 'unlinkOrder'])->name('deliveries.unlink-order');
    
    // 集荷伝票管理
    Route::get('/pickups', [PickupController::class, 'adminIndex'])->name('pickups.index');
    Route::get('/pickups/{pickup}', [PickupController::class, 'adminShow'])->name('pickups.show');
    Route::post('/pickups/{pickup}/apply-seal', [PickupController::class, 'applyDigitalSeal'])->name('pickups.apply-seal');
    Route::post('/pickups/{pickup}/rotate-image', [PickupController::class, 'rotateImage'])->name('pickups.rotate-image');

    // 画面パターン管理（受付端末の設置場所ごとの表示切替）
    Route::post('/screen-patterns/password', [AdminScreenPatternController::class, 'updatePassword'])->name('screen-patterns.password');
    Route::resource('screen-patterns', AdminScreenPatternController::class)->except(['show']);

    // 受付端末管理（端末番号と来客時に全画面にするカメラ。受付横断連携）
    Route::post('/reception-terminals/default-camera', [AdminReceptionTerminalController::class, 'updateDefaultCamera'])->name('reception-terminals.default-camera');
    Route::post('/reception-terminals/chime-volume', [AdminReceptionTerminalController::class, 'updateChimeVolume'])->name('reception-terminals.chime-volume');
    Route::post('/reception-terminals/test-event', [AdminReceptionTerminalController::class, 'sendTestEvent'])->name('reception-terminals.test-event');
    Route::resource('reception-terminals', AdminReceptionTerminalController::class)->except(['show', 'destroy']);
});

// アポイントありの方
Route::prefix('appointment')->name('appointment.')->group(function () {
    Route::get('/', [AppointmentController::class, 'index'])->name('index');
    Route::post('/check-in-qr', [AppointmentController::class, 'checkInQr'])->name('check-in-qr');
    Route::post('/check-in-number', [AppointmentController::class, 'checkInNumber'])->name('check-in-number');
    // 新フロー：当日の施設スケジュールを時間順に一覧し、タップで主催者＋参加者全員へ通知
    Route::get('/today', [AppointmentController::class, 'today'])->name('today');
    Route::post('/today/{scheduleEvent}/notify', [AppointmentController::class, 'notifyArrival'])->name('today.notify');
});

// 納品・集荷の方
Route::prefix('delivery-pickup')->name('delivery-pickup.')->group(function () {
    Route::get('/select', [DeliveryPickupController::class, 'select'])->name('select');
});

// 面接の方
Route::prefix('interview')->name('interview.')->group(function () {
    Route::get('/', [InterviewController::class, 'index'])->name('index');
    // 担当者を呼ぶ（ボタン押下時のみ通知発火）
    Route::post('/notify-staff', [InterviewController::class, 'notifyStaff'])->name('notify-staff');
});

// アポイントなしの方
Route::prefix('other-visitor')->name('other-visitor.')->group(function () {
    Route::get('/create', [OtherVisitorController::class, 'create'])->name('create');
    Route::post('/select-department', [OtherVisitorController::class, 'selectDepartment'])->name('select-department');
    // 名刺の AI OCR（Gemini）。乱用対策で回数を絞る
    Route::post('/business-card/read', [OtherVisitorController::class, 'readBusinessCard'])
        ->middleware('throttle:business-card-ocr')
        ->name('business-card.read');
    Route::post('/store', [OtherVisitorController::class, 'store'])->name('store');
});

// 部署内線発信（受付画面から部署を選んで発信）
Route::prefix('department-call')->name('department-call.')->group(function () {
    Route::get('/', [DepartmentCallController::class, 'select'])->name('select');
    Route::get('/staff/{user}/call', [DepartmentCallController::class, 'staffCall'])->name('staff-call');
    Route::get('/{group}/call', [DepartmentCallController::class, 'call'])->name('call');
});

// タクシー呼び出し（受付画面のボタンから発信）
Route::get('/taxi-call', [DepartmentCallController::class, 'taxi'])->name('taxi-call');

// 画面パターン切替パスワードの照合（受付端末の管理者ボタン）
Route::post('/screen-pattern/verify', [HomeController::class, 'verifyScreenPassword'])->name('screen-pattern.verify');

// 来訪者受付関連（既存）
Route::prefix('visitor')->name('visitor.')->group(function () {
    Route::get('/scan-qr', [VisitorController::class, 'scanQr'])->name('scan-qr');
    Route::post('/check-in', [VisitorController::class, 'checkIn'])->name('check-in');
    Route::get('/create', [VisitorController::class, 'create'])->name('create');
    Route::post('/store', [VisitorController::class, 'store'])->name('store');
    Route::get('/complete', [VisitorController::class, 'complete'])->name('complete');
});

// 納品業者受付関連
Route::prefix('delivery')->name('delivery.')->group(function () {
    Route::get('/create', [DeliveryController::class, 'create'])->name('create');
    Route::get('/capture', [DeliveryController::class, 'capture'])->name('capture');
    Route::post('/store', [DeliveryController::class, 'store'])->name('store');
    Route::get('/{delivery}/qr', [DeliveryController::class, 'qrCode'])->name('qr');
    Route::post('/{delivery}/print', [DeliveryController::class, 'print'])->name('print');
    Route::get('/{delivery}', [DeliveryController::class, 'show'])->name('show');
});

// 集荷業者受付関連
Route::prefix('pickup')->name('pickup.')->group(function () {
    Route::get('/request-select', [PickupController::class, 'selectRequest'])->name('request-select');
    Route::get('/create', [PickupController::class, 'create'])->name('create');
    Route::post('/store', [PickupController::class, 'store'])->name('store');
    Route::get('/{pickup}/qr', [PickupController::class, 'qrCode'])->name('qr');
    Route::post('/{pickup}/print', [PickupController::class, 'print'])->name('print');
    Route::get('/{pickup}', [PickupController::class, 'show'])->name('show');
});

// Twilio電話機能テスト
Route::prefix('twilio-test')->name('twilio-test.')->group(function () {
    Route::get('/', [TwilioTestController::class, 'index'])->name('index');
    Route::post('/make-call', [TwilioTestController::class, 'makeCall'])->name('make-call');
    Route::post('/check-status', [TwilioTestController::class, 'checkCallStatus'])->name('check-status');
    Route::post('/send-sms', [TwilioTestController::class, 'sendSms'])->name('send-sms');
});

// Twilioリアルタイム音声通話
Route::prefix('twilio-voice')->name('twilio-voice.')->group(function () {
    Route::get('/', [TwilioVoiceController::class, 'index'])->name('index');
    Route::post('/token', [TwilioVoiceController::class, 'generateToken'])->name('token');
    Route::post('/outgoing', [TwilioVoiceController::class, 'handleOutgoingCall'])->name('outgoing');
    Route::post('/incoming', [TwilioVoiceController::class, 'handleIncomingCall'])->name('incoming');
    Route::post('/status', [TwilioVoiceController::class, 'callStatusCallback'])->name('status');
    Route::get('/test', [TwilioVoiceController::class, 'testDevice'])->name('test');
});

Route::get('/test', [ TestController::class, 'test'])->name('test');
