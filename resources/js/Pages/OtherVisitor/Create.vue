<template>
  <ReceptionLayout 
    title="アポイントなしの方" 
    subtitle="訪問者情報をご入力ください"
    :steps="['訪問者情報入力', '部署選択', '完了']"
    :current-step="0"
    :compact="showKeyboard"
  >
    <!-- 入力方法選択画面 -->
    <div v-if="currentStep === 'select-method'" class="p-12">
      <h2 class="text-3xl font-bold text-gray-900 text-center mb-12">入力方法を選択してください</h2>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-8 max-w-5xl mx-auto">
        <!-- 名刺撮影 -->
        <div 
          @click="selectMethod('camera')"
          class="bg-white rounded-xl border-2 border-gray-200 hover:border-indigo-500 hover:shadow-2xl transition-all duration-200 cursor-pointer group p-12"
        >
          <div class="flex flex-col items-center text-center">
            <div class="w-32 h-32 mb-6 text-indigo-500 group-hover:scale-110 transition-transform duration-200">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
              </svg>
            </div>
            <h3 class="text-2xl font-bold text-gray-900 mb-3">名刺撮影</h3>
            <p class="text-gray-600">名刺をカメラで撮影して<br>自動入力します</p>
          </div>
        </div>

        <!-- キーボード入力 -->
        <div 
          @click="selectMethod('keyboard')"
          class="bg-white rounded-xl border-2 border-gray-200 hover:border-green-500 hover:shadow-2xl transition-all duration-200 cursor-pointer group p-12"
        >
          <div class="flex flex-col items-center text-center">
            <div class="w-32 h-32 mb-6 text-green-500 group-hover:scale-110 transition-transform duration-200">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
              </svg>
            </div>
            <h3 class="text-2xl font-bold text-gray-900 mb-3">キーボード入力</h3>
            <p class="text-gray-600">質問に答える形式で<br>情報を入力します</p>
          </div>
        </div>
      </div>
    </div>

    <!-- 名刺撮影画面 -->
    <div v-else-if="currentStep === 'camera'" class="p-12">
      <h2 class="text-3xl font-bold text-gray-900 text-center mb-8">名刺を撮影してください</h2>
      
      <div class="max-w-3xl mx-auto">
        <div class="relative bg-black rounded-2xl overflow-hidden mb-6" style="height: 500px;">
          <video
            ref="videoElement"
            autoplay
            playsinline
            class="w-full h-full object-cover"
          ></video>
        </div>

        <div class="flex gap-4">
          <button
            @click="backToMethodSelect"
            class="flex-1 py-4 bg-gray-100 text-gray-700 rounded-lg font-semibold hover:bg-gray-200 text-lg"
          >
            戻る
          </button>
          <button
            @click="captureBusinessCard"
            class="flex-1 py-4 bg-indigo-600 text-white rounded-lg font-semibold hover:bg-indigo-700 text-lg"
          >
            撮影
          </button>
        </div>
      </div>
    </div>

    <!-- 名刺の読み取り中（Gemini）。待てないときは手入力へ進める -->
    <div v-else-if="currentStep === 'reading'" class="p-12">
      <div class="max-w-2xl mx-auto flex flex-col items-center text-center py-16">
        <div class="w-20 h-20 mb-8 rounded-full border-8 border-indigo-200 border-t-indigo-600 animate-spin" aria-hidden="true"></div>
        <h2 class="text-3xl font-bold text-gray-900 mb-4">名刺を読み取っています</h2>
        <p class="text-gray-600 text-lg mb-10">会社名・お名前を自動で入力します。少々お待ちください。</p>
        <button
          @click="skipReading"
          class="px-10 py-4 bg-gray-100 text-gray-700 rounded-lg font-semibold hover:bg-gray-200 text-lg"
        >
          入力して進む
        </button>
      </div>
    </div>

    <!-- キーボード入力画面（質問形式） -->
    <div v-else-if="currentStep === 'company-name'" class="entry-step px-8" style="padding-bottom: 450px;">
      <div class="w-full max-w-2xl mx-auto">
        <h2 class="entry-title font-bold text-gray-900 text-center">会社名を入力してください</h2>
        <input
          v-model="form.company_name"
          type="text"
          readonly
          @click="focusInput"
          class="entry-field w-full text-2xl px-6 rounded-lg border-2 border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-center bg-white cursor-text"
          placeholder="株式会社〇〇"
        />
        <p v-if="ocrNotice" class="ocr-notice text-center" :class="ocrNotice.ok ? 'text-indigo-700' : 'text-gray-600'">{{ ocrNotice.text }}</p>
        <div class="entry-actions flex gap-4">
          <button
            @click="backToMethodSelect"
            class="flex-1 bg-gray-100 text-gray-700 rounded-lg font-semibold hover:bg-gray-200 text-lg"
          >
            戻る
          </button>
          <button
            @click="nextStep"
            :disabled="!form.company_name"
            class="flex-1 bg-indigo-600 text-white rounded-lg font-semibold hover:bg-indigo-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-lg"
          >
            次へ
          </button>
        </div>
      </div>
    </div>

    <div v-else-if="currentStep === 'visitor-name'" class="entry-step px-8" style="padding-bottom: 450px;">
      <div class="w-full max-w-2xl mx-auto">
        <h2 class="entry-title font-bold text-gray-900 text-center">お名前を入力してください</h2>
        <input
          v-model="form.visitor_name"
          type="text"
          readonly
          @click="focusInput"
          class="entry-field w-full text-2xl px-6 rounded-lg border-2 border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-center bg-white cursor-text"
          placeholder="山田 太郎"
        />
        <p v-if="ocrNotice" class="ocr-notice text-center" :class="ocrNotice.ok ? 'text-indigo-700' : 'text-gray-600'">{{ ocrNotice.text }}</p>
        <div class="entry-actions flex gap-4">
          <button
            @click="previousStep"
            class="flex-1 bg-gray-100 text-gray-700 rounded-lg font-semibold hover:bg-gray-200 text-lg"
          >
            戻る
          </button>
          <button
            @click="nextStep"
            :disabled="!form.visitor_name"
            class="flex-1 bg-indigo-600 text-white rounded-lg font-semibold hover:bg-indigo-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-lg"
          >
            次へ
          </button>
        </div>
      </div>
    </div>

    <div v-else-if="currentStep === 'number-of-people'" class="entry-step px-8" style="padding-bottom: 300px;">
      <div class="w-full max-w-2xl mx-auto">
        <h2 class="entry-title font-bold text-gray-900 text-center">訪問人数を入力してください</h2>
        <input
          v-model="form.number_of_people"
          type="text"
          readonly
          @click="focusInput"
          class="entry-field w-full text-2xl px-6 rounded-lg border-2 border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-center bg-white cursor-text"
          placeholder="1"
        />
        <div class="entry-actions flex gap-4">
          <button
            @click="previousStep"
            class="flex-1 bg-gray-100 text-gray-700 rounded-lg font-semibold hover:bg-gray-200 text-lg"
          >
            戻る
          </button>
          <button
            @click="nextStep"
            :disabled="!form.number_of_people || parseInt(form.number_of_people) < 1"
            class="flex-1 bg-indigo-600 text-white rounded-lg font-semibold hover:bg-indigo-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-lg"
          >
            次へ
          </button>
        </div>
      </div>
    </div>

    <div v-else-if="currentStep === 'purpose'" class="entry-step px-8" style="padding-bottom: 450px;">
      <div class="w-full max-w-2xl mx-auto">
        <h2 class="entry-title font-bold text-gray-900 text-center">訪問の目的を入力してください</h2>
        <textarea
          v-model="form.purpose"
          readonly
          @click="focusInput"
          class="entry-textarea w-full text-xl px-6 py-3 rounded-lg border-2 border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 bg-white cursor-text"
          placeholder="例：新規サービスのご提案"
        ></textarea>
        <div class="entry-actions flex gap-4">
          <button
            @click="previousStep"
            class="flex-1 bg-gray-100 text-gray-700 rounded-lg font-semibold hover:bg-gray-200 text-lg"
          >
            戻る
          </button>
          <button
            @click="submitForm"
            :disabled="!form.purpose || processing"
            class="flex-1 bg-indigo-600 text-white rounded-lg font-semibold hover:bg-indigo-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-lg"
          >
            {{ processing ? '処理中...' : '次へ' }}
          </button>
        </div>
      </div>
    </div>

    <!-- 仮想キーボード -->
    <VirtualKeyboard
      v-if="showKeyboard"
      :type="keyboardType"
      @input="handleKeyboardInput"
      @backspace="handleBackspace"
      @enter="handleEnter"
      @space="handleSpace"
      @dakuten="handleDakuten"
      @handakuten="handleHandakuten"
    />
  </ReceptionLayout>
