
@props(['color'=>'kraft','large'=>false])
@php($palette=match($color){'cream'=>['#e5d9c0','#d3c2a4','#f1e8d6'],'navy'=>['#233b56','#132a42','#354f6a'],'white'=>['#eceeeb','#d0d8d4','#ffffff'],default=>['#cfa579','#b68959','#e1bd95']})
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
