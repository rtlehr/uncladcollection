<script setup lang="ts">
import RichTextEditor from '@/components/admin/RichTextEditorV2.vue';
import AiAssistButton from '@/components/ai/AiAssistButton.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { RotateCcw, Send } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/Components/Shared/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type Revision = {
    id: number;
    revision_number: number;
    created_at: string;
    created_by?: { id: number; name: string } | null;
};

type EmailTemplate = {
    id: number;
    key: string;
    name: string;
    category: string;
    description: string | null;
    subject: string;
    preview_text: string | null;
    body_html: string;
    body_text: string | null;
    variables: string[];
    required_variables: string[];
    is_transactional: boolean;
    is_active: boolean;
    revisions: Revision[];
};

const props = defineProps<{ template: EmailTemplate; defaultTestRecipient?: string | null }>();
const testEmail = ref(props.defaultTestRecipient ?? '');
const testError = ref('');

const form = useForm({
    subject: props.template.subject,
    preview_text: props.template.preview_text ?? '',
    body_html: props.template.body_html,
    body_text: props.template.body_text ?? '',
    is_active: props.template.is_active,
});

type DraftField = 'subject' | 'preview_text' | 'body_html' | 'body_text';
type Preview = { subject: string; previewText: string | null; html: string; text: string; problems: { missing: string[]; unknown: string[] } };
const preview = ref<Preview | null>(null);
const previewError = ref('');
const previewBusy = ref(false);
const previewDevice = ref<'desktop' | 'mobile'>('desktop');
const previewFormat = ref<'html' | 'text'>('html');
const variableTarget = ref<DraftField>('body_html');
const bodyEditor = ref<InstanceType<typeof RichTextEditor> | null>(null);
const testBusy = ref(false);
const variables = computed(() => [...new Set(['site_name', ...props.template.variables, ...props.template.required_variables])]);
const draft = computed(() => ({ subject: form.subject, preview_text: form.preview_text, body_html: form.body_html, body_text: form.body_text }));
const presentVariables = computed(() => new Set(Array.from(Object.values(draft.value).join('\n').matchAll(/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/g), match => match[1])));
const missingVariables = computed(() => props.template.required_variables.filter(variable => !presentVariables.value.has(variable)));
const unknownVariables = computed(() => [...presentVariables.value].filter(variable => !variables.value.includes(variable)));
const invalidDraft = computed(() => missingVariables.value.length > 0 || unknownVariables.value.length > 0);
let previewTimer: ReturnType<typeof setTimeout> | undefined;
let previewRequest: AbortController | undefined;
let generation = 0;

