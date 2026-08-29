<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Confirmação de exclusão de conta') }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; background-color: #f3f4f6; margin: 0; padding: 24px;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 640px; margin: 0 auto; background-color: #ffffff; border-radius: 10px; border: 1px solid #e5e7eb;">
    <tr>
        <td style="padding: 24px;">
            <h2 style="margin: 0 0 12px; font-size: 20px;">{{ __('Confirmação de exclusão de conta') }}</h2>
            <p style="margin: 0 0 16px; line-height: 1.5;">
                {{ __('Olá') }} {{ $user->name ?: __('usuário') }}, {{ __('recebemos uma solicitação para excluir sua conta NPShop.') }}
            </p>
            <p style="margin: 0 0 10px; line-height: 1.5;">
                {{ __('Use o token abaixo para confirmar a exclusão:') }}
            </p>
            <div style="margin: 0 0 16px; padding: 14px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; text-align: center; font-size: 28px; font-weight: 700; letter-spacing: 4px;">
                {{ $token }}
            </div>
            <p style="margin: 0 0 8px; line-height: 1.5;">
                {{ __('Expira em:') }} <strong>{{ $expiresAt }}</strong>
            </p>
            <p style="margin: 0; line-height: 1.5; color: #6b7280;">
                {{ __('Se você não solicitou essa ação, ignore este e-mail.') }}
            </p>
        </td>
    </tr>
</table>
</body>
</html>

