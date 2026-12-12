<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ID card {{ $student->enrollment_no }}</title>
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 7pt; color: #0f172a; }
    .head { background: #4f46e5; color: #fff; padding: 5pt 8pt; font-size: 9pt; font-weight: bold; }
    .head small { display: block; font-size: 6pt; font-weight: normal; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    .photo { width: 52pt; height: 64pt; border: 0.5pt solid #cbd5e1; }
    .noimg { width: 52pt; height: 64pt; border: 0.5pt solid #cbd5e1; text-align: center; line-height: 64pt; color: #94a3b8; }
    .name { font-size: 9pt; font-weight: bold; margin-bottom: 2pt; }
    .row { margin-bottom: 1.5pt; }
    .label { color: #64748b; }
    .foot { position: absolute; bottom: 0; left: 0; right: 0; background: #eef2ff; padding: 2pt 8pt; font-size: 6pt; color: #3730a3; }
</style>
</head>
<body>
    @include('pdf._header', [
        'compact' => true,
        'subtitle' => 'Student identity card',
    ])
    <table style="margin: 6pt 8pt 0 8pt; width: auto;">
        <tr>
            <td style="width: 58pt;">
                @if ($photo)<img src="{{ $photo }}" class="photo" alt="">@else<div class="noimg">Photo</div>@endif
            </td>
            <td style="width: 120pt;">
                <div class="name">{{ $student->user->name }}</div>
                <div class="row"><span class="label">Enrollment:</span> {{ $student->enrollment_no }}</div>
                <div class="row"><span class="label">Course:</span> {{ $student->course->code }} · Sem {{ $student->currentSemester->number }}{{ $student->division ? ' · '.$student->division->name : '' }}</div>
                <div class="row"><span class="label">DOB:</span> {{ $student->dob->format(config('erp.formats.date')) }}</div>
                @if ($student->blood_group)<div class="row"><span class="label">Blood group:</span> {{ $student->blood_group }}</div>@endif
                @if ($guardianPhone)<div class="row"><span class="label">Emergency:</span> {{ $guardianPhone }}</div>@endif
            </td>
            <td style="width: 46pt; text-align: right;"><img src="{{ $qr }}" style="width: 44pt; height: 44pt;" alt=""></td>
        </tr>
    </table>
    <div class="foot">@if ($validTill)Valid till {{ $validTill->format(config('erp.formats.date')) }} · @endif If found, please return to the college office.</div>
</body>
</html>
