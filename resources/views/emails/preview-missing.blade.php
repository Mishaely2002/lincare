<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Email preview unavailable</title></head>
<body style="font-family:Segoe UI,Arial,sans-serif;background:#F4F5FB;color:#08085A;padding:40px;">
    <div style="max-width:560px;margin:auto;background:#fff;border-radius:14px;padding:28px;">
        <h1 style="margin:0 0 10px;font-size:20px;">This email can't be previewed</h1>
        <p style="margin:0;color:#5B5F77;">The record it was built from (for example a demo order that was cleaned up) no longer exists, so the email cannot be rebuilt. Log #{{ $log->id }} · {{ $log->typeLabel() }} · {{ $log->recipient_email }}.</p>
    </div>
</body>
</html>
