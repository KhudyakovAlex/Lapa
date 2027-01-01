<svg class="mini" viewBox="0 0 92 64" fill="#fffdf7" stroke="currentColor" stroke-width="2.6" stroke-linejoin="round" aria-hidden="true">
    @if($key === 'house')
        <path d="M60 19V5H70V28M13 30L45 6L78 30V57H13Z"/>
        <path d="M5 33L45 2L86 33L81 38L45 10L10 38Z" fill="#ff9769"/>
        <path d="M37 57V34H52V57M20 33H29V45H20ZM60 33H70V45H60Z" fill="#ffdac0"/>
    @else
        <g transform="translate({{ (3 - $key) * 7 + 4 }} 4)">
            <path d="M0 0H{{ $key*14 + 41 }}V54H0Z"/>
            <path d="M0 0H{{ $key*14 + 13 }}V31H0ZM{{ $key*14 + 13 }} 0H{{ $key*14 + 41 }}V22H{{ $key*14 + 13 }}Z" fill="#ffdec7" stroke="none"/>
            <path d="M{{ $key*14 + 13 }} 1V33M{{ $key*14 + 13 }} 22h28M0 32H10M0 0H{{ $key*14 + 41 }}V54H0ZM{{ $key*14 + 13 }} 54V43" fill="none"/>
            @for($i = 1; $i < $key; $i++)
                <path d="M{{ $i*18 }} 0V32h9"/>
            @endfor
            <path d="M{{ $key*14 + 19 }} 54h-13" stroke="#fffdf7" stroke-width="4"/>
        </g>
    @endif
</svg>
