<script setup>
import { Head, Link, router } from "@inertiajs/vue3";
import { ref, watch } from "vue";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import FlashMessage from "@/Components/FlashMessage.vue";
import SearchableSelect from "@/Components/SearchableSelect.vue";

defineOptions({ layout: AdminLayout });

const props = defineProps({
    retailers: { type: Array, default: () => [] },
    selectedRetailer: Object,
    credits: Object,
    filters: { type: Object, default: () => ({}) },
});

const selectedId = ref(props.filters.retailer_id ?? "");

watch(selectedId, (val) => {
    router.get(
        "/admin/retailer-credits",
        { retailer_id: val || undefined },
        { preserveState: true, preserveScroll: true, replace: true }
    );
});

const retailerOptions = props.retailers.map((r) => ({
    id: r.id,
    label: r.shop_name,
    hint: r.name,
}));

const formatDate = (date) => {
    if (!date) return "-";
    return new Date(date).toLocaleString("en-GB", {
        timeZone: "Europe/London",
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
};

const money = (v) => `£ ${Number(v ?? 0).toFixed(2)}`;
</script>

<template>
    <Head title="Retailer Credit Ledger - Admin" />
    <FlashMessage />

    <div class="space-y-6">
        <div>
            <h1 class="text-3xl font-bold text-ink-900 mb-1">
                Retailer Credit Ledger
            </h1>
            <p class="text-ink-500">
                Select a retailer to view their credit transactions and wallet credits.
            </p>
        </div>

        <div class="bg-surface-2 rounded-2xl p-6 border border-surface-3 space-y-4">
            <label class="block text-xs font-medium text-ink-500 uppercase tracking-wider">
                Select Retailer
            </label>
            <div class="max-w-md">
                <SearchableSelect
                    v-model="selectedId"
                    :options="retailerOptions"
                    placeholder="Search and select retailer..."
                />
            </div>
        </div>

        <div v-if="selectedRetailer" class="bg-surface-2 rounded-2xl border border-surface-3 overflow-hidden">
            <div class="p-6 border-b border-surface-3 flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-ink-900">
                        {{ selectedRetailer.name }}
                    </h2>
                    <p class="text-sm text-ink-500">
                        {{ selectedRetailer.shop_name || selectedRetailer.email }} · Postcode: {{ selectedRetailer.postcode || '—' }}
                    </p>
                </div>
                <Link
                    :href="`/admin/retailers/${selectedRetailer.id}`"
                    class="px-4 py-2 bg-surface-3 text-ink-700 rounded-xl text-xs font-semibold hover:bg-surface-3/80 transition"
                >
                    View Retailer Profile
                </Link>
            </div>

            <div v-if="credits && credits.data.length" class="overflow-x-auto">
                <table class="min-w-full divide-y divide-dark-600">
                    <thead class="bg-surface-3">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">ID</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">Type</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">Amount</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">Balance Before</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">Balance After</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase">Description</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-ink-700 uppercase">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-dark-600">
                        <tr v-for="c in credits.data" :key="c.id" class="hover:bg-surface-2 transition">
                            <td class="px-4 py-3 text-sm text-ink-700">#{{ c.id }}</td>
                            <td class="px-4 py-3 text-sm text-ink-700">{{ formatDate(c.created_at) }}</td>
                            <td class="px-4 py-3 text-sm">
                                <span class="px-2 py-1 text-xs rounded-full bg-green-200 text-green-600 capitalize font-medium">
                                    {{ c.type }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-sm font-medium text-green-600">
                                + {{ money(c.amount) }}
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">{{ money(c.balance_before) }}</td>
                            <td class="px-4 py-3 text-sm text-ink-700">{{ money(c.balance_after) }}</td>
                            <td class="px-4 py-3 text-sm text-ink-700">{{ c.description || '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <Link
                                    v-if="c.transaction_id"
                                    :href="`/admin/transactions/${c.transaction_id}`"
                                    class="inline-flex items-center px-3 py-1.5 rounded-lg bg-primary text-white text-xs font-medium hover:bg-primary-dark transition"
                                >
                                    View
                                </Link>
                                <span v-else class="text-ink-400 text-xs">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else-if="credits" class="p-12 text-center text-ink-500">
                No credit ledger entries found for this retailer.
            </div>
            <div v-else class="p-12 text-center text-ink-500">
                Select a retailer above to view their credits.
            </div>

            <div v-if="credits && credits.links" class="p-4 flex justify-center gap-2">
                <template v-for="link in credits.links" :key="link.label">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        v-html="link.label"
                        class="px-3 py-1 rounded-lg text-sm border border-surface-3 transition"
                        :class="
                            link.active
                                ? 'bg-primary text-ink-100 border-primary'
                                : 'bg-surface-2 text-ink-500 hover:bg-surface-3'
                        "
                    />
                    <span
                        v-else
                        v-html="link.label"
                        class="px-3 py-1 rounded-lg text-sm bg-surface-2 text-ink-500"
                    />
                </template>
            </div>
        </div>
    </div>
</template>
