<script setup>
import { Head, Link, router } from "@inertiajs/vue3";
import { computed, reactive, watch } from "vue";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import FlashMessage from "@/Components/FlashMessage.vue";
import SearchableSelect from "@/Components/SearchableSelect.vue";

defineOptions({ layout: AdminLayout });

const props = defineProps({
    transactions: Object,
    stats: Object,
    retailers: Array,
    operators: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const filters = reactive({
    search: props.filters.search ?? "",
    status: props.filters.status ?? "",
    retailer_id: props.filters.retailer_id ?? "",
    operator_id: props.filters.operator_id ?? "",
    from: props.filters.from ?? "",
    to: props.filters.to ?? "",
});

const retailerOptions = computed(() =>
    props.retailers.map((r) => ({
        id: r.id,
        label: r.name,
        hint: r.shop_name + " (" + r.postcode + ")",
    })),
);
const operatorOptions = computed(() =>
    props.operators.map((o) => ({
        id: o.id,
        label: o.name,
        hint: o.country?.iso_code,
    })),
);

const hasFilters = computed(() => Object.values(filters).some((v) => v !== ""));

const activeParams = () =>
    Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== ""));

let timer = null;
watch(
    filters,
    () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            router.get("/admin/transactions", activeParams(), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 400);
    },
    { deep: true },
);

function reset() {
    Object.keys(filters).forEach((k) => (filters[k] = ""));
}

const exportUrl = computed(() => {
    const qs = new URLSearchParams(activeParams()).toString();
    return "/admin/transactions/export" + (qs ? "?" + qs : "");
});

const inputClass =
    "border border-surface-3 rounded-lg px-3 py-2 text-sm bg-surface-3 text-ink-900 input-dark";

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
</script>

