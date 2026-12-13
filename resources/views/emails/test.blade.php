<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<title>{{ __('Test email') }}</title>
</head>
<body style="font-family: sans-serif; color: #0f172a; line-height: 1.5;">
    <h2 style="margin-bottom: 8px;">{{ __(':college — Mail Configuration Check', ['college' => $collegeName]) }}</h2>
    <p>{!! __('This is a queued test email triggered from System Settings by :user at :time.', ['user' => '<strong>'.e($triggeredBy).'</strong>', 'time' => e($sentAt)]) !!}</p>
    <p style="color: #475569; font-size: 13px;">{{ __('If you received this message, outbound mail delivery is working.') }}</p>
</body>
</html>
