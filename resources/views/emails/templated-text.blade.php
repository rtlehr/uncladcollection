{!! $template->text !!}

--
{!! app(\App\Services\Communications\EmailBranding::class)->values()['footer'] !!}

@if (! empty($unsubscribeUrl))
Unsubscribe from this optional email category: {!! $unsubscribeUrl !!}
@endif
