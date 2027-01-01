{{-- Рисунки общие для обложек и двух кадров каждой сцены. --}}
<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" aria-hidden="true" style="position:absolute">
<defs>
    <linearGradient id="fur" x2=".2" y2="1">
        <stop stop-color="#ffbf52"/><stop offset="1" stop-color="#ef6426"/>
    </linearGradient>
    <linearGradient id="morning" x2=".85" y2=".6">
        <stop stop-color="#fff5c3"/><stop offset="1" stop-color="#ffb57d"/>
    </linearGradient>
    <linearGradient id="evening" x2=".1" y2="1">
        <stop stop-color="#84432c"/><stop offset=".65" stop-color="#fb994d"/><stop offset="1" stop-color="#fad785"/>
    </linearGradient>
    <linearGradient id="midnight" x2=".6" y2="1">
        <stop stop-color="#151b4e"/><stop offset="1" stop-color="#6b70bc"/>
    </linearGradient>
    <radialGradient id="glow">
        <stop stop-color="#fffec6"/><stop offset=".45" stop-color="#ffda71" stop-opacity=".58"/><stop offset="1" stop-color="#ffd471" stop-opacity="0"/>
    </radialGradient>
    <linearGradient id="bag" x2="0" y2="1">
        <stop stop-color="#efb661"/><stop offset="1" stop-color="#b35c28"/>
    </linearGradient>
    <g id="spark" fill="#fff9cd"><path d="M0 -9Q1 -1 6 0Q1 1 0 9Q-1 1 -6 0Q-1 -1 0 -9"/></g>
    <g id="plant">
        <path stroke="#375847" stroke-width="2" fill="none" d="M0 0Q2 -53 -19 -71M0 0Q0 -35 29 -48M0 0L-26 -34M0 0Q-2 -60 8 -83"/>
        <path fill="#31695a" d="M-5 -43Q-38 -45 -33 -86Q-4 -80 -5 -43M9 -29Q10 -58 43 -62Q46 -40 9 -29M-9 -12Q-44 -13 -50 -45Q-23 -45 -9 -12"/>
        <path fill="#77a561" d="M2 -58Q-15 -88 18 -105Q30 -80 2 -58M-4 -5Q-20 -33 -39 -25Q-26 -5 -4 -5M6 -7Q32 -42 50 -26Q35 -9 6 -7"/>
        <path fill="#ffead0" d="M-24 -6H24L19 32Q0 38 -18 32Z"/><path fill="#e3ae8a" d="M-24 -6H24L23 2H-23Z"/>
    </g>
    <g id="eye">
        <ellipse rx="7.5" ry="10" fill="#392129"/>
        <circle cx="2" cy="-4" r="2.8" fill="white"/><circle cx="-2" cy="5" r="1.2" fill="#d7854f"/>
    </g>
    <g id="face">
        <path fill="url(#fur)" d="M-54 1Q-61 -59 -52 -57Q-40 -58 -20 -38Q0 -44 20 -38Q46 -60 54 -55Q59 -52 54 -3C74 59 -75 59 -54 1"/>
        <path fill="#d25730" d="M-48 -21L-49 -47Q-42 -46 -29 -33ZM47 -20L49 -46L30 -33Z"/>
        <path fill="#c14d22" d="M-6 -40Q0 -4 6 -40M-25 -36Q-12 -8 -15 -39M24 -36Q12 -8 15 -39M-56 -2L-40 5L-56 7M56 -2L40 5L56 7M-54 13L-41 15L-50 21M53 13L40 15L49 21"/>
        <path fill="#fff2d6" d="M-44 27Q-36 11 -18 12Q-8 12 0 4Q8 12 18 12Q36 11 44 27Q4 56 -44 27"/>
        <g fill="#fa7060" opacity=".8"><ellipse cx="-31" cy="12" rx="8" ry="4"/><ellipse cx="31" cy="12" rx="8" ry="4"/></g>
        <path d="M-5 11Q-6 7 0 8Q6 7 5 11L0 15Z" fill="#6a3030"/>
        <path d="M-10 18Q-4 23 0 15Q4 23 10 18" stroke="#57292c" stroke-width="2" stroke-linecap="round" fill="none"/>
        <path d="M-36 17L-65 12M-36 22L-61 26M36 17L65 12M36 22L61 26" stroke="#60342b" stroke-width="1.4" stroke-linecap="round"/>
    </g>
    <g id="kitten">
        <path d="M32 89Q105 99 84 54Q76 40 86 32" stroke="#db591e" fill="none" stroke-width="19" stroke-linecap="round"/>
        <path d="M76 90L68 78M87 71L79 72M84 55L79 59" stroke="#9e401e" stroke-width="7"/>
        <path fill="url(#fur)" d="M-28 25Q-72 104 -20 99H38Q62 93 27 26Z"/>
        <ellipse cy="64" rx="21" ry="33" fill="#fff2d6"/>
        <path d="M-32 58L-26 96M32 58L26 96" stroke="#ff9d38" stroke-width="22" stroke-linecap="round"/>
        <g fill="#fff4dd"><ellipse cx="-26" cy="97" rx="13" ry="9"/><ellipse cx="26" cy="97" rx="13" ry="9"/></g>
        <path d="M-30 37Q0 50 30 37" stroke="#28897c" stroke-width="10" fill="none"/>
        <circle cy="49" r="7" fill="#ffda57"/>
        <g transform="rotate(-7)"><use href="#face"/><use href="#eye" x="-22" y="-1"/><use href="#eye" x="22" y="-1"/></g>
    </g>
    <g id="iron-scene">
        <path fill="url(#morning)" d="M0 0H420V315H0Z"/>
        <path fill="#fffadf" d="M-10 0H144V149H-10Z"/><path fill="#a9dede" d="M0 0H134V137H0Z"/>
        <circle cx="96" cy="58" r="25" fill="#fffbd2"/>
        <path fill="#ffffec" d="M0 80Q36 49 57 78Q98 67 114 92H0"/>
        <path d="M0 88L41 95V139H0M73 109H122V139H73" fill="#84b7ad"/>
        <path d="M61 0V139M0 48H135" stroke="#fff9df" stroke-width="8"/>
        <path d="M142 0H202L170 94L193 169Q164 184 127 171L152 91Z" fill="#f29763"/>
        <path fill="#fff9bc" opacity=".44" d="M35 0H133L391 198H241ZM0 0V95L152 207H240Z"/>
        <path fill="#ac6846" d="M293 0H388V80H293Z"/><path fill="#fff0d6" d="M300 0H381V73H300Z"/>
        <circle cx="357" cy="23" r="13" fill="#ffad47"/><path fill="#75a48a" d="M308 50Q336 14 375 57V65H308Z"/>
        <use href="#plant" transform="translate(398 153) scale(.8)"/>
        <path fill="#e9a362" d="M0 188L420 164V315H0Z"/><path fill="#ffdf92" d="M0 201L420 177V185L0 214Z"/>
        <ellipse cx="289" cy="200" rx="85" ry="10" fill="#9e4426" opacity=".32"/>
        <use href="#kitten" transform="translate(277 113) scale(.82)"/>
        <path d="M90 164Q57 116 38 187T-26 203" fill="none" stroke="#293b4a" stroke-width="6"/>
        <path d="M-8 193H211Q241 193 236 210Q233 226 198 226H-8" fill="#5aa8a6"/>
        <path d="M-8 193H210Q227 193 232 202H-8" fill="#cef0df"/>
        <path d="M76 187L90 109Q93 100 111 101L152 109Q166 111 167 133L148 135L142 122L107 118L106 145Q162 116 202 186Z" fill="#246473"/>
        <path d="M76 188L87 124L108 143Q166 119 204 188" fill="#f5fbef"/>
        <path fill="#53b8c0" d="M101 149Q161 133 193 181H97Z"/><path d="M74 189H207" stroke="#433641" stroke-width="7" stroke-linecap="round"/>
        <circle cx="112" cy="166" r="7" fill="var(--led, #394758)"/>
        <use href="#spark" x="219" y="78"/><use href="#spark" x="205" y="95"/>
    </g>
    <g id="entry-scene">
        <path fill="url(#evening)" d="M0 0H420V315H0Z"/>
        <path fill="#57332c" d="M0 0H155V211H0Z"/><path fill="#634d67" d="M0 0H140V198H0Z"/>
        <path fill="#493955" d="M0 102L58 79V199H0M74 113H140V200H74"/>
        <path fill="#ffbf67" d="M18 127H34V143H18ZM93 123H102V136H93Z"/>
        <path fill="#a25330" d="M120 0H214V197L120 210Z"/><path fill="#87432e" d="M130 0H200V176L130 186Z"/>
        <path d="M150 91H179" stroke="#ffcf71" stroke-linecap="round" stroke-width="8"/>
        <path fill="#71382d" d="M214 186H420V315H0V209Z"/>
        <path d="M214 187L420 187V285L8 237Z" fill="#cc7644"/>
        <path fill="#ffcc5e" d="M247 57L95 244H420L320 55Z" opacity=".35"/>
        <circle fill="url(#glow)" cx="287" cy="97" r="169"/>
        <path d="M285 0V34" stroke="#71362b" stroke-width="4"/><circle cx="285" cy="59" r="15" fill="#fffdd5"/>
        <path d="M242 57Q248 23 284 24Q321 22 328 57Z" fill="#266462"/>
        <path d="M244 57H326" stroke="#ffdb79" stroke-width="5"/>
        <path d="M373 101H420V183H373Z" fill="#753729"/><path d="M356 99H420" stroke="#b1673e" stroke-width="10"/>
        <use href="#plant" transform="translate(394 75) scale(.58)"/>
        <path d="M-14 -7H77L69 85Q16 124 -6 91Z" fill="#2c5e65"/>
        <path d="M5 0Q10 51 77 91L98 64L61 0Z" fill="#458589"/>
        <path d="M80 79Q95 74 105 93L94 111L74 96Z" fill="#ffc187"/>
        <path d="M74 138Q76 64 112 131M100 144Q112 65 139 144" stroke="#643527" stroke-width="4" fill="none"/>
        <rect x="128" y="68" width="23" height="102" rx="12" fill="#ffd26a" transform="rotate(19 140 119)"/>
        <path d="M144 86L156 87M139 101L150 103M134 116L146 118" stroke="#d48538" stroke-width="5" stroke-linecap="round"/>
        <use href="#plant" transform="translate(65 159) scale(.54)"/>
        <circle cx="96" cy="134" r="16" fill="#d54428"/>
        <path d="M33 126L141 132L163 121L153 218L60 229Z" fill="url(#bag)"/><path fill="#a4592a" d="M141 132L163 121L153 218L124 221Z"/>
        <ellipse cx="276" cy="216" rx="92" ry="13" fill="#8f3925" opacity=".52"/>
        <use href="#kitten" transform="translate(266 134) scale(-.78 .78)"/>
        <use href="#spark" x="207" y="99"/><use href="#spark" x="351" y="126"/><use href="#spark" x="318" y="83"/>
        <path fill="#181942" opacity="var(--shade,0)" d="M0 0H420V315H0Z"/>
    </g>
    <g id="sleep-scene">
        <path fill="url(#midnight)" d="M0 0H420V315H0Z"/>
        <path d="M234 0H391V148H234Z" fill="#a9a8ee"/><path d="M242 0H383V140H242Z" fill="#162858"/>
        <circle cx="310" cy="58" r="55" fill="url(#glow)" opacity=".28"/>
        <path d="M318 29A28 28 0 1 0 340 68Q302 72 318 29" fill="#fff6bb"/>
        <use href="#spark" x="267" y="55"/><use href="#spark" x="357" y="30"/><use href="#spark" x="348" y="84"/>
        <path d="M244 114L268 96L290 116V106H310V121H338V98H383V141H244Z" fill="#3c558f"/>
        <path d="M258 117H266V125H258ZM349 109H356V120H349ZM365 109H372V120H365Z" fill="#fbca7a"/>
        <path fill="#50529b" d="M200 0H263Q261 55 226 108L244 174H186ZM361 0H420V174H378L390 101Z"/>
        <path fill="#363775" d="M205 0H231Q226 61 197 84ZM397 0H420V122Q391 78 397 0"/>
        <path d="M0 85Q0 67 29 65L154 81Q180 83 180 128V248H0Z" fill="#744965"/>
        <path d="M35 209L61 113Q70 89 99 99L231 136L217 219Z" fill="#bab8f6"/>
        <path d="M0 202Q124 178 297 148Q408 150 420 184V315H0Z" fill="#8589d9"/>
        <path fill="#513353" d="M310 164L420 157V215H310Z"/>
        <path d="M353 139V97M332 141H374" stroke="#ffad55" stroke-width="6" stroke-linecap="round"/>
        <path d="M325 104L334 64H372L381 104Z" fill="#8278bc"/>
        <ellipse cx="310" cy="158" rx="21" ry="8" fill="#f4e3ff"/><ellipse cx="310" cy="155" rx="17" ry="6" fill="#b490d0"/>
        <ellipse cx="189" cy="189" rx="120" ry="25" fill="#35346e" opacity=".6"/>
        <path d="M129 185C160 107 284 118 280 184Z" fill="url(#fur)"/>
        <path d="M213 134L222 154M241 140L246 157" stroke="#be5022" stroke-width="9" stroke-linecap="round"/>
        <g transform="translate(158 148) rotate(-13) scale(.9)">
            <use href="#face"/>
            <path d="M-31 0Q-24 9 -15 0M15 0Q23 9 31 0" fill="none" stroke="#57292c" stroke-width="3.5" stroke-linecap="round"/>
        </g>
        <g fill="#ffe1b7"><ellipse cx="134" cy="187" rx="23" ry="10"/><ellipse cx="176" cy="187" rx="21" ry="11"/></g>
        <path d="M-5 218Q132 175 219 196Q308 162 421 181V316H0Z" fill="#4a59ae"/>
        <path d="M-5 216Q132 173 219 194Q308 160 421 179" fill="none" stroke="#9fa5f6" stroke-width="11"/>
        <circle cx="355" cy="100" r="235" fill="url(#glow)" opacity="var(--lamp,0)"/>
        <use href="#spark" x="107" y="65"/><use href="#spark" x="184" y="77"/>
    </g>
</defs>
</svg>
