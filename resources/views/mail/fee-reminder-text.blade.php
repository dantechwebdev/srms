{{ $branding['schoolName'] }}
{{ $overdue ? 'Overdue school fees' : 'School fee reminder' }}

Dear Parent/Guardian,

@if ($overdue)
This is a reminder that the school fees for {{ $studentName }} are now overdue. Please arrange payment of the outstanding balance as soon as possible.
@else
This is a friendly reminder about the outstanding school fees for {{ $studentName }}.
@endif

{{ $learnerLabel }}: {{ $studentName }}
Invoice number: {{ $invoice->invoice_number }}
@if ($termLabel !== '')
Term: {{ $termLabel }}
@endif
Total fees: {{ \App\Mail\FeeReminderMail::money($invoice->total_amount) }}
Amount paid: {{ \App\Mail\FeeReminderMail::money($invoice->amount_paid) }}
@if ((float) $invoice->amount_waived > 0)
Amount waived: {{ \App\Mail\FeeReminderMail::money($invoice->amount_waived) }}
@endif
Outstanding balance: {{ \App\Mail\FeeReminderMail::money($invoice->balance) }}
@if ($invoice->due_date)
Due date: {{ $invoice->due_date->format('j F Y') }}{{ $overdue ? ' (overdue)' : '' }}
@endif

To pay, please contact the school office{{ $schoolPhone || $schoolEmail ? ' using the details below' : '' }} and quote invoice {{ $invoice->invoice_number }}. If you have already paid, please disregard this message and accept our thanks.
@if ($schoolPhone || $schoolEmail)

@if ($schoolPhone)
Phone: {{ $schoolPhone }}
@endif
@if ($schoolEmail)
Email: {{ $schoolEmail }}
@endif
@endif

Thank you,
{{ $branding['schoolName'] }}
