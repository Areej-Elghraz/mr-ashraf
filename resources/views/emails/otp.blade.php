<!DOCTYPE html>
<html dir="rtl" lang="ar" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { border-collapse: collapse; }
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .gutter { padding-left: 16px !important; padding-right: 16px !important; }
            .card-body { padding: 28px 20px !important; }
            .otp-code { font-size: 30px !important; letter-spacing: 8px !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #FAF9F7;">
    <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">{{ $title }} — رمز التحقق صالح لمدة {{ $expirationText }}.</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #FAF9F7;">
        <tr>
            <td align="center" class="gutter" style="padding: 32px 24px;">
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width: 600px; max-width: 600px;">

                    {{-- Brand header --}}
                    <tr>
                        <td align="right" dir="rtl" style="padding: 0 4px 20px 4px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="width: 6px; background-color: #FE5404; border-radius: 3px; font-size: 0; line-height: 0;">&nbsp;</td>
                                    <td style="padding-right: 12px; font-family: Tahoma, Arial, sans-serif; font-size: 22px; font-weight: bold; color: #1F1F1F; line-height: 32px;" dir="ltr">{{ $brand }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Main card --}}
                    <tr>
                        <td style="background-color: #FFFFFF; border: 1px solid #E8E5E2; border-radius: 16px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="height: 4px; background-color: #FE5404; border-radius: 16px 16px 0 0; font-size: 0; line-height: 0;">&nbsp;</td>
                                </tr>
                                <tr>
                                    <td class="card-body" align="right" dir="rtl" style="padding: 40px 40px 36px 40px; font-family: Tahoma, Arial, sans-serif; text-align: right; direction: rtl;">
                                        <h1 style="margin: 0 0 16px 0; font-family: Tahoma, Arial, sans-serif; font-size: 22px; line-height: 32px; font-weight: bold; color: #1F1F1F;">{{ $title }}</h1>
                                        <p style="margin: 0 0 8px 0; font-size: 15px; line-height: 26px; color: #1F1F1F;">مرحبًا،</p>
                                        <p style="margin: 0 0 28px 0; font-size: 15px; line-height: 26px; color: #686E77;">{{ $intro }}</p>

                                        {{-- OTP code --}}
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td align="center" style="background-color: #FFF1E8; border: 1px solid #E8E5E2; border-radius: 12px; padding: 24px 16px;">
                                                    <p style="margin: 0 0 10px 0; font-family: Tahoma, Arial, sans-serif; font-size: 13px; line-height: 20px; color: #FE5404; font-weight: bold;">رمز التحقق</p>
                                                    <p class="otp-code" dir="ltr" style="margin: 0; font-family: 'Courier New', Courier, monospace; font-size: 36px; line-height: 44px; font-weight: bold; letter-spacing: 12px; color: #1F1F1F; text-decoration: none;">{{ $otp }}</p>
                                                </td>
                                            </tr>
                                        </table>

                                        {{-- Expiration --}}
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 16px;">
                                            <tr>
                                                <td align="center" style="background-color: #F7F2EC; border-radius: 10px; padding: 12px 16px; font-family: Tahoma, Arial, sans-serif; font-size: 14px; line-height: 22px; color: #1F1F1F;">
                                                    ينتهي هذا الرمز خلال <strong style="color: #FE5404;">{{ $expirationText }}</strong> من وقت إرساله.
                                                </td>
                                            </tr>
                                        </table>

                                        {{-- Security note --}}
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 28px; border-top: 1px solid #E8E5E2;">
                                            <tr>
                                                <td align="right" dir="rtl" style="padding-top: 20px; font-family: Tahoma, Arial, sans-serif; font-size: 13px; line-height: 22px; color: #686E77; text-align: right;">
                                                    إذا لم تطلب هذا الإجراء، يمكنك تجاهل هذه الرسالة بأمان.<br>
                                                    لا تشارك هذا الرمز مع أي شخص؛ لن نطلبه منك أبدًا.
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td align="center" style="padding: 24px 16px 0 16px; font-family: Tahoma, Arial, sans-serif; font-size: 12px; line-height: 20px; color: #686E77;">
                            <span dir="ltr">&copy; {{ date('Y') }} {{ $brand }}</span><br>
                            هذه رسالة تلقائية، يرجى عدم الرد عليها.
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
