<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/Components/Shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    settings: {
        sender_name: string | null;
        sender_email: string | null;
        reply_to_name: string | null;
        reply_to_email: string | null;
        default_test_recipient: string | null;
        delivery_mode: string;
        redirect_recipient: string | null;
    };
    policy: { mode: string; recipient: string | null; locked: boolean };
    mailer: string;
    fallbacks: { sender_name: string | null; sender_email: string | null };
}>();

const form = useForm({
    delivery_mode: props.settings.delivery_mode ?? 'normal',
    redirect_recipient: props.settings.redirect_recipient ?? '',
    sender_name: props.settings.sender_name ?? '',
    sender_email: props.settings.sender_email ?? '',
    reply_to_name: props.settings.reply_to_name ?? '',
    reply_to_email: props.settings.reply_to_email ?? '',
    default_test_recipient: props.settings.default_test_recipient ?? '',
});

// Display the effective environment policy without overwriting saved database settings.
const displayedMode = computed({
    get: () => props.policy.locked ? props.policy.mode : form.delivery_mode,
    set: (value: string) => { if (!props.policy.locked) form.delivery_mode = value; },
});
const displayedRecipient = computed({
    get: () => props.policy.locked ? (props.policy.recipient ?? '') : form.redirect_recipient,
    set: (value: string) => { if (!props.policy.locked) form.redirect_recipient = value; },
});

const smtp = useForm<{ smtp?: string }>({});
const testSmtp = () => smtp.post('/admin/communications/settings/test-smtp', { preserveScroll: true });
const submit = () => form.put('/admin/communications/settings', { preserveScroll: true });
</script>

<template>
    <Head title="Communication Settings" />
    <div class="space-y-6 p-6">
        <PageHeader title="Communication Settings" description="Manage the sender identity, reply-to address, and default test recipient used by customer emails." />
        <div class="flex flex-wrap gap-2">
            <Link href="/admin/communications/email-templates"><Button variant="outline">Email templates</Button></Link>
            <Link href="/admin/communications/delivery-activity"><Button variant="outline">Delivery activity</Button></Link>
        </div>

        <form class="max-w-4xl space-y-6" @submit.prevent="submit">
            <Card>
                <CardHeader><CardTitle>Sender</CardTitle><CardDescription>Leave these blank to use the mail settings from the environment. Current fallback: {{ fallbacks.sender_name }} &lt;{{ fallbacks.sender_email }}&gt;.</CardDescription></CardHeader>
                <CardContent class="grid gap-5 md:grid-cols-2">
                    <div class="space-y-2"><Label for="sender_name">Sender name</Label><Input id="sender_name" v-model="form.sender_name" /><p class="text-sm text-destructive">{{ form.errors.sender_name }}</p></div>
                    <div class="space-y-2"><Label for="sender_email">Sender email</Label><Input id="sender_email" v-model="form.sender_email" type="email" /><p class="text-sm text-destructive">{{ form.errors.sender_email }}</p></div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>Replies and testing</CardTitle><CardDescription>Replies can be directed to a monitored support inbox. The test recipient is prefilled when administrators send template tests.</CardDescription></CardHeader>
                <CardContent class="grid gap-5 md:grid-cols-2">
                    <div class="space-y-2"><Label for="reply_to_name">Reply-to name</Label><Input id="reply_to_name" v-model="form.reply_to_name" /><p class="text-sm text-destructive">{{ form.errors.reply_to_name }}</p></div>
                    <div class="space-y-2"><Label for="reply_to_email">Reply-to email</Label><Input id="reply_to_email" v-model="form.reply_to_email" type="email" /><p class="text-sm text-destructive">{{ form.errors.reply_to_email }}</p></div>
                    <div class="space-y-2 md:col-span-2"><Label for="default_test_recipient">Default test recipient</Label><Input id="default_test_recipient" v-model="form.default_test_recipient" type="email" /><p class="text-sm text-destructive">{{ form.errors.default_test_recipient }}</p></div>
                </CardContent>
            </Card>
            <Card>
                <CardHeader><CardTitle>Email delivery safety</CardTitle><CardDescription>Applies to outgoing Laravel email, including queued messages and test emails. Redirected messages can contain real customer information and account links. Use a trusted test inbox.</CardDescription></CardHeader>
                <CardContent class="space-y-4">
                    <div v-if="props.policy.mode !== 'normal' || props.policy.locked" class="rounded-md border p-3 font-medium" role="status">Effective mode: {{ props.policy.mode }} {{ props.policy.recipient ?? '' }} <span v-if="props.policy.locked">(locked by environment)</span></div>
                    <Label for="delivery_mode">Delivery mode</Label>
                    <select id="delivery_mode" v-model="displayedMode" class="block w-full rounded-md border bg-background p-2" :disabled="props.policy.locked">
                        <option value="normal">Normal delivery</option><option value="redirect">Redirect all emails</option><option value="log">Log only (routing metadata)</option><option value="disabled">Disabled</option>
                    </select>
                    <p v-if="props.policy.locked" class="text-sm text-muted-foreground">Showing the effective environment settings. Saved delivery settings are unchanged and will apply when the environment lock is removed.</p>
                    <p class="text-sm text-destructive">{{ form.errors.delivery_mode }}</p>
                    <div v-if="displayedMode === 'redirect'" class="space-y-2"><Label for="redirect_recipient">Redirect recipient</Label><Input id="redirect_recipient" v-model="displayedRecipient" type="email" :disabled="props.policy.locked" /><p class="text-sm text-destructive">{{ form.errors.redirect_recipient }}</p></div>
                    <p class="text-sm text-muted-foreground">Log only and disabled suppress delivery. Routing audit records are available in Delivery activity. Environment locks take precedence over saved settings.</p>
                </CardContent>
            </Card>
            <Button type="submit" :disabled="form.processing">Save communication settings</Button>
        </form>
        <Card class="max-w-4xl"><CardHeader><CardTitle>SMTP diagnostics</CardTitle><CardDescription>Current mailer: {{ props.mailer }}. Tests the configured SMTP connection without sending email. Credentials remain in the environment.</CardDescription></CardHeader><CardContent><Button type="button" variant="outline" :disabled="smtp.processing || props.mailer !== 'smtp'" @click="testSmtp">Test SMTP connection</Button><p class="text-sm text-destructive">{{ smtp.errors.smtp }}</p></CardContent></Card>
    </div>
</template>
