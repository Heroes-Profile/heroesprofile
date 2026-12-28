@extends('layouts.api')

@section('title', __('Change emails'))
@section('robots', 'noindex, nofollow')

@section('content')
  {{-- A button, not a send on opening: mail scanners open links on their own --}}
  @php
    $heading = [
        'confirm' => __('Send the change email?'),
        'started' => __('Sending'),
        'nothing' => __('Nothing to send'),
        'failed' => __('Could not start the send'),
    ][$state];
    $text = [
        'confirm' => __(':changes changes to :recipients accounts, each only the changes for their endpoints. This cannot be undone.', ['changes' => $changes, 'recipients' => $recipients]),
        'started' => __('The emails are going out now. The admin console shows the send under Change Emails once it is done.'),
        'nothing' => __('These changes have already been emailed.'),
        'failed' => __('Nothing was sent. Try again, or send from the admin console.'),
    ][$state];
  @endphp

  <api-form-card heading="{{ $heading }}" icon="fas fa-envelope" info-text1="{{ $text }}" :errors="[]">
    @if ($state === 'confirm' || $state === 'failed')
      <form method="POST" action="{{ $action }}" class="flex justify-center">
        @csrf
        <button type="submit" class="btn bg-teal hover:bg-lteal"><span class="btn-label">{{ __('Send now') }}</span></button>
      </form>
    @endif

    <template #footer>
      <span><a href="/Api/Admin" class="link-text">{{ __('Open the admin console') }}</a></span>
    </template>
  </api-form-card>
@endsection
