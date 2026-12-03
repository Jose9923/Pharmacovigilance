Hello {!! $customerName !!},

Your pharmacy has issued a safety alert for lot {!! $lot !!}. Our records show that you purchased medication from this lot.

Medications in this lot
@foreach ($medicationNames as $medicationName)
- {!! $medicationName !!}
@endforeach

@isset($additionalMessage)
{!! $additionalMessage !!}

@endisset
Contact the pharmacy where you made the purchase. Give them the lot number so they can advise you.
