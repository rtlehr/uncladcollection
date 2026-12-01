<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ChevronRight, Settings2 } from '@lucide/vue';

const sections = [
    { key: 'usage', title: 'AI gateway usage — last 30 days', description: 'Usage, costs and recent activity' },
    { key: 'administration', title: 'AI administration', description: 'Customer access, limits and model rates' },
    { key: 'assignments', title: 'Feature assignments', description: 'Primary and fallback models' },
    { key: 'providers', title: 'Configured providers', description: 'Connection settings and model discovery' },
    { key: 'add-provider', title: 'Add provider', description: 'Configure a new AI provider' },
    { key: 'test', title: 'Field assistance test', description: 'Test the writing assistant' },
] as const;
type SectionKey = typeof sections[number]['key'];
const activeSection = ref<SectionKey>('usage');
import AiAssistButton from '@/components/ai/AiAssistButton.vue';
const assistanceSample = ref('');
import PageHeader from '@/Components/Shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface Provider {
    id: number; name: string; slug: string; driver: string; base_url: string; api_key_masked: string|null;
    default_model: string|null; connect_timeout_seconds: number; timeout_seconds: number; retry_times: number;
    streaming_enabled: boolean; is_enabled: boolean; last_tested_at: string|null; last_test_status: string|null; last_test_message: string|null;
}
interface Feature { key: string; label: string; assignment: Record<string, any> }
interface Rate { provider: string; model: string; input_usd: number; output_usd: number }
interface AdministrationSettings { customers: boolean; guests: boolean; support: boolean; hourly: number; daily: number; installation_daily: number; rates: Rate[]; daily_budget_usd: number|string|null; monthly_budget_usd: number|string|null; retention_days: number }
interface UsageFilters { days?: number|string; feature?: string|null; provider?: string|null; model?: string|null }
interface BudgetStatus { limit: number|string|null; spent: number; unpriced: number }
interface UsageTotals { attempts: number; successes: number|null; fallbacks: number|null; tokens: number|null; token_records: number; estimated_usd: string|null; priced_records: number }
interface UsageGroup extends UsageTotals { feature: string; provider: string; model: string }
interface UsageEvent { id: number; feature: string; provider: string; model: string; is_fallback: boolean|number; succeeded: boolean|number; total_tokens: number|null; estimated_usd: string|null; duration_ms: number; created_at: string }
const props = defineProps<{ providers: Provider[]; features: Feature[]; administrationSettings: AdministrationSettings; usageFilters: UsageFilters; budgetStatus: Record<"daily"|"monthly", BudgetStatus>; usageReport: { totals: UsageTotals; groups: UsageGroup[]; recent: UsageEvent[] } }>();
const administration = useForm({ ...props.administrationSettings, rates: props.administrationSettings.rates.map(rate => ({ ...rate })) });
const usageFilters = ref({ days: Number(props.usageFilters.days ?? 30), feature: props.usageFilters.feature ?? '', provider: props.usageFilters.provider ?? '', model: props.usageFilters.model ?? '' });
function filterQuery() { return Object.fromEntries(Object.entries(usageFilters.value).filter(([, value]) => value !== '')); }
function applyUsageFilters() { router.get('/admin/ai-providers', filterQuery(), { preserveState: true, preserveScroll: true, only: ['usageReport', 'usageFilters', 'budgetStatus'] }); }
function resetUsageFilters() { usageFilters.value = { days: 30, feature: '', provider: '', model: '' }; applyUsageFilters(); }
function exportUsage() {
    const query = new URLSearchParams(Object.entries(props.usageFilters).filter(([, value]) => value != null && value !== '').map(([key, value]) => [key, String(value)]));
    window.location.assign('/admin/ai-providers/usage/export?' + query.toString());
}
function budgetWarning(status: BudgetStatus) {
    if (status.limit === null) return '';
    const limit = Number(status.limit);
    return status.spent >= limit ? 'Recorded spending limit reached; new tracked requests are blocked.' : status.spent >= limit * 0.8 ? 'At least 80% of the recorded spending limit has been used.' : '';
}
function addRate() { administration.rates.push({ provider: '', model: '', input_usd: 0, output_usd: 0 }); }
function money(value: string|null) { return value === null ? 'Unknown' : '$' + Number(value).toFixed(6); }
function featureLabel(key: string) { return props.features.find(feature => feature.key === key)?.label ?? ({ asset_image_analysis: 'Asset image analysis', search_term_analysis: 'Search intelligence', provider_test: 'Provider connection test' } as Record<string,string>)[key] ?? key; }

