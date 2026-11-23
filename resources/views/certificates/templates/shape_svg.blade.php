@php
    $shapeGeometry = [
        'triangle' => ['polygon', '50,3 98,97 2,97'],
        'right_triangle' => ['polygon', '2,2 98,98 2,98'],
        'diamond' => ['polygon', '50,2 98,50 50,98 2,50'],
        'pentagon' => ['polygon', '50,2 98,38 80,98 20,98 2,38'],
        'hexagon' => ['polygon', '25,2 75,2 98,50 75,98 25,98 2,50'],
        'star' => ['polygon', '50,2 61,36 98,36 68,58 80,98 50,73 20,98 32,58 2,36 39,36'],
        'chevron' => ['polygon', '2,2 60,2 98,50 60,98 2,98 40,50'],
        'arrow_up' => ['polygon', '50,2 96,45 69,45 69,98 31,98 31,45 4,45'],
        'arrow_down' => ['polygon', '31,2 69,2 69,55 96,55 50,98 4,55 31,55'],
        'arrow_left' => ['polygon', '2,50 45,4 45,31 98,31 98,69 45,69 45,96'],
        'arrow_right' => ['polygon', '2,31 55,31 55,4 98,50 55,96 55,69 2,69'],
        'line_horizontal' => ['line', '4,50 96,50'],
        'line_vertical' => ['line', '50,4 50,96'],
        'line_diagonal_up' => ['line', '4,96 96,4'],
        'line_diagonal_down' => ['line', '4,4 96,96'],
        'line_dashed' => ['line', '4,50 96,50'],
    ];
    [$shapeKind, $shapeCoordinates] = $shapeGeometry[$shapeName] ?? ['polygon', '50,2 98,50 50,98 2,50'];
    $shapeBorderStyle = in_array($shapeBorderStyle, ['solid', 'dashed', 'dotted', 'double', 'none'], true) ? $shapeBorderStyle : 'solid';
    $shapeDashArray = match ($shapeBorderStyle) {
        'dashed' => '10 6',
        'dotted' => '1 6',
        default => null,
    };
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100" preserveAspectRatio="none" style="display:block;width:100%;height:100%;overflow:visible" aria-hidden="true">
    @if($shapeKind === 'line')
        @php
            [$shapeX1, $shapeY1, $shapeX2, $shapeY2] = array_map('floatval', explode(',', str_replace(' ', ',', $shapeCoordinates)));
        @endphp
        <line x1="{{ $shapeX1 }}" y1="{{ $shapeY1 }}" x2="{{ $shapeX2 }}" y2="{{ $shapeY2 }}" fill="none" stroke="{{ $shapeBorderColor }}" stroke-width="{{ $shapeBorderWidth }}" stroke-linecap="round" @if($shapeDashArray) stroke-dasharray="{{ $shapeDashArray }}" @endif />
    @else
        <polygon points="{{ $shapeCoordinates }}" fill="{{ $shapeFill }}" stroke="{{ $shapeBorderStyle === 'none' ? 'none' : $shapeBorderColor }}" stroke-width="{{ $shapeBorderWidth }}" stroke-linejoin="round" @if($shapeDashArray) stroke-dasharray="{{ $shapeDashArray }}" @endif />
        @if($shapeBorderStyle === 'double' && $shapeKind === 'polygon')
            <polygon points="{{ $shapeCoordinates }}" transform="translate(5 5) scale(.9)" fill="none" stroke="{{ $shapeBorderColor }}" stroke-width="{{ max(.5, $shapeBorderWidth * .45) }}" stroke-linejoin="round" />
        @endif
    @endif
</svg>
