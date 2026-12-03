<time datetime="{{ $onlyDate ? $time->toDateString() : $time->toIso8601String() }}">@if ($isCurrent)
<strong>
@endif
{{ $dateString }}{{ $onlyDate ? '' : ',' }}
@if ($isCurrent)
</strong>
@endif
@unless ($onlyDate)
{{ $timeString }}
@endunless</time>
