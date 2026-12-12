@php
    $college = $college ?? '';
    $address = $address ?? '';
    $collegeLogo = $collegeLogo ?? null;
    $title = $title ?? null;
    $subtitle = $subtitle ?? null;
    $qr = $qr ?? null;
    $qrSize = $qrSize ?? '72pt';
    $qrLabel = $qrLabel ?? 'Scan to verify';
    $headingSize = $headingSize ?? '14pt';
    $bordered = $bordered ?? true;
    $compact = $compact ?? false;
@endphp

@if ($compact)
    <div class="head">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                @if (! empty($collegeLogo))
                    <td style="width: 20pt; vertical-align: middle; padding-right: 4pt;">
                        <img src="{{ $collegeLogo }}" alt="" style="max-height: 15pt; max-width: 16pt; background: #fff; border-radius: 2pt; padding: 1pt;">
                    </td>
                @endif
                <td style="vertical-align: middle; color: #fff; font-size: 9pt; font-weight: bold;">
                    {{ $college }}
                    @if ($subtitle)
                        <small>{{ $subtitle }}</small>
                    @endif
                </td>
            </tr>
        </table>
    </div>
@else
    <table @if ($bordered) class="head" @endif style="width: 100%; border-collapse: collapse;">
        <tr>
            @if (! empty($collegeLogo))
                <td style="width: 48pt; vertical-align: top; padding-right: 8pt;">
                    <img src="{{ $collegeLogo }}" alt="" style="max-height: 42pt; max-width: 44pt;">
                </td>
            @endif
            <td style="vertical-align: top;">
                <h1 style="font-size: {{ $headingSize }}; margin: 0;">{{ $college }}</h1>
                @if (! empty($address))
                    <div class="muted" style="font-size: 8pt;">{{ $address }}</div>
                @endif
                @if ($title)
                    <div style="font-size: 11pt; font-weight: bold; color: #4338ca; margin-top: 4pt;">{{ $title }}</div>
                @endif
                @if ($subtitle)
                    <div class="muted" style="margin-top: 2pt;">{{ $subtitle }}</div>
                @endif
            </td>
            @if (! empty($qr))
                <td class="right" style="width: 96pt; vertical-align: top; text-align: right;">
                    <img src="{{ $qr }}" alt="" style="width: {{ $qrSize }}; height: {{ $qrSize }};">
                    @if ($qrLabel)
                        <div class="muted" style="font-size: 6.5pt;">{{ $qrLabel }}</div>
                    @endif
                </td>
            @endif
        </tr>
    </table>
@endif
