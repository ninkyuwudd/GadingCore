<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{$data['company_name']}} - Reset Password Request</title>
</head>
<body style="font-family: Arial, sans-serif;">
    <h2>{{$data['company_name']}} - Reset Password Request</h2>

    <p>Dear {{ $data['user_name'] }},</p>

    <p>We got a request to reset your password. If you didn't requested, please ignore this email.</p>
    <p>Please confirm your account with this provided One Time Password</p>
    <p>Below are your account details:</p>
    <ul>
        <li><strong>Username:</strong> {{ $data['user_name'] }}</li>
        <li><strong>One Time Password:</strong> {{ $data['user_otp'] }}</li>
    </ul>

    <p>Please ensure to keep your OTP secure and do not share it with anyone.</p>

    <p>Best regards,<br>{{ $data['company_name'] }}</p>

</body>
</html>
