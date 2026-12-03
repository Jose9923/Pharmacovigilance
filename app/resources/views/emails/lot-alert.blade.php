@extends('emails.layout')

@section('content')
    <p class="email-greeting">Hello {{ $customerName }},</p>
    <p class="email-paragraph">
        Your pharmacy has issued a safety alert for lot <strong>{{ $lot }}</strong>. Our records show that you purchased medication from this lot.
    </p>

    <h2 class="email-section-title">Medications in this lot</h2>
    <ul class="email-medications">
        @foreach ($medicationNames as $medicationName)
            <li>{{ $medicationName }}</li>
        @endforeach
    </ul>

    @isset($additionalMessage)
        <h2 class="email-section-title">Message from your pharmacy</h2>
        <p class="email-paragraph">{!! nl2br(e($additionalMessage), false) !!}</p>
    @endisset

    <table role="presentation" class="email-guidance" cellpadding="0" cellspacing="0" border="0" width="100%">
        <tr>
            <td class="email-guidance-content">
                <strong>Contact the pharmacy where you made the purchase.</strong> Give them the lot number so they can advise you.
            </td>
        </tr>
    </table>
@endsection