<template>
    <Head title="Transactions - Admin" />
    <FlashMessage />

    <div class="space-y-6">
        <div>
            <h1 class="text-3xl font-bold text-ink-900 mb-1">Transactions</h1>
            <p class="text-ink-500">All platform transactions</p>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-surface-2 rounded-2xl p-4 border border-surface-3">
                <div class="text-sm text-ink-500">Total</div>
                <div class="text-xl font-bold text-ink-900">
                    {{ stats.total }}
                </div>
            </div>
            <div class="bg-surface-2 rounded-2xl p-4 border border-surface-3">
                <div class="text-sm text-ink-500">Success</div>
                <div class="text-xl font-bold text-accent-light">
                    {{ stats.success }}
                </div>
            </div>
            <div class="bg-surface-2 rounded-2xl p-4 border border-surface-3">
                <div class="text-sm text-ink-500">Failed</div>
                <div class="text-xl font-bold text-red-600">
                    {{ stats.failed }}
                </div>
            </div>
            <div class="bg-surface-2 rounded-2xl p-4 border border-surface-3">
                <div class="text-sm text-ink-500">Pending</div>
                <div class="text-xl font-bold text-yellow-600">
                    {{ stats.pending }}
                </div>
            </div>
            <div class="bg-surface-2 rounded-2xl p-4 border border-surface-3">
                <div class="text-sm text-ink-500">Total Volume</div>
                <div class="text-xl font-bold text-primary-light">
                    £ {{ Number(stats.total_volume).toFixed(2) }}
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div
            class="bg-surface-2 rounded-2xl p-4 border border-surface-3 flex flex-wrap gap-3 items-end"
        >
            <div class="flex-1 min-w-[200px]">
                <label class="text-xs text-ink-500 block mb-1">Search</label>
                <input
                    v-model="filters.search"
                    type="search"
                    placeholder="Mobile, receipt number, postcode or city"
                    :class="[inputClass, 'w-full']"
                />
            </div>
            <div>
                <label class="text-xs text-ink-500 block mb-1">Retailer</label>
                <SearchableSelect
                    v-model="filters.retailer_id"
                    :options="retailerOptions"
                    all-label="All Retailers"
                    search-placeholder="Search retailers..."
                />
            </div>
            <div>
                <label class="text-xs text-ink-500 block mb-1">Operator</label>
                <SearchableSelect
                    v-model="filters.operator_id"
                    :options="operatorOptions"
                    all-label="All Operators"
                    search-placeholder="Search operators..."
                />
            </div>
            <div>
                <label class="text-xs text-ink-500 block mb-1">Status</label>
                <select v-model="filters.status" :class="inputClass">
                    <option value="">All</option>
                    <option value="success">Success</option>
                    <option value="failed">Failed</option>
                    <option value="pending">Pending</option>
                </select>
            </div>
            <div>
                <label class="text-xs text-ink-500 block mb-1">From</label>
                <input v-model="filters.from" type="date" :class="inputClass" />
            </div>
            <div>
                <label class="text-xs text-ink-500 block mb-1">To</label>
                <input v-model="filters.to" type="date" :class="inputClass" />
            </div>
            <button
                v-if="hasFilters"
                type="button"
                @click="reset"
                class="px-4 py-2 border border-surface-3 rounded-lg text-sm text-ink-500 hover:bg-surface-3 transition"
            >
                Reset
            </button>
            <a
                :href="exportUrl"
                class="px-4 py-2 bg-accent text-ink-100 rounded-lg hover:bg-accent-dark transition text-sm"
            >
                Export
            </a>
        </div>

        <!-- Table -->
        <div
            class="bg-surface-2 rounded-2xl border border-surface-3 overflow-hidden"
        >
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-dark-600">
                    <thead class="bg-surface-3">
                        <tr>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                ID
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Date
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Retailer
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Shop Name
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Postcode / City
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Mobile
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Operator
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Amount
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Status
                            </th>
                            <th
                                class="px-4 py-3 text-left text-xs font-medium text-ink-700 uppercase"
                            >
                                Receipt
                            </th>
                            <th
                                class="px-4 py-3 text-right text-xs font-medium text-ink-700 uppercase"
                            >
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-dark-600">
                        <tr
                            v-for="txn in transactions.data"
                            :key="txn.id"
                            class="hover:bg-surface-2 transition"
                        >
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ txn.id }}
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ formatDate(txn.created_at) }}
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ txn.user?.name || "-" }}
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ txn.user?.shop_name || "-" }}
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ txn.user?.postcode || "-" }} / {{ txn.user?.city || "-" }}
                            </td>
                            <td
                                class="px-4 py-3 text-sm font-mono text-ink-700"
                            >
                                {{ txn.mobile_number }}
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ txn.operator?.name || "-" }}
                            </td>
                            <td
                                class="px-4 py-3 text-sm font-medium text-ink-900"
                            >
                                £ {{ Number(txn.amount).toFixed(2) }}
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    :class="[
                                        'px-2 py-1 text-xs rounded-full',
                                        txn.status === 'success'
                                            ? 'bg-green-200 text-green-600'
                                            : txn.status === 'failed'
                                              ? 'bg-red-500/20 text-red-600'
                                              : 'bg-yellow-500/20 text-yellow-600',
                                    ]"
                                    >{{ txn.status }}</span
                                >
                            </td>
                            <td class="px-4 py-3 text-sm text-ink-700">
                                {{ txn.receipt_number || "-" }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Link
                                    :href="`/admin/transactions/${txn.id}`"
                                    class="inline-flex items-center px-3 py-1.5 rounded-lg bg-primary text-white text-xs font-medium hover:bg-primary-dark transition"
                                >
                                    View
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!transactions.data?.length">
                            <td
                                colspan="10"
                                class="px-4 py-8 text-center text-ink-500"
                            >
                                No transactions found
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- Pagination -->
            <div
                v-if="transactions.links"
                class="mt-4 flex justify-center gap-2 p-4"
            >
                <template v-for="link in transactions.links" :key="link.label">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        v-html="link.label"
                        class="px-3 py-1 rounded-lg text-sm border border-surface-3 transition"
                        :class="
                            link.active
                                ? 'bg-primary text-ink-100 border-primary'
                                : 'bg-surface-2 text-ink-500 hover:bg-surface-2'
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