</template>

<script setup>
import { ref, onUnmounted, watch, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import ReceptionLayout from '@/Layouts/ReceptionLayout.vue';
import VirtualKeyboard from '@/Components/VirtualKeyboard.vue';

const form = ref({
  company_name: '',
  visitor_name: '',
  number_of_people: '',
  purpose: '',
  business_card_image: null,
});

const CARD_MAX_EDGE = 1600;
// サーバー側の Gemini 呼び出しは 10 秒で打ち切る。画面はそれより少し長く待ってから手入力へ進む
const OCR_CLIENT_TIMEOUT_MS = 13000;

// 名刺の読み取り結果のお知らせ（{ ok, text }）。null なら出さない
const ocrNotice = ref(null);
// 撮り直し・スキップの後に古い読み取り結果が届いても使わないための番号
let ocrRequestSeq = 0;
let ocrAbort = null;

const processing = ref(false);
const currentStep = ref('select-method'); // select-method, camera, company-name, visitor-name, number-of-people, purpose
const videoElement = ref(null);
let stream = null;

// 仮想キーボード表示フラグ
const showKeyboard = computed(() => {
  return ['company-name', 'visitor-name', 'number-of-people', 'purpose'].includes(currentStep.value);
});

// キーボードタイプ
const keyboardType = computed(() => {
  return currentStep.value === 'number-of-people' ? 'number' : 'text';
});

onUnmounted(() => {
  stopCamera();
});

// 入力方法を選択
const selectMethod = (method) => {
  if (method === 'camera') {
    currentStep.value = 'camera';
    startCamera();
  } else {
    currentStep.value = 'company-name';
  }
};

// カメラ開始
const startCamera = async () => {
  try {
    stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'user' } // 受付の iPad は内カメラ（前面）で撮る
    });
    
    setTimeout(() => {
      if (videoElement.value) {
        videoElement.value.srcObject = stream;
      }
    }, 100);
  } catch (error) {
    console.error('カメラの起動に失敗しました:', error);
    alert('カメラの起動に失敗しました。キーボード入力をご利用ください。');
    backToMethodSelect();
  }
};

