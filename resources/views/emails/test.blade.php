<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Test email</title>
</head>
<body style="font-family: sans-serif; color: #0f172a; line-height: 1.5;">
    <h2 style="margin-bottom: 8px;">{{ $collegeName }} — Mail Configuration Check</h2>
    <p>This is a queued test email triggered from System Settings by <strong>{{ $triggeredBy }}</strong> at {{ $sentAt }}.</p>
    <p style="color: #475569; font-size: 13px;">If you received this message, outbound mail delivery is working.</p>
</body>
</html>
