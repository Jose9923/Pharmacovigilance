@extends('layouts.pharmacovigilance')

@section('content')
    <div id="pharmacovigilance" data-sms-trial-mode="{{ config('services.twilio.trial_mode', false) ? 'true' : 'false' }}"></div>
    <noscript>Enable JavaScript to sign in to Pharmacovigilance.</noscript>
@endsection
