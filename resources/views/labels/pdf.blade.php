@php
    $t = $template;
    $pad = $style['pad'];
    $innerW = $t->label_width - 2 * $pad;
    $mm = fn ($v) => round($v, 3).'mm';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    * { margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; color: #000; }
    .page { position: relative; width: {{ $mm($t->page_width) }}; height: {{ $mm($t->page_height) }}; overflow: hidden; page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    .label { position: absolute; overflow: hidden; }
    .outline { border: 0.1mm dashed #999; }
    .abs { position: absolute; }
    .name { font-weight: bold; line-height: 1.2; white-space: nowrap; }
    .line { line-height: 1.2; white-space: nowrap; overflow: hidden; }
    .bar { position: absolute; top: 0; background: #000; }
    .code { text-align: center; letter-spacing: 0.3pt; line-height: 1.2; }
    .price { font-weight: bold; text-align: right; line-height: 1; white-space: nowrap; }
    .right { text-align: right; }
</style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page">
        @foreach ($page as $label)
            <div @class(['label', 'outline' => $outline]) style="left: {{ $mm($label['left']) }}; top: {{ $mm($label['top']) }}; width: {{ $mm($t->label_width - ($outline ? 0.2 : 0)) }}; height: {{ $mm($t->label_height - ($outline ? 0.2 : 0)) }};">
                @unless (isset($label['empty']))
                @php
                    $hasPrice = ! empty($label['price']);
                    // Shrink long prices to fit the space next to the barcode (bold digits ≈ 0.7 em wide).
                    $priceSize = $hasPrice ? min($style['price'], $innerW * 0.43 / (mb_strlen($label['price']) * 0.7 * 0.3528)) : 0;
                    $barSpace = $hasPrice ? $innerW * 0.55 : $innerW;
                    $symbol = $label['symbol'] ?? null;
                    $x = $symbol?->moduleWidth($barSpace);
                    $barWidth = $symbol ? $x * $symbol->modules : 0;
                    $barLeft = $pad + ($hasPrice ? $x * $symbol?->quietZone() : ($innerW - $barWidth) / 2);
                    $codeSize = $style['small'] * 0.85;
                    $barTop = $t->label_height - $pad - $style['bar'] - $codeSize * 0.42;
                @endphp

                @if (isset($label['bin']))
                    <div class="abs line" style="left: {{ $mm($pad) }}; top: {{ $mm($pad) }}; width: {{ $mm($innerW) }}; font-size: {{ $style['small'] }}pt;">{{ $label['location'] }}</div>
                    <div class="abs name" style="left: {{ $mm($pad) }}; top: {{ $mm($pad + $style['small'] * 0.45) }}; width: {{ $mm($innerW) }}; font-size: {{ min($style['bin'], $innerW / max(1, mb_strlen($label['bin'])) * 4.2) }}pt; white-space: nowrap;">{{ $label['bin'] }}</div>
                @else
                    <div class="abs" style="left: {{ $mm($pad) }}; top: {{ $mm($pad) }}; width: {{ $mm($innerW) }};">
                        {{-- One unclipped block per line: clipping a wrapped name to a height cut its last line in half in dompdf. --}}
                        @foreach ($label['name_lines'] as $nameLine)
                            <div class="name" style="font-size: {{ $label['name_size'] }}pt;">{{ $nameLine }}</div>
                        @endforeach
                        @if ($label['detail'])<div class="line" style="font-size: {{ $style['small'] }}pt;">{{ $label['detail'] }}</div>@endif
                        @if ($label['pack'])<div class="line" style="font-size: {{ $style['small'] }}pt; font-weight: bold;">{{ $label['pack'] }}</div>@endif
                        @if ($t->kind !== 'shelf')<div class="line" style="font-size: {{ $style['small'] }}pt;">{{ $label['sku'] }}</div>@endif
                        @if ($label['batch'])<div class="line" style="font-size: {{ $style['small'] }}pt; font-weight: bold;">{{ $label['batch'] }}</div>@endif
                    </div>
                    @if ($hasPrice)
                        <div class="abs" style="left: {{ $mm($pad + $innerW * 0.55) }}; top: {{ $mm($t->label_height - $pad - $priceSize * 0.36 - ($label['unit_price'] ? $style['small'] * 0.42 : 0)) }}; width: {{ $mm($innerW * 0.45) }};">
                            <div class="price" style="font-size: {{ $priceSize }}pt;">{{ $label['price'] }}</div>
                            @if ($label['unit_price'])<div class="line right" style="font-size: {{ $style['small'] * 0.9 }}pt;">{{ $label['unit_price'] }}</div>@endif
                        </div>
                    @endif
                @endif

                @if ($symbol)
                    <div class="abs" style="left: {{ $mm($barLeft) }}; top: {{ $mm($barTop) }}; width: {{ $mm($barWidth) }}; height: {{ $mm($style['bar']) }};">
                        @foreach ($symbol->bars as [$left, $width])<div class="bar" style="left: {{ $mm($left * $x) }}; width: {{ $mm($width * $x) }}; height: {{ $mm($style['bar']) }};"></div>@endforeach
                    </div>
                    <div class="abs code" style="left: {{ $mm($barLeft) }}; top: {{ $mm($barTop + $style['bar'] + 0.2) }}; width: {{ $mm($barWidth) }}; font-size: {{ $codeSize }}pt;">{{ $symbol->code }}</div>
                @endif
                @endunless
            </div>
        @endforeach
    </div>
@endforeach
</body>
</html>
