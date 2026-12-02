<?php

use App\Models\CommunicationSetting;
use App\Models\EmailDeliveryLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('redirects every recipient including carbon copies and audits the attempted route', function () {
    CommunicationSetting::current()->update(['delivery_mode' => 'redirect', 'redirect_recipient' => 'test@example.com']);
    $sent = Mail::mailer('array')->raw('Sensitive body', fn ($m) => $m->to('customer@example.com')->cc('cc@example.com')->bcc('bcc@example.com')->subject('Test'));
    $email = $sent->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe('test@example.com');
    expect($email->getCc())->toBeEmpty()->and($email->getBcc())->toBeEmpty();
    $audit = EmailDeliveryLog::where('template_key', 'system.email_safety')->firstOrFail();
    expect($audit->status)->toBe('redirected')->and($audit->context['intended_recipients']['bcc'])->toBe(['bcc@example.com']);
    expect($audit->context['actual_recipient'])->toBe('test@example.com');
});

it('suppresses outgoing messages in restricted modes', function (string $mode) {
    CommunicationSetting::current()->update(['delivery_mode' => $mode]);
    expect(Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->subject('Test')))->toBeNull();
    expect(EmailDeliveryLog::where('template_key', 'system.email_safety')->firstOrFail()->status)->toBe('suppressed');
})->with(['log', 'disabled']);

it('honors environment locks and fails closed on missing redirect recipient', function () {
    CommunicationSetting::current()->update(['delivery_mode' => 'normal']);
    config(['mail.safety_mode' => 'redirect', 'mail.safety_recipient' => null]);
    expect(Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->subject('Test')))->toBeNull();
    config(['mail.safety_recipient' => 'locked@example.com']);
    $sent = Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->subject('Test'));
    expect($sent->getOriginalMessage()->getTo()[0]->getAddress())->toBe('locked@example.com');
});

it('applies changed sender and reply identity without restarting the mailer', function () {
    $settings = CommunicationSetting::current();
    $settings->update(['sender_email' => 'sender@example.com', 'sender_name' => 'Shop', 'reply_to_email' => 'reply@example.com']);
    $sent = Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->subject('Test'));
    $email = $sent->getOriginalMessage();
    expect($email->getFrom()[0]->getAddress())->toBe('sender@example.com')->and($email->getFrom()[0]->getName())->toBe('Shop');
    expect($email->getReplyTo()[0]->getAddress())->toBe('reply@example.com');
    $settings->update(['sender_email' => null, 'sender_name' => null, 'reply_to_email' => null]);
    $sent = Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->subject('Test'));
    expect($sent->getOriginalMessage()->getFrom()[0]->getAddress())->toBe(config('mail.from.address'));
});

it('preserves ordinary recipients in normal mode', function () {
    CommunicationSetting::current()->update(['delivery_mode' => 'normal']);
    $sent = Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->cc('cc@example.com')->bcc('bcc@example.com')->subject('Test'));
    $email = $sent->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe('customer@example.com')->and($email->getCc()[0]->getAddress())->toBe('cc@example.com')->and($email->getBcc()[0]->getAddress())->toBe('bcc@example.com');
    expect(EmailDeliveryLog::where('template_key', 'system.email_safety')->count())->toBe(0);
});

it('fails closed when the environment safety mode is misspelled', function () {
    CommunicationSetting::current()->update(['delivery_mode' => 'normal']);
    config(['mail.safety_mode' => 'redriect', 'mail.safety_recipient' => 'test@example.com']);
    expect(Mail::mailer('array')->raw('body', fn ($m) => $m->to('customer@example.com')->subject('Test')))->toBeNull();
    $audit = EmailDeliveryLog::where('template_key', 'system.email_safety')->firstOrFail();
    expect($audit->status)->toBe('suppressed')->and($audit->context['actual_recipient'])->toBeNull();
});
