<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin: 0; background-color: #ffffff; color: #172e37; font: 16px/1.6 Arial, sans-serif;">
    <main style="max-width: 560px; margin: 0 auto; padding: 24px;">
        <h1 style="margin: 0 0 24px; font-size: 26px; line-height: 1.3;">{{ $title }}</h1>
        <p style="margin: 0;">{!! nl2br(e($body), false) !!}</p>
    </main>
</body>
</html>
