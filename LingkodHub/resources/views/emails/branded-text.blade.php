{{-- Plain-text version of every LingkodHub email (App\Mail\BrandedMail). --}}
{!! $heading !!}

@if ($greeting)
{!! $greeting !!}

@endif
@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($action)
{!! $action['label'] !!}: {!! $action['url'] !!}

@endif
@foreach ($notes as $note)
{!! $note !!}
@endforeach

--
LingkodHub · Home services in Davao City
@if ($settingsUrl)
You get these emails because email notifications are on for your account. Turn them off: {!! $settingsUrl !!}
@endif
