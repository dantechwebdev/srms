<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"></head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1e293b; margin: 0; padding: 24px; background: #f8fafc;">
<div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 28px;">
    @if (!empty($branding['logoUrl']))
        <p style="margin: 0 0 12px;"><img src="{{ $branding['logoUrl'] }}" alt="{{ $branding['schoolName'] }}" style="max-height: 56px;"></p>
    @endif
    <h1 style="font-size: 20px; margin: 0 0 4px;">{{ $branding['schoolName'] }}</h1>
    <h2 style="font-size: 16px; margin: 0 0 16px; color: {{ $overdue ? '#b91c1c' : '#334155' }};">
        {{ $overdue ? 'Overdue school fees' : 'School fee reminder' }}
    </h2>

    <p style="margin: 0 0 12px;">Dear Parent/Guardian,</p>
    @if ($overdue)
        <p style="margin: 0 0 12px;">
            This is a reminder that the school fees for
            <strong>{{ $studentName }}</strong> are now
            <strong>overdue</strong>. Please arrange payment of the outstanding
            balance as soon as possible.
        </p>
    @else
        <p style="margin: 0 0 12px;">
            This is a friendly reminder about the outstanding school fees for
            <strong>{{ $studentName }}</strong>.
        </p>
    @endif

    <table style="width: 100%; border-collapse: collapse; font-size: 14px; margin: 16px 0;">
        <tr><td style="padding: 6px 0; color: #64748b;">{{ $learnerLabel }}</td><td style="padding: 6px 0; text-align: right;">{{ $studentName }}</td></tr>
        <tr><td style="padding: 6px 0; color: #64748b;">Invoice number</td><td style="padding: 6px 0; text-align: right; font-family: monospace;">{{ $invoice->invoice_number }}</td></tr>
        @if ($termLabel !== '')
            <tr><td style="padding: 6px 0; color: #64748b;">Term</td><td style="padding: 6px 0; text-align: right;">{{ $termLabel }}</td></tr>
        @endif
        <tr><td style="padding: 6px 0; color: #64748b;">Total fees</td><td style="padding: 6px 0; text-align: right;">{{ \App\Mail\FeeReminderMail::money($invoice->total_amount) }}</td></tr>
        <tr><td style="padding: 6px 0; color: #64748b;">Amount paid</td><td style="padding: 6px 0; text-align: right;">{{ \App\Mail\FeeReminderMail::money($invoice->amount_paid) }}</td></tr>
        @if ((float) $invoice->amount_waived > 0)
            <tr><td style="padding: 6px 0; color: #64748b;">Amount waived</td><td style="padding: 6px 0; text-align: right;">{{ \App\Mail\FeeReminderMail::money($invoice->amount_waived) }}</td></tr>
        @endif
        <tr style="border-top: 1px solid #e2e8f0;"><td style="padding: 8px 0; font-weight: bold;">Outstanding balance</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">{{ \App\Mail\FeeReminderMail::money($invoice->balance) }}</td></tr>
        @if ($invoice->due_date)
            <tr><td style="padding: 6px 0; color: #64748b;">Due date</td><td style="padding: 6px 0; text-align: right; {{ $overdue ? 'color: #b91c1c; font-weight: bold;' : '' }}">{{ $invoice->due_date->format('j F Y') }}{{ $overdue ? ' (overdue)' : '' }}</td></tr>
        @endif
    </table>

    <p style="margin: 0 0 12px;">
        To pay, please contact the school office{{ $schoolPhone || $schoolEmail ? ' using the details below' : '' }}
        and quote invoice <strong>{{ $invoice->invoice_number }}</strong>.
        If you have already paid, please disregard this message and accept our thanks.
    </p>
    @if ($schoolPhone || $schoolEmail)
        <p style="margin: 0 0 12px; font-size: 14px;">
            @if ($schoolPhone)Phone: {{ $schoolPhone }}<br>@endif
            @if ($schoolEmail)Email: {{ $schoolEmail }}@endif
        </p>
    @endif
    <p style="margin: 16px 0 0;">Thank you,<br>{{ $branding['schoolName'] }}</p>
</div>
</body>
</html>
