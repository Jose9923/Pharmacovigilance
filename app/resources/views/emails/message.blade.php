@extends('emails.layout')

@section('content')
    <p class="email-message">{!! nl2br(e($body), false) !!}</p>
@endsection