// カメラ停止
const stopCamera = () => {
  if (stream) {
    stream.getTracks().forEach(track => track.stop());
    stream = null;
  }
};

// 名刺を撮影
const captureBusinessCard = () => {
  const video = videoElement.value;
  if (!video) return;

  // サーバーのアップロード上限（2MB）を超えないよう、長辺 1600px までに縮めて送る
  const scale = Math.min(1, CARD_MAX_EDGE / Math.max(video.videoWidth, video.videoHeight));
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(video.videoWidth * scale);
  canvas.height = Math.round(video.videoHeight * scale);
  const context = canvas.getContext('2d');
  context.drawImage(video, 0, 0, canvas.width, canvas.height);

  canvas.toBlob((blob) => {
    form.value.business_card_image = new File([blob], 'business_card.jpg', { type: 'image/jpeg' });
    stopCamera();
    readBusinessCard(form.value.business_card_image);
  }, 'image/jpeg', 0.85);
};

// 名刺を読み取り（サーバー経由で Gemini）、会社名・お名前の欄に入れる。
// 失敗・時間切れ・読めなかった項目は空のまま、手入力で続ける（画面は止めない）
const readBusinessCard = async (file) => {
  const seq = ++ocrRequestSeq;
  ocrNotice.value = null;
  currentStep.value = 'reading';

  if (!file) {
    finishReading(seq, null);
    return;
  }

  ocrAbort = new AbortController();
  const data = new FormData();
  data.append('business_card_image', file);

  let result = null;
  try {
    const response = await window.axios.post(route('other-visitor.business-card.read'), data, {
      timeout: OCR_CLIENT_TIMEOUT_MS,
      signal: ocrAbort.signal,
    });
    result = response.data;
  } catch (error) {
    result = null;
  }
  finishReading(seq, result);
};

