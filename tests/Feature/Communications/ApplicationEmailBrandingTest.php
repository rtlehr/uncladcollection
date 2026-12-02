<?php

use App\Models\EmailTemplate;
use App\Models\User;
use App\Notifications\CustomerAccountNotification;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Auth\Notifications\ResetPassword;

it('uses the editable branded password reset template with the original broker token', function () {
    $this->seed(EmailTemplateSeeder::class);
    $user = User::factory()->create();
    $template = EmailTemplate::query()->where('key', 'account.password_reset')->firstOrFail();
    $template->update(['subject' => 'Reset for {{ customer_name }}']);
    $token = 'sample-reset-token';
    $mail = (new ResetPassword($token))->toMail($user);
    $url = url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
    expect($mail->subject)->toBe('Reset for '.$user->name)
        ->and($mail->view['html'])->toBe('emails.templated')
        ->and($mail->viewData['template']->html)->toContain(e($url))
        ->and($mail->viewData['template']->text)->toContain($url);
});

it('brands generic optional notifications and preserves their unsubscribe link while escaping content', function () {
    $user = User::factory()->create(['name' => '<Sample>']);
    $notification = new CustomerAccountNotification('discovery', 'New assets', '<script>example</script>', 'https://example.com/details?a=1&b=2', 'View <details>');
    $mail = $notification->toMail($user);
    $rendered = $mail->viewData['template'];
    expect($mail->view['html'])->toBe('emails.templated')
        ->and($rendered->html)->toContain('&lt;Sample&gt;', '&lt;script&gt;', 'a=1&amp;b=2', 'View &lt;details&gt;')
        ->not->toContain('<script>')
        ->and($mail->viewData['unsubscribeUrl'])->toContain('signature=');
    expect(view('emails.templated-text', $mail->viewData)->render())
        ->toContain($mail->viewData['unsubscribeUrl'], 'Hello <Sample>.', '<script>example</script>', 'View <details>: https://example.com/details?a=1&b=2')
        ->not->toContain('&amp;', '&lt;Sample&gt;');
});

it('does not introduce unsubscribe links or unsafe action URLs in transactional fallback emails', function () {
    $user = User::factory()->create();
    $mail = (new CustomerAccountNotification('security', 'Account notice', 'Security update', 'javascript:alert(1)'))->toMail($user);
    expect($mail->viewData['unsubscribeUrl'])->toBeNull()
        ->and($mail->viewData['template']->html)->not->toContain('javascript:')
        ->and($mail->viewData['template']->text)->not->toContain('javascript:');
});

it('renders guest support notifications addressed by email and name', function () {
    $ticket = \App\Models\SupportTicket::factory()->guest()->create([
        'guest_email' => 'guest@example.com', 'guest_name' => 'Guest Reader',
    ]);
    $notifiable = (new \Illuminate\Notifications\AnonymousNotifiable)->route('mail', ['guest@example.com' => 'Guest Reader']);
    $notification = new \App\Notifications\SupportTicketCreatedNotification($ticket, 'sample-token');
    $mail = $notification->toMail($notifiable);
    expect($mail->viewData['template']->html)->toContain('Guest Reader');
    expect(\App\Models\EmailDeliveryLog::findOrFail($notification->deliveryLogId)->recipient_email)->toBe('guest@example.com');
});
