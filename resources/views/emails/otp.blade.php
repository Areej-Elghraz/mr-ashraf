<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <title>رمز التحقق</title>
</head>
<body style="font-family: Arial, sans-serif; text-align: right; direction: rtl;">
    <h2>رمز التحقق</h2>
    
    @if($purpose === 'password_reset')
        <p>لقد طلبت استعادة كلمة المرور الخاصة بك.</p>
    @elseif($purpose === 'change_email')
        <p>لقد طلبت تغيير بريدك الإلكتروني.</p>
    @elseif($purpose === 'change_phone')
        <p>لقد طلبت تغيير رقم هاتفك.</p>
    @else
        <p>لقد طلبت رمز تحقق.</p>
    @endif

    <p>رمز التحقق (OTP) الخاص بك هو: <strong style="font-size: 24px;">{{ $otp }}</strong></p>
    <p>صلاحية هذا الرمز تنتهي خلال {{ $expiration }} دقائق.</p>
    
    <p>إذا لم تطلب هذا الرمز، يرجى تجاهل هذه الرسالة.</p>
    <br>
    <p style="color: red; font-size: 12px;">تحذير أمني: لا تشارك هذا الرمز مع أي شخص. لن يطلب منك فريق الدعم هذا الرمز أبدًا.</p>
</body>
</html>
