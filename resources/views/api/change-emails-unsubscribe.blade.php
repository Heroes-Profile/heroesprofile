@extends('layouts.api')

@section('title', __('Change emails'))
@section('robots', 'noindex, nofollow')

@section('content')
  {{-- A button, not an unsubscribe on opening: mail scanners open links on their own --}}
  <api-form-card
    heading="{{ $done ? __('You are unsubscribed') : __('Unsubscribe from change emails') }}"
    icon="fas fa-envelope"
    info-text1="{{ $done ? __('You will not get any more emails about API changes. Every change is still in the change log on the API docs.') : __('Stop getting emails when we change the Heroes Profile API.') }}"
    :errors="[]"
  >
    @unless ($done)
      <form method="POST" action="{{ $action }}" class="flex justify-center">
        <button type="submit" class="btn bg-teal hover:bg-lteal"><span class="btn-label">{{ __('Unsubscribe') }}</span></button>
      </form>
    @endunless

    <template #footer>
      <span>{{ __('Changed your mind, or want only some endpoints?') }} <a href="/Api/Account#change-emails" class="link-text">{{ __('Choose on your account page') }}</a></span>
    </template>
  </api-form-card>
@endsection
