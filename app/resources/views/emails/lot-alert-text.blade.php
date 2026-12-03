Hola, {!! $customerName !!}.

La farmacia ha emitido una alerta sobre el lote {!! $lot !!}, que figura en su compra.

Medicamentos del lote
@foreach ($medicationNames as $medicationName)
- {!! $medicationName !!}
@endforeach

@isset($additionalMessage)
{!! $additionalMessage !!}

@endisset
Comuníquese con la farmacia donde realizó la compra y mencione el número de lote para recibir indicaciones.
