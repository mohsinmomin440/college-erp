<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $certificate->type->label() }} {{ $certificate->certificate_no }}</title>
<style>
    @page { margin: 36pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #0f172a; line-height: 1.5; }
    h1 { font-size: 16pt; margin: 0; }
    .muted { color: #64748b; }
    .head { border-bottom: 1.5pt solid #4338ca; padding-bottom: 10pt; margin-bottom: 14pt; }
    table { width: 100%; border-collapse: collapse; }
    .duplicate { display: inline-block; border: 1.5pt solid #be123c; color: #be123c; font-weight: bold; padding: 3pt 8pt; font-size: 9pt; margin-bottom: 10pt; }
    .title { font-size: 13pt; font-weight: bold; color: #4338ca; text-transform: uppercase; margin: 10pt 0; text-align: center; }
    .box { border: 0.75pt solid #cbd5e1; padding: 14pt; margin-top: 10pt; }
    .meta td { padding: 3pt 4pt; }
    .subjects { margin-top: 10pt; font-size: 8.5pt; }
    .subjects th { background: #f1f5f9; text-align: left; padding: 4pt; border-bottom: 1pt solid #94a3b8; }
    .subjects td { padding: 4pt; border-bottom: 0.5pt solid #cbd5e1; }
    .right { text-align: right; }
    .foot { margin-top: 36pt; font-size: 8.5pt; color: #475569; }
</style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <h1>{{ $college }}</h1>
                @if ($address !== '')<div class="muted" style="font-size: 8.5pt;">{{ $address }}</div>@endif
                <div class="muted" style="margin-top: 4pt;">Certificate No.: <strong>{{ $certificate->certificate_no }}</strong></div>
            </td>
            <td style="width: 90pt; text-align: right;">
                <img src="{{ $qr }}" alt="" style="width: 72pt; height: 72pt;">
                <div class="muted" style="font-size: 6.5pt;">Scan to verify</div>
            </td>
        </tr>
    </table>

    @if ($isDuplicate)
        <div style="text-align: center;">
            <span class="duplicate">DUPLICATE — COPY #{{ $certificate->copy_no }}</span>
        </div>
    @endif

    <div class="title">{{ $certificate->type->label() }}</div>

    <div class="box">
        @if ($certificate->type === App\Enums\CertificateType::Bonafide)
            <p>
                This is to certify that <strong>{{ $student->user->name }}</strong>
                (Enrollment No. <strong>{{ $student->enrollment_no }}</strong>) is a bonafide student of
                <strong>{{ $student->course->code }} — {{ $student->course->name }}</strong>
                ({{ $student->currentSemester->name }}, Academic Year {{ $student->academicYear->name }}).
            </p>
        @elseif ($certificate->type === App\Enums\CertificateType::Character)
            <p>
                This is to certify that <strong>{{ $student->user->name }}</strong>
                (Enrollment No. <strong>{{ $student->enrollment_no }}</strong>), student of
                <strong>{{ $student->course->code }} — {{ $student->course->name }}</strong>,
                bears a good moral character and conduct during their study at this institution.
            </p>
        @elseif ($certificate->type === App\Enums\CertificateType::Tc)
            <p>
                This Transfer Certificate is issued to <strong>{{ $student->user->name }}</strong>
                (Enrollment No. <strong>{{ $student->enrollment_no }}</strong>), who was enrolled in
                <strong>{{ $student->course->code }} — {{ $student->course->name }}</strong>
                ({{ $student->currentSemester->name }}).
            </p>
            <table class="meta" style="margin-top: 8pt;">
                <tr><td class="muted" style="width: 140pt;">Date of Birth</td><td>{{ $student->dob->format('d-m-Y') }}</td></tr>
                <tr><td class="muted">Date of Leaving</td><td><strong>{{ $certificate->leaving_date?->format('d-m-Y') }}</strong></td></tr>
                <tr><td class="muted">Fee &amp; Library Dues</td><td>Cleared (No Dues)</td></tr>
            </table>
        @elseif ($certificate->type === App\Enums\CertificateType::MarksheetCopy && $certificate->result)
            <p>
                Certified duplicate statement of marks for <strong>{{ $student->user->name }}</strong>
                (Enrollment No. <strong>{{ $student->enrollment_no }}</strong>) for
                <strong>{{ $certificate->result->exam->name }}</strong> ({{ $certificate->result->semester->name }}).
            </p>
            <table class="subjects">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Subject</th>
                        <th class="right">Total</th>
                        <th class="right">Grade</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($certificate->result->subjects as $sub)
                        <tr>
                            <td>{{ $sub->subject->code }}</td>
                            <td>{{ $sub->subject->name }}</td>
                            <td class="right">{{ $sub->total }} / {{ $sub->max_total }}</td>
                            <td class="right"><strong>{{ $sub->grade }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p style="margin-top: 8pt;">
                <strong>SGPA:</strong> {{ $certificate->result->sgpa ?? '—' }} ·
                <strong>Percentage:</strong> {{ $certificate->result->percentage }}% ·
                <strong>Result:</strong> {{ $certificate->result->result_status->label() }}
            </p>
        @endif

        <p style="margin-top: 10pt;"><span class="muted">Purpose:</span> {{ $certificate->purpose }}</p>
        <p><span class="muted">Issued On:</span> {{ $certificate->issued_at?->format('d-m-Y') }}</p>
    </div>

    <table class="foot">
        <tr>
            <td>Document ID: {{ $certificate->verification_id }}</td>
            <td class="right">Principal / Registrar</td>
        </tr>
    </table>
</body>
</html>