const testing = ref<number|null>(null);
const loadingModels = ref<number|null>(null);
const models = ref<Record<number, Array<{id:string;name:string}>>>({});

const providerForms = props.providers.map((p) => useForm({
    name: p.name, slug: p.slug, driver: p.driver, base_url: p.base_url, api_key: '', default_model: p.default_model ?? '',
    connect_timeout_seconds: p.connect_timeout_seconds, timeout_seconds: p.timeout_seconds, retry_times: p.retry_times,
    streaming_enabled: p.streaming_enabled, is_enabled: p.is_enabled,
}));
const createForm = useForm({ name: '', slug: '', driver: 'venice', base_url: 'https://api.venice.ai/api/v1', api_key: '', default_model: '', connect_timeout_seconds: 20, timeout_seconds: 300, retry_times: 2, streaming_enabled: false, is_enabled: true });
const assignmentForm = useForm({ assignments: props.features.map((f) => ({
    feature: f.key, primary_provider_id: f.assignment.primary_provider_id ? Number(f.assignment.primary_provider_id) : null, primary_model: f.assignment.primary_model ?? '',
    fallback_provider_id: f.assignment.fallback_provider_id ? Number(f.assignment.fallback_provider_id) : null,
    fallback_model: f.assignment.fallback_model ?? '', fallback_enabled: Boolean(f.assignment.fallback_enabled),
}))});

