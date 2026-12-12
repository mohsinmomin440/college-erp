<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Marksheet {{ $student->enrollment_no }}</title>
<style>
    @page { margin: 28pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #0f172a; }
    h1 { font-size: 14pt; margin: 0; }
    .muted { color: #64748b; }
    .head { border-bottom: 1.5pt solid #4338ca; padding-bottom: 8pt; margin-bottom: 10pt; }
    table { width: 100%; border-collapse: collapse; }
    .meta td { padding: 2.5pt 4pt; }
    .subjects { margin-top: 12pt; }
    .subjects th { background: #f1f5f9; text-align: left; padding: 5pt 4pt; font-size: 8pt; border-bottom: 1pt solid #94a3b8; }
    .subjects td { padding: 4.5pt 4pt; border-bottom: 0.5pt solid #cbd5e1; }
    .right { text-align: right; }
    .summary { margin-top: 12pt; background: #f8fafc; border: 0.75pt solid #cbd5e1; }
    .summary td { padding: 6pt 8pt; }
    .foot { margin-top: 32pt; font-size: 8pt; color: #475569; }
</style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <h1>{{ $college }}</h1>
                @if ($address !== '')<div class="muted" style="font-size: 8pt;">{{ $address }}</div>@endif
                <div style="font-size: 11pt; font-weight: bold; color: #4338ca; margin-top: 4pt;">STATEMENT OF MARKS</div>
                <div class="muted">{{ $exam->name }} ({{ $exam->type->label() }}) · {{ $exam->academicYear->name }}</div>
            </td>
            <td style="width: 90pt; text-align: right;">
                <img src="{{ $qr }}" alt="" style="width: 72pt; height: 72pt;">
                <div class="muted" style="font-size: 6.5pt;">Scan to verify</div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td class="muted" style="width: 100pt;">Student Name</td><td><strong>{{ $student->user->name }}</strong></td>
            <td class="muted" style="width: 90pt;">Enrollment No.</td><td><strong>{{ $student->enrollment_no }}</strong></td>
        </tr>
        <tr>
            <td class="muted">Course</td><td>{{ $student->course->code }} — {{ $student->course->name }}</td>
            <td class="muted">Semester</td><td>{{ $semester->name }}</td>
        </tr>
        <tr>
            <td class="muted">Published On</td><td>{{ $result->published_at?->format('d-m-Y') }}</td>
            <td class="muted">@if ($result->revised_at)Revised On @endif</td><td>@if ($result->revised_at){{ $result->revised_at->format('d-m-Y') }}@endif</td>
        </tr>
    </table>

    <table class="subjects">
        <thead>
            <tr>
                <th>Code</th>
                <th>Subject</th>
                <th class="right">Credits</th>
                <th class="right">Internal</th>
                <th class="right">External</th>
                <th class="right">Total</th>
                <th class="right">Grade</th>
                <th class="right">Grade Pt</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($result->subjects as $row)
                <tr>
                    <td>{{ $row->subject->code }}</td>
                    <td>{{ $row->subject->name }}@if ($row->attempt_no > 1) <span class="muted">(Attempt #{{ $row->attempt_no }})</span>@endif</td>
                    <td class="right">{{ $row->credits }}</td>
                    <td class="right">{{ $row->internal ?? '—' }}</td>
                    <td class="right">{{ $row->is_absent ? 'AB' : ($row->external ?? '—') }}</td>
                    <td class="right">{{ $row->total }} / {{ $row->max_total }}</td>
                    <td class="right"><strong>{{ $row->grade }}</strong></td>
                    <td class="right">{{ $row->grade_point }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="summary">
        <tr>
            <td><strong>Total Marks:</strong> {{ $result->total_marks }} / {{ $result->max_marks }} ({{ $result->percentage }}%)</td>
            <td><strong>SGPA:</strong> {{ $result->sgpa ?? '—' }}</td>
            <td><strong>CGPA:</strong> {{ $snapshot?->cgpa ?? '—' }}</td>
            <td class="right"><strong>Result:</strong> {{ $result->result_status->label() }}</td>
        </tr>
    </table>

    <table class="foot">
        <tr>
            <td>Issued on {{ ($result->revised_at ?? $result->published_at)?->format('d-m-Y') }}. Scan QR to verify authenticity.</td>
            <td class="right">Controller of Examinations</td>
        </tr>
    </table>
</body>
</html>
