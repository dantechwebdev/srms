<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status->label() }} — Service Notice</title>
    <style>
        body { font-family: -apple-system, system-ui, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 40px 20px; }
        .card { max-width: 480px; margin: 60px auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 32px; text-align: center; }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { color: #64748b; font-size: 14px; line-height: 1.6; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 600; background: #fef3c7; color: #92400e; margin-bottom: 16px; }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge">{{ $status->label() }}</span>
        <h1>This school's managed service needs attention</h1>
        <p>
            @if ($note)
                {{ $note }}
            @else
                Please contact your school administrator or Nexora support to resolve this. Your school's data has not been deleted and remains safe.
            @endif
        </p>
    </div>
</body>
</html>
