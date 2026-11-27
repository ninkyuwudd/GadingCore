<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification</title>
    <style>
        /* Add your custom styles here */
    </style>
</head>
<body>
    <div>
        <h2>Email Verification</h2>
        <p>
            Thank you for registering. Before getting started, could you verify your email address by clicking the link below?
        </p>
        <p>
            If you did not create an account, no further action is required.
        </p>
        <p>
            <a href="{{ $verificationUrl }}">Verify Email Address</a>
        </p>
        <p>
            This link will expire in {{ $expires }} minutes.
        </p>
        <p>
            If you’re having trouble clicking the "Verify Email Address" button, copy and paste the URL below
            into your web browser: <br>
            <code>{{ $verificationUrl }}</code>
        </p>
    </div>
</body>
</html>
