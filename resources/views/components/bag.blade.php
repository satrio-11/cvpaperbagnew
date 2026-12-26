@props(['color'=>'kraft','large'=>false,'category'=>'Tas Kertas'])
@php($palette=match($color){'cream'=>['#e5d9c0','#d3c2a4','#f1e8d6'],'navy'=>['#233b56','#132a42','#354f6a'],'white'=>['#eceeeb','#d0d8d4','#ffffff'],default=>['#cfa579','#b68959','#e1bd95']})
@if($category === 'Box & Kemasan')
<svg {{ $attributes->class(['bag-art']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 250" fill="none" role="img" aria-label="Ilustrasi box kemasan {{ $color }}">
    <ellipse cx="132" cy="216" rx="88" ry="12" fill="#243b4c" opacity=".09"/>
    <path d="M52 96L132 58L212 96L132 134Z" fill="{{ $palette[2] }}"/>
    <path d="M52 96L132 134V206L52 168Z" fill="{{ $palette[1] }}"/>
    <path d="M212 96L132 134V206L212 168Z" fill="{{ $palette[0] }}"/>
    <path d="M88 79L168 117" stroke="{{ $color==='navy' ? '#dfce9d' : '#785b3e' }}" stroke-width="4" opacity=".65"/>
    <path d="M132 134V206" stroke="{{ $color==='navy' ? '#132a42' : '#785b3e' }}" stroke-width="1.5" opacity=".35"/>
    <rect x="148" y="136" width="44" height="22" rx="4" transform="skewY(-24)" fill="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" opacity=".65"/>
</svg>
@elseif($category === 'Spunbond / Furing')
<svg {{ $attributes->class(['bag-art']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 250" fill="none" role="img" aria-label="Ilustrasi tas kain spunbond {{ $color }}">
    <ellipse cx="132" cy="222" rx="76" ry="10" fill="#243b4c" opacity=".08"/>
    <path d="M92 84V56C92 26 168 26 168 56V84" stroke="{{ $palette[1] }}" stroke-width="9" stroke-linecap="round"/>
    <path d="M68 84H192L198 206C198 211 194 215 189 215H71C66 215 62 211 62 206L68 84Z" fill="{{ $palette[0] }}" stroke="{{ $palette[1] }}" stroke-width="2"/>
    <path d="M68 96H192" stroke="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" stroke-width="2" stroke-dasharray="5 4" opacity=".75"/>
    <path d="M104 142C116 130 144 130 156 142" stroke="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" stroke-width="3" stroke-linecap="round" opacity=".8"/>
    <path d="M110 162H150" stroke="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" stroke-width="2.5" stroke-linecap="round" opacity=".65"/>
</svg>
@else
<svg {{ $attributes->class(['bag-art']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 250" fill="none" role="img" aria-label="Ilustrasi paperbag {{ $color }}">
    <ellipse cx="137" cy="225" rx="83" ry="10" fill="#243b4c" opacity=".08"/>
    <path d="M74 70L173 57L207 83L108 101Z" fill="{{ $palette[2] }}"/>
    <path d="M74 70L108 101L112 224L65 199Z" fill="{{ $palette[1] }}"/>
    <path d="M108 101L207 83L218 203L112 224Z" fill="{{ $palette[0] }}"/>
    <path d="M132 111V70C132 28 174 21 179 64L183 103" stroke="{{ $color==='navy' ? '#b6a17a' : '#785b3e' }}" stroke-width="5"/>
    <path d="M92 89V55C92 21 134 21 137 61" stroke="{{ $color==='navy' ? '#b6a17a' : '#785b3e' }}" stroke-width="4"/>
    <path d="M75 80L81 190L103 212" stroke="{{ $palette[2] }}" opacity=".3"/>
    <path d="M165 137c-20 3-28 14-20 26s28 9 29-7c-10-2-17 2-22 10" stroke="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" stroke-width="2.5" stroke-linecap="round"/>
    <path d="M153 170l-4 8" stroke="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" stroke-width="2.5"/>
    <path d="M144 190l40-7" stroke="{{ $color==='navy' ? '#dfce9d' : '#ffffff' }}" opacity=".5"/>
</svg>
@endif
