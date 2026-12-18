<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Te enviaron boletos</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f5;font-family:Arial,Helvetica,sans-serif;color:#16202b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f5;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;border:1px solid #dce2df;">
                    <tr>
                        <td style="background:#16202b;border-radius:14px 14px 0 0;padding:20px 28px;color:#4ecba0;font-size:18px;font-weight:bold;">
                            <img src="{{ asset('logo_blanco.png') }}" width="150" height="29" alt="DeBoleto" style="display:block;border:0;outline:none;text-decoration:none;height:29px;width:150px;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 8px;font-size:22px;">{{ $senderName }} te envió {{ $tickets === 1 ? '1 boleto' : $tickets.' boletos' }}</h1>
                            <p style="margin:0 0 20px;font-size:15px;line-height:1.5;color:#5a6672;">
                                Son para <strong style="color:#16202b;">{{ $eventName }}</strong>@if ($eventDate) ({{ $eventDate }})@endif. Acéptalos para que queden a tu nombre:
                            </p>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 24px;">
                                <tr>
                                    <td style="border-radius:10px;background:#22c55e;">
                                        <a href="{{ $acceptUrl }}" style="display:inline-block;padding:14px 28px;color:#ffffff;font-size:16px;font-weight:bold;text-decoration:none;">Aceptar boletos</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#5a6672;">Para aceptarlos inicia sesión o crea tu cuenta en DeBoleto; los boletos quedarán en esa cuenta. El enlace vence el {{ $expiresAt }}.</p>
                            <p style="margin:0;font-size:12px;line-height:1.5;color:#8a949d;">
                                Si el botón no funciona, copia este enlace en tu navegador:<br>
                                <a href="{{ $acceptUrl }}" style="color:#22c55e;word-break:break-all;">{{ $acceptUrl }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;border-top:1px dashed #dce2df;font-size:12px;color:#8a949d;">
                            ¿Dudas? Escríbenos a contacto@deboleto.com
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
