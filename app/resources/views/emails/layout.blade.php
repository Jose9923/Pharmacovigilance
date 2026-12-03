<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $title }}</title>
</head>
<body class="email-page">
    <table role="presentation" class="email-canvas" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td class="email-container" align="center" valign="top">
                <!--[if mso]>
                <table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td>
                <![endif]-->
                <table role="presentation" class="email-card" width="100%" align="center" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td class="email-header">
                            <table role="presentation" class="email-brand" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="21" valign="middle">
                                        <table role="presentation" class="email-brand-mark" aria-hidden="true" width="21" cellpadding="0" cellspacing="0" border="0">
                                            <tr><td width="7" height="7"></td><td class="email-brand-cross" width="7">&nbsp;</td><td width="7"></td></tr>
                                            <tr><td class="email-brand-cross" colspan="3" height="7">&nbsp;</td></tr>
                                            <tr><td height="7"></td><td class="email-brand-cross">&nbsp;</td><td></td></tr>
                                        </table>
                                    </td>
                                    <td class="email-brand-name" valign="middle">Pharmacovigilance</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-heading">
                            <h1 class="email-title">{{ $title }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-content">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td class="email-footer">
                            &copy; {{ now()->year }} Pharmacovigilance
                        </td>
                    </tr>
                </table>
                <!--[if mso]>
                </td></tr></table>
                <![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
