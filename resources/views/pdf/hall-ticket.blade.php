<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Hall Ticket {{ $ticket->ticket_no }}</title>
<style>
    @page { margin: 28pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #0f172a; }
    h1 { font-size: 14pt; margin: 0; }
    .muted { color: #64748b; }
    .head { border-bottom: 1.5pt solid #4338ca; padding-bottom: 8pt; margin-bottom: 10pt; }
    table { width: 100%; border-collapse: collapse; }
    .meta td { padding: 2.5pt 4pt; vertical-align: top; }
    .papers { margin-top: 12pt; }
    .papers th { background: #f1f5f9; text-align: left; padding: 5pt 6pt; font-size: 8.5pt; border-bottom: 1pt solid #94a3b8; }
    .papers td { padding: 5pt 6pt; border-bottom: 0.5pt solid #cbd5e1; font-size: 9pt; }
    .photo { width: 64pt; height: 76pt; border: 0.75pt solid #cbd5e1; object-fit: cover; }
    .noimg { width: 64pt; height: 76pt; border: 0.75pt solid #cbd5e1; text-align: center; line-height: 76pt; color: #94a3b8; font-size: 8pt; }
    .foot { margin-top: 24pt; font-size: 8pt; color: #475569; }
</style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <h1>{{ $college }}</h1>
                <div style="font-size: 11pt; font-weight: bold; color: #4338ca; margin-top: 2pt;">EXAMINATION HALL TICKET</div>
                <div class="muted">{{ $exam->name }} ({{ $exam->type->label() }}) · {{ $exam->academicYear->name }}</div>
            </td>
            <td style="width: 90pt; text-align: right;">
                <img src="{{ $qr }}" alt="" style="width: 72pt; height: 72pt;">
                <div class="muted" style="font-size: 7pt;">Scan to verify</div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td style="width: 74pt;">
                @if ($photo)<img src="{{ $photo }}" class="photo" alt="">@else<div class="noimg">Photo</div>@endif
            </td>
            <td>
                <table>
                    <tr><td class="muted" style="width: 95pt;">Ticket No.</td><td><strong>{{ $ticket->ticket_no }}</strong></td></tr>
                    <tr><td class="muted">Student Name</td><td><strong>{{ $student->user->name }}</strong></td></tr>
                    <tr><td class="muted">Enrollment No.</td><td>{{ $student->enrollment_no }}</td></tr>
                    <tr><td class="muted">Course / Semester</td><td>{{ $student->course->code }} — {{ $student->course->name }} · {{ $exam->semester->name }}</td></tr>
                    <tr><td class="muted">Issued On</td><td>{{ $ticket->issued_at?->format('d-m-Y') }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="papers">
        <thead>
            <tr>
                <th>Date</th>
                <th>Time</th>
                <th>Subject</th>
                <th>Room</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($schedules as $row)
                <tr>
                    <td>{{ $row->date->format('d-m-Y') }}</td>
                    <td>{{ $row->timeWindow() }}</td>
                    <td>{{ $row->subject->label() }}</td>
                    <td>{{ $row->room?->name ?? 'TBA' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="foot">
        <tr>
            <td>Carry this hall ticket and college ID card to every examination.</td>
            <td style="text-align: right;">Controller of Examinations</td>
        </tr>
    </table>
</body>
</html>
