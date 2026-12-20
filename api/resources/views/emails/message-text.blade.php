{{-- Teks polos: {!! !!} dengan sengaja — escape HTML merusak URL (& jadi &amp;)
     dan tidak ada HTML yang dirender di sini. JANGAN pakai template ini sebagai HTML. --}}
{!! $heading !!}

@foreach ($paragraphs as $paragraph)
{!! $paragraph !!}

@endforeach
@foreach ($facts as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
@if (! empty($facts))

@endif
@if ($action)
{!! $action['label'] !!}:
{!! $action['url'] !!}

@endif
@if ($note)
{!! $note !!}

@endif
--
{!! $reason !!}
Flocity, direktori dan pusat informasi publik oleh Flobamora Technology.
{!! $siteUrl !!}
