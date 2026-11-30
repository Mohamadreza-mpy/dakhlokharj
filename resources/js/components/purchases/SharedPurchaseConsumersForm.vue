<script setup>
import { computed, onMounted, ref } from 'vue';
import AmountInput from '../ui/AmountInput.vue';
import { apiError } from '../../api/http';
import { updatePurchaseConsumers } from '../../api/purchases.api';
import { getMembers } from '../../api/rooms.api';
import { formatNumber, formatToman, parseInteger } from '../../utils/number';
import { calculateEqualShares } from '../../utils/sharedPurchase';

const props = defineProps({
    roomId: { type: [String, Number], required: true },
    purchase: { type: Object, required: true },
});
const emit = defineEmits(['cancel', 'refresh', 'saved']);

const currentAllocations = props.purchase.allocations ?? [];
const selectedMemberIds = ref(currentAllocations.map((allocation) => allocation.room_member_id));
const shareAmounts = ref(Object.fromEntries(currentAllocations.map((allocation) => [allocation.room_member_id, String(allocation.amount_toman)])));
const members = ref(null);
const loading = ref(false);
const saving = ref(false);
const conflict = ref(false);
const error = ref('');

const isEqual = computed(() => props.purchase.share_mode === 'equal');
const equalShares = computed(() => Object.fromEntries(calculateEqualShares(props.purchase.amount_toman, selectedMemberIds.value)
    .map((share) => [share.room_member_id, share.amount_toman])));
const customAllocations = computed(() => selectedMemberIds.value.map((memberId) => ({
    room_member_id: memberId,
    amount_toman: parseInteger(shareAmounts.value[memberId]),
})));
const customTotal = computed(() => customAllocations.value.reduce((sum, allocation) => sum + (allocation.amount_toman ?? 0), 0));
const canSave = computed(() => members.value && !saving.value && !conflict.value
    && selectedMemberIds.value.length > 0 && selectedMemberIds.value.length <= 100
    && (isEqual.value || (customTotal.value === props.purchase.amount_toman
        && customAllocations.value.every((allocation) => allocation.amount_toman > 0))));

async function loadMembers() {
    loading.value = true;
    error.value = '';
    try {
        const activeMembers = await getMembers(props.roomId, true, { allPages: true });
        const activeIds = new Set(activeMembers.map((member) => member.id));
        const inactiveConsumers = currentAllocations
            .filter((allocation) => !activeIds.has(allocation.room_member_id))
            .map((allocation) => ({ id: allocation.room_member_id, display_name: allocation.member_name, is_active: false }));
        members.value = [...activeMembers, ...inactiveConsumers];
    } catch (requestError) {
        error.value = apiError(requestError, 'فهرست اعضای اتاق بارگیری نشد.');
    } finally {
        loading.value = false;
    }
}

async function save() {
    if (!canSave.value) return;

    saving.value = true;
    error.value = '';
    try {
        const payload = {
            allocation_version: props.purchase.allocation_version,
            share_mode: props.purchase.share_mode,
            ...(isEqual.value ? { participants: selectedMemberIds.value } : { allocations: customAllocations.value }),
        };
        const updatedPurchase = await updatePurchaseConsumers(props.roomId, props.purchase.id, payload);
        emit('saved', updatedPurchase);
    } catch (requestError) {
        conflict.value = requestError.response?.status === 409;
        error.value = apiError(requestError, 'تغییر مصرف‌کنندگان ذخیره نشد.');
    } finally {
        saving.value = false;
    }
}

onMounted(loadMembers);
</script>

<template>
    <form class="mt-4 space-y-4" aria-labelledby="shared-consumers-title" @submit.prevent="save">
        <p v-if="loading" class="text-sm text-slate-500" role="status">در حال بارگیری اعضا…</p>
        <fieldset v-else-if="members" :disabled="saving" class="space-y-4">
            <legend class="sr-only">انتخاب مصرف‌کنندگان</legend>
            <div class="flex flex-wrap justify-between gap-2 text-sm text-slate-600">
                <p>{{ isEqual ? 'مبلغ بین افراد انتخاب‌شده تقسیم می‌شود.' : 'سهم هر فرد را به تومان وارد کنید.' }}</p>
                <p>{{ formatNumber(selectedMemberIds.length) }} نفر انتخاب شده</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <div v-for="member in members" :key="member.id" class="rounded-xl border border-slate-200 p-3" :class="selectedMemberIds.includes(member.id) ? 'bg-brand-50/70' : 'bg-white'">
                    <label class="flex items-center gap-3 text-sm font-semibold text-slate-800">
                        <input v-model="selectedMemberIds" :value="member.id" type="checkbox" class="size-4 shrink-0 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                        <span class="min-w-0 grow break-words">{{ member.display_name }}<span v-if="member.id === purchase.payer_member_id" class="mr-1 text-xs text-brand-700">(پرداخت‌کننده)</span><span v-if="!member.is_active" class="mr-1 text-xs text-slate-500">(غیرفعال)</span></span>
                        <strong v-if="isEqual && selectedMemberIds.includes(member.id)" class="shrink-0 text-brand-900">{{ formatToman(equalShares[member.id]) }}</strong>
                    </label>
                    <AmountInput v-if="!isEqual && selectedMemberIds.includes(member.id)" v-model="shareAmounts[member.id]" class="mt-3" :label="`سهم ${member.display_name} (تومان)`" group-thousands />
                </div>
            </div>
            <p v-if="!selectedMemberIds.length || selectedMemberIds.length > 100" class="text-sm text-amber-800">بین ۱ تا ۱۰۰ مصرف‌کننده انتخاب کنید.</p>
            <p v-else-if="!isEqual" class="text-sm" :class="customTotal === purchase.amount_toman ? 'text-emerald-800' : 'text-amber-800'">جمع سهم‌ها {{ formatToman(customTotal) }} از {{ formatToman(purchase.amount_toman) }}</p>
        </fieldset>

        <p v-if="error" class="rounded-xl bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ error }}</p>
        <div class="flex flex-wrap gap-2">
            <button v-if="conflict" type="button" class="btn-primary" @click="emit('refresh')">تازه‌سازی سهم‌ها</button>
            <button v-else-if="!loading && !members" type="button" class="btn-primary" @click="loadMembers">تلاش دوباره</button>
            <button v-else type="submit" class="btn-primary" :disabled="!canSave">{{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ تغییرات' }}</button>
            <button type="button" class="btn-secondary" :disabled="saving" @click="emit('cancel')">انصراف</button>
        </div>
    </form>
</template>
