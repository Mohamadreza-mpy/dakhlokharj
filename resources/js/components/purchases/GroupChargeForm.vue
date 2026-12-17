<script setup>
import { computed, onMounted, ref } from 'vue';
import { getBalances } from '../../api/balances.api';
import { apiError } from '../../api/http';
import { createPurchase } from '../../api/purchases.api';
import { getMembers } from '../../api/rooms.api';
import { useToastStore } from '../../stores/toast';
import { formatNumber, formatToman, parseInteger, requestId } from '../../utils/number';
import AmountInput from '../ui/AmountInput.vue';

const props = defineProps({
    roomId: { type: Number, required: true },
    openBalances: { type: Array, required: true },
});
const emit = defineEmits(['saved']);
const toast = useToastStore();
const members = ref([]);
const balances = ref(props.openBalances);
const creditorId = ref('');
const scope = ref('debtors');
const amount = ref('');
const busy = ref(false);
const error = ref('');
let requestKey;
let purchasedAt;

const creditor = computed(() => members.value.find(member => member.id === creditorId.value));
const participants = computed(() => {
    if (!creditor.value) return [];
    const debtors = new Set(balances.value
        .filter(balance => balance.creditor_member_id === creditorId.value)
        .map(balance => balance.debtor_member_id));
    return members.value.filter(member => member.id !== creditorId.value
        && (scope.value === 'all' || debtors.has(member.id)));
});
const participantIds = computed(() => participants.value.map(member => member.id).sort((a, b) => a - b));
const perPerson = computed(() => parseInteger(amount.value));
const total = computed(() => perPerson.value * participants.value.length);
const warning = computed(() => {
    if (amount.value && !perPerson.value) return 'مبلغ را به تومان و با عدد صحیح مثبت وارد کنید.';
    if (!creditor.value) return '';
    if (!participants.value.length) return scope.value === 'all' ? 'عضو فعال دیگری در اتاق نیست.' : 'هیچ عضو فعالی به این شخص بدهکار نیست.';
    if (participants.value.length > 100) return 'در هر خرج مشترک حداکثر ۱۰۰ نفر می‌توانند سهم داشته باشند.';
    if (total.value > 9000000000) return 'مبلغ کل نمی‌تواند بیشتر از ۹ میلیارد تومان باشد.';
    return '';
});

function activeMembers() {
    return getMembers(props.roomId, true, { allPages: true });
}

async function load() {
    busy.value = true;
    error.value = '';
    try {
        members.value = await activeMembers();
    } catch (requestError) {
        error.value = apiError(requestError);
    } finally {
        busy.value = false;
    }
}

async function submit() {
    if (busy.value || warning.value || !total.value) return;
    busy.value = true;
    error.value = '';
    try {
        const selected = participantIds.value;
        [members.value, balances.value] = await Promise.all([activeMembers(), getBalances(props.roomId)]);
        if (selected.join() !== participantIds.value.join()) {
            error.value = 'فهرست افراد تغییر کرده است. قبل از ثبت دوباره آن را بررسی کنید.';
            return;
        }
        requestKey ??= requestId();
        purchasedAt ??= new Date().toISOString();
        await createPurchase(props.roomId, {
            request_id: requestKey,
            purchased_at: purchasedAt,
            kind: 'shared',
            share_mode: 'equal',
            title: `افزایش گروهی بدهی (نفری ${formatToman(perPerson.value)})`,
            payer_member_id: creditorId.value,
            participants: selected,
            amount_toman: total.value,
        });
        toast.show(`برای ${formatNumber(selected.length)} نفر، هر نفر ${formatToman(perPerson.value)} ثبت شد.`);
        emit('saved');
    } catch (requestError) {
        error.value = apiError(requestError);
    } finally {
        busy.value = false;
    }
}

onMounted(load);
</script>

<template>
    <form class="mt-6 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="submit">
        <h2 class="section-title">افزایش گروهی بدهی</h2>
        <p class="section-subtitle">مبلغ هر نفر به‌عنوان سهم او از یک خرج مشترک به نفع طلبکار ثبت می‌شود.</p>
        <fieldset :disabled="busy" class="mt-4 grid gap-4 md:grid-cols-3">
            <label class="block space-y-2">
                <span class="block text-sm font-semibold text-slate-700">طلبکار</span>
                <select v-model="creditorId" class="field-input" required>
                    <option disabled value="">انتخاب عضو</option>
                    <option v-for="member in members" :key="member.id" :value="member.id">{{ member.display_name }}</option>
                </select>
            </label>
            <label class="block space-y-2">
                <span class="block text-sm font-semibold text-slate-700">افراد مشمول</span>
                <select v-model="scope" class="field-input">
                    <option value="debtors">فقط بدهکاران فعلی این شخص</option>
                    <option value="all">همه اعضای فعال به‌جز طلبکار</option>
                </select>
            </label>
            <AmountInput v-model="amount" label="مبلغ هر نفر (تومان)" placeholder="مثلاً ۵٬۵۰۰" group-thousands required />
        </fieldset>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div aria-live="polite" class="text-sm leading-7 text-slate-600">
                <template v-if="participants.length">
                    <p class="font-bold text-brand-700">{{ formatNumber(participants.length) }} نفر به {{ creditor.display_name }} <span v-if="total && !warning">· جمع {{ formatToman(total) }}</span></p>
                    <p>{{ participants.map(member => member.display_name).join('، ') }}</p>
                    <p v-if="scope === 'all'">اگر کسی از این شخص طلب داشته باشد، ابتدا از طلبش کم می‌شود.</p>
                </template>
                <p v-else-if="!creditor && !error">برای دیدن فهرست افراد، طلبکار را انتخاب کنید.</p>
                <p v-if="warning" class="text-amber-800">{{ warning }}</p>
                <p v-if="error" role="alert" class="text-rose-700">{{ error }}</p>
            </div>
            <button v-if="error && !members.length" type="button" class="btn-secondary" @click="load">تلاش دوباره</button>
            <button v-else class="btn-primary shrink-0" :disabled="busy || !total || !!warning">ثبت افزایش بدهی</button>
        </div>
    </form>
</template>
