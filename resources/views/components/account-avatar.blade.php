@props(['user' => auth()->user(), 'name' => null])
<span {{ $attributes->class(['account-avatar']) }} aria-hidden="true">@if($user?->profile_photo_path)<img src="{{ route('profile.photo.show') }}" alt="" width="256" height="256" decoding="async">@else{{ mb_strtoupper(mb_substr(trim($name ?? $user?->name ?? ''), 0, 1)) }}@endif</span>