function saveProvider(provider: Provider, index: number) {
 providerForms[index].put(`/admin/ai-providers/${provider.id}`, { preserveScroll: true }); 
}
function createProvider() {
 createForm.post('/admin/ai-providers', { preserveScroll: true, onSuccess: () => { createForm.reset(); router.get('/admin/ai-providers', {}, { preserveScroll: true, preserveState: false }); } }); 
}
async function testProvider(provider: Provider) {
    testing.value = provider.id;

    try {
        const response = await fetch(`/admin/ai-providers/${provider.id}/test`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const result = await response.json();
        alert(result.success ? `Connected using ${result.model}. ${result.duration_ms} ms.` : result.message);
        router.reload({ only: ['providers'] });
    } finally {
 testing.value = null; 
}
}
async function loadModels(provider: Provider) {
    loadingModels.value = provider.id;

    try {
        const response = await fetch(`/admin/ai-providers/${provider.id}/models`, { headers: { Accept: 'application/json' } });
        const result = await response.json();

        if (!response.ok) {
throw new Error(result.message ?? 'Could not load models.');
}

        models.value[provider.id] = result.models ?? [];
    } catch (e) {
 alert(e instanceof Error ? e.message : 'Could not load models.'); 
} finally {
 loadingModels.value = null; 
}
}
function providerById(id: number|null) {
 return props.providers.find((p) => p.id === Number(id)); 
}
</script>

<template>
<Head title="AI Providers" />
<div class="space-y-6 p-6">
    <PageHeader title="AI Providers" description="Configure Ollama, Venice, OpenAI, and feature-by-feature provider assignments without editing code." />

    <div class="overflow-hidden rounded-2xl border border-border bg-background shadow-sm">
        <div class="border-b border-border p-4 lg:hidden">
            <label for="ai-provider-section" class="mb-2 block text-sm font-medium">AI settings section</label>
            <select id="ai-provider-section" v-model="activeSection" class="h-11 w-full rounded-lg border border-input bg-background px-3 text-sm">
                <option v-for="section in sections" :key="section.key" :value="section.key">{{ section.title }}</option>
            </select>
        </div>
        <div class="lg:grid lg:grid-cols-[280px_minmax(0,1fr)]">
            <aside class="hidden border-r border-border bg-muted/20 p-3 lg:block">
                <div class="px-3 pb-3 pt-2">
                    <div class="flex items-center gap-2 text-sm font-semibold"><Settings2 class="h-4 w-4" /> AI Settings Sections</div>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">Select a section to review usage or update its settings.</p>
                </div>
                <nav class="space-y-1" aria-label="AI provider sections">
                    <button v-for="section in sections" :key="section.key" type="button"
                        :class="['group flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition', activeSection === section.key ? 'bg-background text-foreground shadow-sm ring-1 ring-border' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground']"
                        :aria-current="activeSection === section.key ? 'true' : undefined"
                        @click="activeSection = section.key">
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium">{{ section.title }}</div>
                            <div class="mt-1 text-xs text-muted-foreground">{{ section.description }}</div>
                        </div>
                        <ChevronRight :class="['h-4 w-4 shrink-0 transition', activeSection === section.key ? 'translate-x-0 text-foreground' : '-translate-x-1 opacity-0 group-hover:translate-x-0 group-hover:opacity-100']" />
                    </button>
                </nav>
            </aside>
            <section class="min-w-0">
    <Card v-show="activeSection === 'administration'" class="min-w-0 border-0 shadow-none">
        <CardHeader><CardTitle>AI administration</CardTitle><CardDescription>Customer access and request budgets. The global Feature List switch always takes precedence. Environment defaults apply until these settings are saved.</CardDescription></CardHeader>
        <CardContent>
            <form class="space-y-4" @submit.prevent="administration.put('/admin/ai-providers/administration', { preserveScroll: true })">
                <div class="space-y-2">
                    <label class="flex items-center gap-2"><input v-model="administration.customers" type="checkbox" /> Enable customer-facing assistance</label>
                    <label class="flex items-center gap-2"><input v-model="administration.guests" type="checkbox" /> Allow guest assistance</label>
                    <label class="flex items-center gap-2"><input v-model="administration.support" type="checkbox" /> Enable support request assistance</label>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label>Hourly per customer/IP<input v-model.number="administration.hourly" type="number" min="0" max="10000" required class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                    <label>Daily per customer/IP<input v-model.number="administration.daily" type="number" min="0" max="100000" required class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                    <label>Daily installation total<input v-model.number="administration.installation_daily" type="number" min="0" max="1000000" required class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                </div>
                <p class="text-sm text-muted-foreground">Zero blocks requests. Limits are cache-backed windows, not calendar-day or monetary limits. Failed customer requests count toward the budget.</p>
                <h3 class="font-semibold">Recorded spending limits (USD)</h3>
                <p class="text-sm text-muted-foreground">Blank disables a limit. Zero blocks all tracked AI requests. Limits use recorded estimates and reset at the beginning of the server day or calendar month. Unknown costs, internal retries and concurrent requests may exceed these limits; they are not a provider billing cap.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>Daily limit<input v-model.number="administration.daily_budget_usd" type="number" min="0" max="1000000" step="any" placeholder="Unlimited" class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                    <label>Monthly limit<input v-model.number="administration.monthly_budget_usd" type="number" min="0" max="1000000" step="any" placeholder="Unlimited" class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                </div>
                <h3 class="font-semibold">Usage history retention</h3>
                <label>Automatically delete records older than<select v-model.number="administration.retention_days" class="mt-1 w-full rounded-md border bg-background p-2"><option :value="0">Keep indefinitely (default)</option><option v-for="days in [32,60,90,180,365]" :key="days" :value="days">{{ days }} days</option></select></label>
                <p class="text-sm text-muted-foreground">Requires the Laravel scheduler. Deletion is permanent; export records before enabling retention. Current calendar-month records are preserved by the minimum 32-day retention.</p>
                <h3 class="font-semibold">Estimated cost rates (USD per million tokens)</h3>
                <p class="text-sm text-muted-foreground">Use exact returned model IDs. Rates apply to future recorded attempts only. Unpriced or incomplete token records have unknown cost. Estimates exclude unreported retries and other provider charges.</p>
                <div v-for="(rate, i) in administration.rates" :key="i" class="grid gap-2 rounded-md border p-3 sm:grid-cols-2 2xl:grid-cols-5">
                    <label>Provider<select v-model="rate.provider" required class="mt-1 w-full rounded-md border bg-background p-2"><option value="">Select provider</option><option v-for="p in providers" :key="p.id" :value="p.slug">{{ p.name }}</option><option v-for="slug in ['ollama', 'openai'].filter(slug => !providers.some(p => p.slug === slug))" :key="slug" :value="slug">{{ slug }} (legacy)</option></select></label>
                    <label>Model<Input v-model="rate.model" required maxlength="255" class="mt-1" /></label>
                    <label>Input USD<input v-model.number="rate.input_usd" required type="number" min="0" max="100000" step="any" class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                    <label>Output USD<input v-model.number="rate.output_usd" required type="number" min="0" max="100000" step="any" class="mt-1 w-full rounded-md border bg-background p-2" /></label>
                    <Button type="button" variant="outline" class="self-end" @click="administration.rates.splice(i, 1)">Remove rate</Button>
                </div>
                <Button type="button" variant="outline" :disabled="administration.rates.length >= 100" @click="addRate">Add model rate</Button>
                <div v-for="(error, key) in administration.errors" :key="key" class="text-sm text-destructive">{{ error }}</div>
                <div><Button type="submit" :disabled="administration.processing">Save AI administration settings</Button></div>
            </form>
        </CardContent>
    </Card>
    <Card v-show="activeSection === 'usage'" class="min-w-0 border-0 shadow-none">
        <CardHeader><CardTitle>AI gateway usage — last {{ props.usageFilters.days ?? 30 }} days</CardTitle><CardDescription>Recorded provider invocations, including asset and search analysis, fallback and connection tests. Internal retries and unknown charges may not be captured.</CardDescription></CardHeader>
        <CardContent class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <div v-for="(status, period) in budgetStatus" :key="period" class="rounded-md border p-3 space-y-1">
                    <h3 class="font-semibold capitalize">{{ period }} installation spending</h3>
                    <p>{{ money(String(status.spent)) }} / {{ status.limit === null ? 'No limit' : money(String(status.limit)) }}</p>
                    <p class="text-xs text-muted-foreground">{{ status.unpriced }} attempts with unknown cost in this period. Independent of report filters.</p>
                    <p v-if="budgetWarning(status)" role="status" class="text-sm font-medium text-destructive">{{ budgetWarning(status) }}</p>
                </div>
            </div>
            <form class="space-y-3 rounded-md border p-3" @submit.prevent="applyUsageFilters">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <label>Date range<select v-model.number="usageFilters.days" class="mt-1 w-full rounded-md border bg-background p-2"><option v-for="days in [7,30,60,90,180,365]" :key="days" :value="days">Last {{ days }} days</option></select></label>
                    <label>Feature<select v-model="usageFilters.feature" class="mt-1 w-full rounded-md border bg-background p-2"><option value="">All features</option><option v-for="f in features" :key="f.key" :value="f.key">{{ f.label }}</option><option value="asset_image_analysis">Asset image analysis</option><option value="search_term_analysis">Search intelligence</option><option value="provider_test">Provider connection test</option></select></label>
                    <label>Provider slug<Input v-model="usageFilters.provider" maxlength="120" placeholder="All providers" class="mt-1" /></label>
                    <label>Exact model ID<Input v-model="usageFilters.model" maxlength="255" placeholder="All models" class="mt-1" /></label>
                </div>
                <div class="flex flex-wrap gap-2"><Button type="submit">Apply filters</Button><Button type="button" variant="outline" @click="resetUsageFilters">Reset filters</Button><Button type="button" variant="outline" @click="exportUsage">Export filtered CSV</Button></div>
                <p class="text-xs text-muted-foreground">Export uses the last applied filters, including all matching records, not just the recent 50 displayed.</p>
            </form>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
                <div class="rounded-md border p-3">Attempts<div class="text-2xl font-semibold">{{ usageReport.totals.attempts }}</div></div>
                <div class="rounded-md border p-3">Successful<div class="text-2xl font-semibold">{{ usageReport.totals.successes ?? 0 }}</div></div>
                <div class="rounded-md border p-3">Failed<div class="text-2xl font-semibold">{{ usageReport.totals.attempts - (usageReport.totals.successes ?? 0) }}</div></div>
                <div class="rounded-md border p-3">Fallback attempts<div class="text-2xl font-semibold">{{ usageReport.totals.fallbacks ?? 0 }}</div></div>
                <div class="rounded-md border p-3">Reported tokens<div class="text-2xl font-semibold">{{ usageReport.totals.tokens ?? 'Unknown' }}</div></div>
            </div>
            <p>Known estimated cost: <strong>{{ money(usageReport.totals.estimated_usd) }}</strong> ({{ usageReport.totals.priced_records }} priced attempts out of {{ usageReport.totals.attempts }}; {{ usageReport.totals.token_records }} with reported total tokens).</p>
            <Button type="button" variant="outline" @click="router.reload({ only: ['usageReport', 'providers', 'budgetStatus'] })">Refresh usage</Button>
            <h3 class="font-semibold">By feature, provider and model (top 100)</h3>
            <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr class="border-b"><th class="p-2">Feature</th><th class="p-2">Provider / model</th><th class="p-2">Attempts</th><th class="p-2">Failed</th><th class="p-2">Fallbacks</th><th class="p-2">Tokens</th><th class="p-2">Known cost</th></tr></thead><tbody><tr v-for="(row, i) in usageReport.groups" :key="i" class="border-b"><td class="p-2">{{ featureLabel(row.feature) }}</td><td class="p-2">{{ row.provider }} / {{ row.model }}</td><td class="p-2">{{ row.attempts }}</td><td class="p-2">{{ row.attempts - (row.successes ?? 0) }}</td><td class="p-2">{{ row.fallbacks ?? 0 }}</td><td class="p-2">{{ row.tokens ?? 'Unknown' }}</td><td class="p-2">{{ money(row.estimated_usd) }} ({{ row.priced_records }}/{{ row.attempts }})</td></tr></tbody></table></div>
            <p v-if="!usageReport.groups.length" class="text-sm text-muted-foreground">No usage recorded yet.</p>
            <h3 class="font-semibold">Recent 50 provider attempts</h3>
            <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr class="border-b"><th class="p-2">Time (server)</th><th class="p-2">Feature</th><th class="p-2">Provider / model</th><th class="p-2">Result</th><th class="p-2">Tokens</th><th class="p-2">Duration</th></tr></thead><tbody><tr v-for="row in usageReport.recent" :key="row.id" class="border-b"><td class="p-2">{{ row.created_at }}</td><td class="p-2">{{ featureLabel(row.feature) }}</td><td class="p-2">{{ row.provider }} / {{ row.model }}</td><td class="p-2">{{ Number(row.succeeded) ? 'Success' : 'Failed' }}{{ Number(row.is_fallback) ? ' (fallback)' : '' }}</td><td class="p-2">{{ row.total_tokens ?? 'Unknown' }}</td><td class="p-2">{{ row.duration_ms }} ms</td></tr></tbody></table></div>
        </CardContent>
    </Card>

    <Card v-show="activeSection === 'assignments'" class="min-w-0 border-0 shadow-none">
        <CardHeader><CardTitle>Feature assignments</CardTitle><CardDescription>Choose a primary provider and optional fallback for each AI feature.</CardDescription></CardHeader>
        <CardContent>
            <form class="space-y-5" @submit.prevent="assignmentForm.put('/admin/ai-providers/assignments', { preserveScroll: true })">
                <div v-for="(feature, index) in props.features" :key="feature.key" class="rounded-lg border p-4">
                    <h3 class="font-semibold">{{ feature.label }}</h3>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2 2xl:grid-cols-5">
                        <label class="text-sm font-medium">Primary provider<select v-model.number="assignmentForm.assignments[index].primary_provider_id" class="mt-1 w-full rounded-md border bg-background p-2"><option :value="null">Unconfigured — select a provider</option><option v-for="p in providers.filter(x => x.is_enabled)" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
                        <label class="text-sm font-medium">Primary model<Input v-model="assignmentForm.assignments[index].primary_model" class="mt-1" :placeholder="providerById(assignmentForm.assignments[index].primary_provider_id)?.default_model ?? 'Provider default'" /></label>
                        <label class="flex items-center gap-2 pt-7 text-sm font-medium"><input v-model="assignmentForm.assignments[index].fallback_enabled" type="checkbox" /> Enable fallback</label>
                        <label class="text-sm font-medium">Fallback provider<select v-model.number="assignmentForm.assignments[index].fallback_provider_id" :disabled="!assignmentForm.assignments[index].fallback_enabled" class="mt-1 w-full rounded-md border bg-background p-2"><option :value="null">None</option><option v-for="p in providers.filter(x => x.is_enabled && x.id !== assignmentForm.assignments[index].primary_provider_id)" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
                        <label class="text-sm font-medium">Fallback model<Input v-model="assignmentForm.assignments[index].fallback_model" :disabled="!assignmentForm.assignments[index].fallback_enabled" class="mt-1" placeholder="Provider default" /></label>
                    </div>
                </div>
                <Button type="submit" :disabled="assignmentForm.processing">Save feature assignments</Button>
            </form>
        </CardContent>
    </Card>

    <Card v-show="activeSection === 'test'" class="min-w-0 border-0 shadow-none">
        <CardHeader><CardTitle>Field assistance test</CardTitle><CardDescription>Save the reusable field assistance provider assignment in Feature assignments, then test the writing assistant using non-sensitive sample text. This sample is not saved.</CardDescription></CardHeader>
        <CardContent class="space-y-3">
            <label class="grid gap-1 text-sm">Sample text<textarea v-model="assistanceSample" rows="4" class="rounded-md border bg-background p-2" /></label>
            <AiAssistButton v-model="assistanceSample" field="Sample text" />
        </CardContent>
    </Card>

    <div v-show="activeSection === 'providers'" class="min-w-0 space-y-5 p-4 sm:p-6">
        <p v-if="!providers.length" class="text-sm text-muted-foreground">No providers configured. Use Add provider to create one.</p>
        <Card v-for="(provider, index) in providers" :key="provider.id">
            <CardHeader><div class="flex flex-wrap items-start justify-between gap-3"><div><CardTitle>{{ provider.name }}</CardTitle><CardDescription>{{ provider.driver }} · {{ provider.last_test_status ?? 'Not tested' }}<span v-if="provider.last_test_message"> · {{ provider.last_test_message }}</span></CardDescription></div><div class="flex gap-2"><Button variant="outline" type="button" :disabled="testing === provider.id" @click="testProvider(provider)">{{ testing === provider.id ? 'Testing…' : 'Test connection' }}</Button><Button variant="outline" type="button" :disabled="loadingModels === provider.id" @click="loadModels(provider)">{{ loadingModels === provider.id ? 'Loading…' : 'Load models' }}</Button></div></div></CardHeader>
            <CardContent><form class="grid gap-4 xl:grid-cols-3" @submit.prevent="saveProvider(provider,index)">
                <div><Label>Name</Label><Input v-model="providerForms[index].name" /></div><div><Label>Slug</Label><Input v-model="providerForms[index].slug" /></div><div><Label>Driver</Label><select v-model="providerForms[index].driver" class="mt-1 w-full rounded-md border bg-background p-2"><option value="ollama">Ollama</option><option value="venice">Venice</option><option value="openai">OpenAI</option></select></div>
                <div class="xl:col-span-2"><Label>Base URL</Label><Input v-model="providerForms[index].base_url" /></div><div><Label>API key</Label><Input v-model="providerForms[index].api_key" type="password" :placeholder="provider.api_key_masked ?? 'Enter API key'" /></div>
                <div><Label>Default model</Label><Input v-model="providerForms[index].default_model" :list="`models-${provider.id}`" /><datalist :id="`models-${provider.id}`"><option v-for="m in models[provider.id] ?? []" :key="m.id" :value="m.id" /></datalist></div>
                <div><Label>Connect timeout</Label><Input v-model.number="providerForms[index].connect_timeout_seconds" type="number" /></div><div><Label>Response timeout</Label><Input v-model.number="providerForms[index].timeout_seconds" type="number" /></div>
                <div><Label>Retries</Label><Input v-model.number="providerForms[index].retry_times" type="number" /></div><label class="flex items-center gap-2 pt-7"><input v-model="providerForms[index].is_enabled" type="checkbox" /> Enabled</label><label class="flex items-center gap-2 pt-7"><input v-model="providerForms[index].streaming_enabled" type="checkbox" /> Streaming</label>
                <div class="xl:col-span-3"><Button type="submit" :disabled="providerForms[index].processing">Save provider</Button></div>
            </form></CardContent>
        </Card>
    </div>

    <Card v-show="activeSection === 'add-provider'" class="min-w-0 border-0 shadow-none"><CardHeader><CardTitle>Add provider</CardTitle><CardDescription>Add another OpenAI-compatible or Ollama provider.</CardDescription></CardHeader><CardContent><form class="grid gap-4 xl:grid-cols-3" @submit.prevent="createProvider"><div><Label>Name</Label><Input v-model="createForm.name" /></div><div><Label>Slug</Label><Input v-model="createForm.slug" /></div><div><Label>Driver</Label><select v-model="createForm.driver" class="mt-1 w-full rounded-md border bg-background p-2"><option value="venice">Venice</option><option value="openai">OpenAI</option><option value="ollama">Ollama</option></select></div><div class="xl:col-span-2"><Label>Base URL</Label><Input v-model="createForm.base_url" /></div><div><Label>API key</Label><Input v-model="createForm.api_key" type="password" /></div><div><Label>Default model</Label><Input v-model="createForm.default_model" /></div><div><Label>Connect timeout</Label><Input v-model.number="createForm.connect_timeout_seconds" type="number" /></div><div><Label>Response timeout</Label><Input v-model.number="createForm.timeout_seconds" type="number" /></div><div><Label>Retries</Label><Input v-model.number="createForm.retry_times" type="number" /></div><label class="flex items-center gap-2 pt-7"><input v-model="createForm.is_enabled" type="checkbox" /> Enabled</label><div class="xl:col-span-3"><Button type="submit" :disabled="createForm.processing">Add provider</Button></div></form></CardContent></Card>
            </section>
        </div>
    </div>
</div>
</template>