const finishReading = (seq, result) => {
  if (seq !== ocrRequestSeq || currentStep.value !== 'reading') return;
  ocrAbort = null;

  const fields = (result && result.fields) || {};
  const company = typeof fields.company_name === 'string' ? fields.company_name.trim() : '';
  const name = typeof fields.person_name === 'string' ? fields.person_name.trim() : '';

  if (company) form.value.company_name = company;
  if (name) form.value.visitor_name = name;

  if (company || name) {
    ocrNotice.value = { ok: true, text: '名刺から読み取りました。違っていたら直してください。' };
  } else {
    ocrNotice.value = { ok: false, text: '名刺を読み取れませんでした。お手数ですが入力してください。' };
  }

  currentStep.value = 'company-name';
};

// 読み取りを待たずに手入力へ進む
const skipReading = () => {
  ocrRequestSeq++;
  if (ocrAbort) {
    ocrAbort.abort();
    ocrAbort = null;
  }
  ocrNotice.value = null;
  currentStep.value = 'company-name';
};

// 入力方法選択画面に戻る
const backToMethodSelect = () => {
  stopCamera();
  skipReading();
  ocrNotice.value = null;
  currentStep.value = 'select-method';
  // フォームをリセット
  form.value = {
    company_name: '',
    visitor_name: '',
    number_of_people: 1,
    purpose: '',
    business_card_image: null,
  };
};

// 入力欄のフォーカス（仮想キーボード表示のため）
const focusInput = () => {
  // readonly入力欄がクリックされたときの処理
  // 実際には何もしない（仮想キーボードは常に表示されているため）
};

// 仮想キーボードからの入力
const handleKeyboardInput = (value) => {
  if (currentStep.value === 'company-name') {
    form.value.company_name += value;
  } else if (currentStep.value === 'visitor-name') {
    form.value.visitor_name += value;
  } else if (currentStep.value === 'number-of-people') {
    form.value.number_of_people += value;
  } else if (currentStep.value === 'purpose') {
    form.value.purpose += value;
  }
};

// バックスペース
const handleBackspace = () => {
  if (currentStep.value === 'company-name') {
    form.value.company_name = form.value.company_name.slice(0, -1);
  } else if (currentStep.value === 'visitor-name') {
    form.value.visitor_name = form.value.visitor_name.slice(0, -1);
  } else if (currentStep.value === 'number-of-people') {
    form.value.number_of_people = form.value.number_of_people.toString().slice(0, -1);
  } else if (currentStep.value === 'purpose') {
    form.value.purpose = form.value.purpose.slice(0, -1);
  }
};

// Enter（確定）
const handleEnter = () => {
  if (currentStep.value === 'purpose') {
    submitForm();
  } else {
    nextStep();
  }
};

// スペース
const handleSpace = () => {
  if (currentStep.value === 'company-name') {
    form.value.company_name += ' ';
  } else if (currentStep.value === 'visitor-name') {
    form.value.visitor_name += ' ';
  } else if (currentStep.value === 'purpose') {
    form.value.purpose += ' ';
  }
};

// 濁点・半濁点変換マップ
const dakutenMap = {
  'か': 'が', 'き': 'ぎ', 'く': 'ぐ', 'け': 'げ', 'こ': 'ご',
  'さ': 'ざ', 'し': 'じ', 'す': 'ず', 'せ': 'ぜ', 'そ': 'ぞ',
  'た': 'だ', 'ち': 'ぢ', 'つ': 'づ', 'て': 'で', 'と': 'ど',
  'は': 'ば', 'ひ': 'び', 'ふ': 'ぶ', 'へ': 'べ', 'ほ': 'ぼ',
};

