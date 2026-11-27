{{ $template->text }}

--
{{ marketplace_site_name() }}

@if (! empty($unsubscribeUrl))
Unsubscribe from this optional email category: {{ $unsubscribeUrl }}
@endif
