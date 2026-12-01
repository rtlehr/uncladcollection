<?php

namespace App\Services\Communications;

use App\Models\CommunicationSetting;
use App\Models\EmailDeliveryLog;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\Address;

class EmailDeliverySafety
{
    public function settings(): ?CommunicationSetting
    {
        return Schema::hasTable('communication_settings') ? CommunicationSetting::query()->first() : null;
    }

    public function policy(?CommunicationSetting $settings = null): array
    {
        $settings ??= $this->settings();
        $lock = config('mail.safety_mode');
        $locked = $lock !== null && $lock !== '';
        $mode = $locked ? $lock : ($settings?->delivery_mode ?? 'normal');
        $recipient = $locked ? config('mail.safety_recipient') : $settings?->redirect_recipient;
        if (! in_array($mode, ['normal', 'redirect', 'log', 'disabled'], true)) {
            $mode = 'disabled';
        }
        if ($mode === 'redirect' && ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $mode = 'disabled';
        }
        return ['mode' => $mode, 'recipient' => $mode === 'redirect' ? $recipient : null, 'locked' => $locked];
    }

    public function handle(MessageSending $event): ?bool
    {
        $settings = $this->settings();
        $policy = $this->policy($settings);
        $message = $event->message;
        // Resolve the current identity at send time, including long-running workers.
        if ($settings?->sender_email || $settings?->sender_name) {
            $from = $message->getFrom()[0] ?? null;
            $address = $settings->sender_email ?: ($from?->getAddress() ?? config('mail.from.address'));
            $name = $settings->sender_name ?: ($from?->getName() ?? '');
            $message->from(new Address($address, $name));
        }
        if ($settings?->reply_to_email) {
            $message->replyTo(new Address($settings->reply_to_email, $settings->reply_to_name ?? ''));
        }
        if ($policy['mode'] === 'normal') {
            return null;
        }
        $original = [];
        foreach (['to' => $message->getTo(), 'cc' => $message->getCc(), 'bcc' => $message->getBcc()] as $kind => $addresses) {
            $original[$kind] = array_map(fn (Address $address) => $address->getAddress(), $addresses);
        }
        // Audit only routing metadata; never store bodies, reset links or credentials.
        // A redirect record indicates an attempted route, not confirmed delivery.
        EmailDeliveryLog::query()->create([
            'template_key' => 'system.email_safety',
            'recipient_email' => $original['to'][0] ?? $original['cc'][0] ?? $original['bcc'][0] ?? '(none)',
            'subject' => 'Email safety policy: '.$policy['mode'],
            'status' => $policy['mode'] === 'redirect' ? 'redirected' : 'suppressed',
            'context' => ['safety_mode' => $policy['mode'], 'intended_recipients' => $original, 'actual_recipient' => $policy['recipient']],
        ]);
        if ($policy['mode'] !== 'redirect') {
            return false;
        }
        // Remove every original envelope recipient, including blind copies.
        foreach (['To', 'Cc', 'Bcc', 'Resent-To', 'Resent-Cc', 'Resent-Bcc'] as $header) {
            $message->getHeaders()->remove($header);
        }
        $message->to($policy['recipient']);
        return null;
    }
}