const handakutenMap = {
  'は': 'ぱ', 'ひ': 'ぴ', 'ふ': 'ぷ', 'へ': 'ぺ', 'ほ': 'ぽ',
};

// 濁点変換
const handleDakuten = () => {
  let targetField = '';
  if (currentStep.value === 'company-name') {
    targetField = 'company_name';
  } else if (currentStep.value === 'visitor-name') {
    targetField = 'visitor_name';
  } else if (currentStep.value === 'purpose') {
    targetField = 'purpose';
  }

  if (targetField && form.value[targetField].length > 0) {
    const lastChar = form.value[targetField].slice(-1);
    if (dakutenMap[lastChar]) {
      form.value[targetField] = form.value[targetField].slice(0, -1) + dakutenMap[lastChar];
    }
  }
};

// 半濁点変換
const handleHandakuten = () => {
  let targetField = '';
  if (currentStep.value === 'company-name') {
    targetField = 'company_name';
  } else if (currentStep.value === 'visitor-name') {
    targetField = 'visitor_name';
  } else if (currentStep.value === 'purpose') {
    targetField = 'purpose';
  }

  if (targetField && form.value[targetField].length > 0) {
    const lastChar = form.value[targetField].slice(-1);
    if (handakutenMap[lastChar]) {
      form.value[targetField] = form.value[targetField].slice(0, -1) + handakutenMap[lastChar];
    }
  }
};

// 次のステップへ
const nextStep = () => {
  if (currentStep.value === 'company-name') {
    if (!form.value.company_name) return;
    currentStep.value = 'visitor-name';
  } else if (currentStep.value === 'visitor-name') {
    if (!form.value.visitor_name) return;
    currentStep.value = 'number-of-people';
  } else if (currentStep.value === 'number-of-people') {
    const num = parseInt(form.value.number_of_people);
    if (!num || num < 1) return;
    currentStep.value = 'purpose';
  }
};

// 前のステップへ
const previousStep = () => {
  if (currentStep.value === 'visitor-name') {
    currentStep.value = 'company-name';
  } else if (currentStep.value === 'number-of-people') {
    currentStep.value = 'visitor-name';
  } else if (currentStep.value === 'purpose') {
    currentStep.value = 'number-of-people';
  }
};

// フォーム送信
const submitForm = () => {
  if (processing.value) return;
  if (!form.value.purpose) return;
  
  processing.value = true;
  
  // 人数を数値に変換
  const submitData = {
    ...form.value,
    number_of_people: parseInt(form.value.number_of_people) || 1
  };
  
  // 部署選択画面へ遷移（フォームデータを渡す）
  router.visit(route('other-visitor.select-department'), {
    method: 'post',
    data: submitData,
    preserveState: false,
    onFinish: () => {
      processing.value = false;
    }
  });
};

// currentStepが変わったときにカメラを停止
watch(currentStep, (newStep, oldStep) => {
  if (oldStep === 'camera' && newStep !== 'camera') {
    stopCamera();
  }
});
</script>

<style scoped>
/* 入力欄と「戻る」「次へ」がキーボードの上に収まるよう、画面の高さに合わせて詰める */
.entry-step {
  padding-top: clamp(0px, calc(10vh - 80px), 32px);
}
.entry-title {
  font-size: clamp(1.5rem, 3.5vh, 2.25rem);
  line-height: 1.2;
  margin-bottom: clamp(8px, 2vh, 24px);
}
.entry-field {
  height: clamp(52px, 6.5vh, 68px);
}
.entry-textarea {
  display: block;
  height: clamp(76px, 12vh, 132px);
}
.ocr-notice {
  font-size: clamp(0.875rem, 1.8vh, 1.125rem);
  margin-top: clamp(4px, 1vh, 12px);
}
.entry-actions {
  margin-top: clamp(8px, 1.8vh, 24px);
}
.entry-actions > button {
  height: clamp(48px, 5.8vh, 60px);
}
</style>
