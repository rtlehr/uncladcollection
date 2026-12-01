<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCommunicationSettingsRequest;
use App\Models\CommunicationSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CommunicationSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Admin/Communications/Settings/Edit', [
            'settings' => CommunicationSetting::current(),
            'policy' => app(\App\Services\Communications\EmailDeliverySafety::class)->policy(),
            'mailer' => config('mail.default'),
            'fallbacks' => [
                'sender_name' => config('mail.from.name'),
                'sender_email' => config('mail.from.address'),
            ],
        ]);
    }

    public function testSmtp(): RedirectResponse
    {
        if (config('mail.default') !== 'smtp') {
            return back()->withErrors(['smtp' => 'The default mailer is not SMTP.']);
        }
        try {
            $transport = \Illuminate\Support\Facades\Mail::mailer('smtp')->getSymfonyTransport();
            if (! $transport instanceof \Symfony\Component\Mailer\Transport\Smtp\SmtpTransport) {
                return back()->withErrors(['smtp' => 'The configured transport is not SMTP.']);
            }
            $stream = $transport->getStream();
            if ($stream instanceof \Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream) {
                $stream->setTimeout(10);
            }
            $transport->start();
            $transport->stop();
        } catch (\Throwable) {
            return back()->withErrors(['smtp' => 'SMTP connection or authentication failed. Check the environment configuration.']);
        }
        return back()->with('success', 'SMTP connection test succeeded. No email was sent.');
    }

    public function update(UpdateCommunicationSettingsRequest $request): RedirectResponse
    {
        CommunicationSetting::current()->update([
            ...$request->validated(),
            'updated_by_user_id' => $request->user()?->id,
        ]);

        return back()->with('success', 'Communication settings updated.');
    }
}