async function refreshPreview() {
    clearTimeout(previewTimer);
    previewRequest?.abort();
    const request = new AbortController();
    previewRequest = request;
    const current = ++generation;
    previewBusy.value = true;
    previewError.value = '';
    try {
        const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
        const response = await fetch(`/admin/communications/email-templates/${props.template.id}/preview`, {
            method: 'POST', credentials: 'same-origin', signal: request.signal,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(cookie ? {'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))} : {}), 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
            body: JSON.stringify(draft.value),
        });
        if (!response.ok) throw new Error('Unable to render preview. Check content length and permissions, then retry.');
        const result = await response.json() as Preview;
        if (current === generation) preview.value = result;
    } catch (error) {
        if (current === generation && !request.signal.aborted) {
            preview.value = null;
            previewError.value = error instanceof Error ? error.message : 'Unable to render preview.';
        }
    } finally {
        if (current === generation) previewBusy.value = false;
    }
}
watch(draft, () => {
    clearTimeout(previewTimer);
    previewRequest?.abort();
    generation++;
    previewBusy.value = true;
    previewTimer = setTimeout(refreshPreview, 450);
}, { immediate: true });
onBeforeUnmount(() => { clearTimeout(previewTimer); generation++; previewRequest?.abort(); });

function selectVariable(event: Event, field: DraftField) {
    const select = event.target as HTMLSelectElement;
    const variable = select.value;
    select.value = '';
    if (!variables.value.includes(variable)) return;
    variableTarget.value = field;
    insertVariable(variable, field);
}

function insertVariable(variable: string, field: DraftField = variableTarget.value) {
    if (field === 'body_html') {
        bodyEditor.value?.insertTemplateVariable(variable);
        return;
    }
    const element = document.getElementById(field);
    const value = form[field];
    const token = `{{ ${variable} }}`;
    const start = element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement ? element.selectionStart ?? value.length : value.length;
    const end = element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement ? element.selectionEnd ?? start : start;
    form[field] = value.slice(0, start) + token + value.slice(end);
    if (element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement) {
        requestAnimationFrame(() => { element.focus(); element.setSelectionRange(start + token.length, start + token.length); });
    }
}

function submit(): void {
    form.put(`/admin/communications/email-templates/${props.template.id}`, { preserveScroll: true });
}

function restoreDefault(): void {
    if (!confirm('Restore the code-provided system default? The current version will remain in revision history.')) {
return;
}

    router.post(`/admin/communications/email-templates/${props.template.id}/restore`, {}, { preserveScroll: true, onSuccess: () => {
        form.defaults({ subject: props.template.subject, preview_text: props.template.preview_text ?? '', body_html: props.template.body_html, body_text: props.template.body_text ?? '', is_active: props.template.is_active });
        form.reset();
    } });
}

function sendTest(): void {
    testError.value = '';

    if (!testEmail.value.trim()) {
        testError.value = 'Enter an email address.';

        return;
    }

    router.post(
        `/admin/communications/email-templates/${props.template.id}/test`,
        { email: testEmail.value, draft: draft.value },
        { preserveScroll: true, onStart: () => { testBusy.value = true; }, onFinish: () => { testBusy.value = false; }, onError: (errors) => (testError.value = String(errors.email ?? Object.values(errors)[0] ?? 'Unable to send test email.')) },
    );
}
</script>

<template>
    <Head :title="`Edit ${template.name}`" />

    <div class="space-y-6 p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <PageHeader :title="template.name" :description="template.description ?? 'Manage this email template.'" />
            <Link href="/admin/communications/email-templates"><Button variant="outline">Back to templates</Button></Link>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
            <form class="space-y-6" @submit.prevent="submit">
                <Card>
                    <CardHeader>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <CardTitle>Template content</CardTitle>
                                <p class="mt-1 font-mono text-xs text-muted-foreground">{{ template.key }}</p>
                            </div>
                            <div class="flex gap-2">
                                <Badge variant="outline">{{ template.category }}</Badge>
                                <Badge v-if="template.is_transactional">Transactional</Badge>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-5">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Label for="subject">Subject</Label>
                                <select aria-label="Insert template variable into subject" class="max-w-full rounded-md border bg-background px-3 py-1.5 text-sm" :disabled="form.processing" @change="selectVariable($event, 'subject')">
                                    <option value="">Insert variable…</option>
                                    <option v-for="variable in variables" :key="variable" :value="variable" v-text="`{{ ${variable} }}${template.required_variables.includes(variable) ? ' (required)' : ''}`" />
                                </select>
                            </div>
                            <Input id="subject" v-model="form.subject" @focus="variableTarget = 'subject'" />
                            <AiAssistButton v-model="form.subject" field="Email template subject" :max-length="255" single-line preserve-template-variables :allowed-actions="['rewrite','proofread','shorten','expand']" :disabled="form.processing || !form.subject.trim()" />
                            <InputError :message="form.errors.subject" />
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Label for="preview_text">Preview text</Label>
                                <select aria-label="Insert template variable into preview text" class="max-w-full rounded-md border bg-background px-3 py-1.5 text-sm" :disabled="form.processing" @change="selectVariable($event, 'preview_text')">
                                    <option value="">Insert variable…</option>
                                    <option v-for="variable in variables" :key="variable" :value="variable" v-text="`{{ ${variable} }}${template.required_variables.includes(variable) ? ' (required)' : ''}`" />
                                </select>
                            </div>
                            <Input id="preview_text" v-model="form.preview_text" @focus="variableTarget = 'preview_text'" />
                            <AiAssistButton v-model="form.preview_text" field="Email template preview text" :max-length="255" single-line preserve-template-variables :allowed-actions="['rewrite','proofread','shorten','expand']" :disabled="form.processing || !form.preview_text.trim()" />
                            <InputError :message="form.errors.preview_text" />
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Label>HTML body</Label>
                                <select aria-label="Insert template variable into html body" class="max-w-full rounded-md border bg-background px-3 py-1.5 text-sm" :disabled="form.processing" @change="selectVariable($event, 'body_html')">
                                    <option value="">Insert variable…</option>
                                    <option v-for="variable in variables" :key="variable" :value="variable" v-text="`{{ ${variable} }}${template.required_variables.includes(variable) ? ' (required)' : ''}`" />
                                </select>
                            </div>
                            <div @focusin="variableTarget = 'body_html'">
                                <RichTextEditor ref="bodyEditor" v-model="form.body_html" email-mode />
                            </div>
                            <AiAssistButton v-model="form.body_html" field="Email template HTML body (preserve markup and template variables)" :max-length="20000" preserve-template-variables :allowed-actions="['rewrite','proofread','shorten','expand']" :disabled="form.processing || !form.body_html.trim()" />
                            <InputError :message="form.errors.body_html" />
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Label for="body_text">Plain-text fallback</Label>
                                <select aria-label="Insert template variable into plain-text fallback" class="max-w-full rounded-md border bg-background px-3 py-1.5 text-sm" :disabled="form.processing" @change="selectVariable($event, 'body_text')">
                                    <option value="">Insert variable…</option>
                                    <option v-for="variable in variables" :key="variable" :value="variable" v-text="`{{ ${variable} }}${template.required_variables.includes(variable) ? ' (required)' : ''}`" />
                                </select>
                            </div>
                            <Textarea id="body_text" v-model="form.body_text" @focus="variableTarget = 'body_text'" class="min-h-52 font-mono text-xs" />
                            <AiAssistButton v-model="form.body_text" field="Email template plain-text fallback" :max-length="20000" preserve-template-variables :allowed-actions="['rewrite','proofread','shorten','expand']" :disabled="form.processing || !form.body_text.trim()" />
                            <InputError :message="form.errors.body_text" />
                        </div>

                        <label class="flex items-center gap-3 rounded-lg border p-4">
                            <input v-model="form.is_active" type="checkbox" class="h-4 w-4" />
                            <span>
                                <span class="block text-sm font-medium">Template is active</span>
                                <span class="block text-xs text-muted-foreground">Disabled templates fall back to the code-provided default.</span>
                            </span>
                        </label>

                        <div class="flex flex-wrap justify-between gap-3 border-t pt-5">
                            <Button type="button" variant="outline" class="gap-2" @click="restoreDefault">
                                <RotateCcw class="h-4 w-4" /> Restore default
                            </Button>
                            <Button type="submit" :disabled="form.processing || invalidDraft">Save template</Button>
                        </div>
                    </CardContent>
                </Card>
            </form>

            <div class="space-y-6">
                <Card>
                    <CardHeader><CardTitle>Available variables</CardTitle><p class="text-xs text-muted-foreground">Use the dropdown beside any content field, or choose a destination below and click a variable.</p></CardHeader>
                    <CardContent class="space-y-3">
                        <Label for="variable-target">Insert into</Label>
                        <select id="variable-target" v-model="variableTarget" class="w-full rounded-md border bg-background p-2 text-sm">
                            <option value="subject">Subject</option><option value="preview_text">Preview text</option><option value="body_html">HTML body</option><option value="body_text">Plain-text body</option>
                        </select>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="variable in variables" :key="variable" type="button" class="rounded border bg-muted px-2 py-1 font-mono text-xs hover:bg-accent" @mousedown.prevent @click="insertVariable(variable)" v-text="`{{ ${variable} }}`" />
                        </div>
                        <p class="text-xs text-muted-foreground">Required: {{ template.required_variables.join(', ') || 'None' }}</p>
                        <p v-if="missingVariables.length" class="text-sm text-destructive">Missing: {{ missingVariables.join(', ') }}</p>
                        <p v-if="unknownVariables.length" class="text-sm text-destructive">Unknown: {{ unknownVariables.join(', ') }}</p>
                        <p v-if="!invalidDraft" class="text-xs text-muted-foreground">All recognized placeholders are valid.</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>Send test email</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <p class="text-xs text-muted-foreground">Uses current editor content, even when unsaved or inactive. Email safety settings still apply.</p>
                        <Input v-model="testEmail" type="email" placeholder="you@example.com" />
                        <p v-if="testError" class="text-sm text-destructive">{{ testError }}</p>
                        <Button type="button" variant="outline" class="w-full gap-2" :disabled="testBusy || invalidDraft" @click="sendTest">
                            <Send class="h-4 w-4" /> {{ testBusy ? 'Sending…' : 'Send draft test' }}
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>Revision history</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <div v-for="revision in template.revisions" :key="revision.id" class="rounded-lg border p-3 text-sm">
                            <p class="font-medium">Revision {{ revision.revision_number }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ new Date(revision.created_at).toLocaleString() }}
                                <span v-if="revision.created_by"> · {{ revision.created_by.name }}</span>
                            </p>
                        </div>
                        <p v-if="!template.revisions.length" class="text-sm text-muted-foreground">No previous revisions yet.</p>
                    </CardContent>
                </Card>
            </div>
        </div>
        <Card>
            <CardHeader>
                <CardTitle>Live branded preview</CardTitle>
                <p class="text-sm text-muted-foreground">Sample data and current branding. Links and remote images are disabled in this browser preview. Email clients may render differently.</p>
            </CardHeader>
            <CardContent class="space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <Button type="button" :variant="previewDevice === 'desktop' ? 'default' : 'outline'" @click="previewDevice = 'desktop'">Desktop</Button>
                    <Button type="button" :variant="previewDevice === 'mobile' ? 'default' : 'outline'" @click="previewDevice = 'mobile'">Mobile</Button>
                    <Button type="button" :variant="previewFormat === 'html' ? 'default' : 'outline'" @click="previewFormat = 'html'">HTML</Button>
                    <Button type="button" :variant="previewFormat === 'text' ? 'default' : 'outline'" @click="previewFormat = 'text'">Plain text</Button>
                    <Button type="button" variant="outline" @click="refreshPreview">Refresh</Button>
                    <span v-if="previewBusy" class="text-sm text-muted-foreground">Updating preview…</span>
                </div>
                <p v-if="previewError" role="alert" class="text-sm text-destructive">{{ previewError }}</p>
                <div v-if="preview" class="space-y-2" :class="{ 'opacity-60': previewBusy }">
                    <div class="rounded border p-3 text-sm"><p><strong>Subject:</strong> {{ preview.subject }}</p><p><strong>Preview text:</strong> {{ preview.previewText || 'None' }}</p></div>
                    <div class="mx-auto w-full overflow-hidden rounded border bg-white" :class="previewDevice === 'mobile' ? 'max-w-[375px]' : 'max-w-[760px]'">
                        <iframe v-if="previewFormat === 'html'" title="Isolated email preview" sandbox="" referrerpolicy="no-referrer" :srcdoc="preview.html" class="block h-[620px] w-full" />
                        <pre v-else class="whitespace-pre-wrap break-words p-4 text-sm text-black">{{ preview.text }}</pre>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
