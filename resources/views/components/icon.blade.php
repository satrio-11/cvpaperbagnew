
@props(['name'=>'box'])
@php
$paths = [
 'grid'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 'bag'=>'M5 7h14l1 14H4L5 7z M9 8V6a3 3 0 016 0v2',
 'box'=>'M3 7l9-5 9 5v10l-9 5-9-5V7z M3 7l9 5 9-5 M12 12v10 M7 4.8l10 5.5',
 'factory'=>'M3 21V10l6 3V8l6 3V3h5v18H3z M7 17h1 M12 17h1 M17 17h1',
 'users'=>'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2 M16 3a4 4 0 010 8 M22 21v-2a4 4 0 00-3-3.87 M13 7a4 4 0 11-8 0 4 4 0 018 0z',
 'chart'=>'M3 3v18h18 M7 14v3 M12 9v8 M17 5v12',
 'settings'=>'M9 3h6l1 3 3 1 2 5-2 5-3 1-1 3H9l-1-3-3-1-2-5 2-5 3-1 1-3z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
 'search'=>'M21 21l-5-5 M18 10a8 8 0 11-16 0 8 8 0 0116 0z',
 'bell'=>'M18 8a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9 M10 21h4',
 'chevron'=>'M9 5l7 7-7 7', 'down'=>'M6 9l6 6 6-6',
 'plus'=>'M12 5v14 M5 12h14', 'arrow'=>'M4 12h16 M14 6l6 6-6 6',
 'clock'=>'M12 8v5l3 2 M22 12a10 10 0 11-20 0 10 10 0 0120 0z',
 'check'=>'M8 12l3 3 5-6 M12 2l8 4v6c0 5-8 10-8 10S4 17 4 12V6l8-4z',
 'wallet'=>'M3 6h17v14H3V6z M3 6V4h14v2 M15 11h6v5h-6v-5z',
 'truck'=>'M1 5h13v12H1V5z M14 9h4l4 4v4h-8 M8 18a2 2 0 11-4 0 2 2 0 014 0z M20 18a2 2 0 11-4 0 2 2 0 014 0z',
 'clipboard'=>'M9 3h6v4H9V3z M9 5H5v16h14V5h-4 M8 12h8 M8 16h5',
 'calendar'=>'M4 5h16v16H4V5z M16 3v4 M8 3v4 M4 11h16',
 'download'=>'M12 3v12 M7 10l5 5 5-5 M4 16v5h16v-5',
 'print'=>'M6 9V3h12v6 M6 18H3V9h18v9h-3 M6 14h12v7H6v-7z',
 'logout'=>'M9 21H3V3h6 M10 12h12 M18 8l4 4-4 4',
 'menu'=>'M3 6h18 M3 12h18 M3 18h18',
 'close'=>'M6 6l12 12 M18 6L6 18', 'filter'=>'M4 5h16 M7 12h10 M10 19h4',
 'file'=>'M14 2H4v20h16V8l-6-6z M14 2v6h6 M8 13h8 M8 17h5',
 'tool'=>'M14 7l3 3 4-4a7 7 0 01-9 9l-6 6-3-3 6-6a7 7 0 019-9l-4 4z',
 'leaf'=>'M20 3C7 1 2 8 5 15s16 7 15-12z M4 21L16 8',
 'help'=>'M9 9a3 3 0 116 0c0 2-3 2-3 5 M12 18h.01 M22 12a10 10 0 11-20 0 10 10 0 0120 0z',
 'edit'=>'M15 5l4 4 M4 20l4-1L21 6l-4-4L4 15v5z',
 'link'=>'M10 13a5 5 0 007 0l4-4a5 5 0 00-7-7l-2 2 M14 11a5 5 0 00-7 0l-4 4a5 5 0 007 7l2-2',
 'image'=>'M3 4h18v16H3z M3 17l5-5 3 3 4-5 6 7 M9 8h.01',
 'text-size'=>'M3 18l5-12 5 12 M5 14h6 M14 13a4 4 0 0 1 7 2v3 M21 16h-3a2 2 0 1 0 0 4h3',
];
@endphp
<svg {{ $attributes->class(['icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] ?? $paths['box'] }}"/></svg>
