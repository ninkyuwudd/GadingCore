<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to {{$data['company_name']}}!</title>
</head>
<body style="font-family: Arial, sans-serif;">

    <h1>Welcome to {{ $data['company_name'] }}!</h1>

    <p>Dear {{ $data['user_name'] }},</p>

    <p>We are delighted to welcome you to {{ $data['company_name'] }}! Your account has been successfully created, and we're excited to have you onboard.</p>

    <p>Below are your account details:</p>

    <ul>
        <li><strong>Username:</strong> {{ $data['user_email'] }}</li>
        <li><strong>Generated Password:</strong> {{ $data['user_password'] }}</li>
    </ul>

    <p>Please ensure to keep your password secure and do not share it with anyone.</p>

    <p>Best regards,<br>
    {{ $data['created_by_name'] }}<br>
    {{ $data['company_name'] }}</p>

</body>
</html>
