{{ __('digest.mail.greeting', ['name' => $name]) }}

{{ __('digest.mail.intro', ['date' => $digest['date']->format('d/m/Y')]) }}
@if ($digest['summary'] !== [])

{{ __('digest.mail.summary') }}
@foreach ($digest['summary'] as $row)
- {{ $row['label'] }}: {{ $row['value'] }}@if ($row['hint']) ({{ $row['hint'] }})@endif

@endforeach
@endif
@if ($digest['alerts'] !== [])

{{ __('digest.mail.attention') }}
@foreach ($digest['alerts'] as $alert)
- [{{ $alert['tag'] }}] {{ $alert['title'] }}@if ($alert['detail'] !== '') — {{ $alert['detail'] }}@endif

  {{ $alert['href'] }}
@endforeach
@endif

{{ __('digest.mail.why') }}
{{ __('digest.mail.preferences') }}: {{ $digest['preferences'] }}
{{ __('digest.mail.unsubscribe') }}: {{ $digest['unsubscribe'] }}
